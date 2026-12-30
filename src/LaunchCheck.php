<?php

namespace LaunchYay\LaunchCheck;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Looks at the configuration and, on request, at the live address. It only reads.
 */
class LaunchCheck
{
    const MEND = 'mend';

    const LOOK = 'look';

    const OK = 'ok';

    /** @var array<int, array{level: string, check: string, found: string, mend: string}> */
    private array $found = [];

    private string $error = '';

    public function __construct(private Application $app, private Http $http) {}

    /** @return array<int, array{level: string, check: string, found: string, mend: string}> */
    public function run(?string $url = null): array
    {
        $this->found = [];
        $this->settings();
        $this->mail();
        $this->database();
        $this->background();
        $this->files();
        if ($url) {
            $this->outside(rtrim($url, '/'));
        }

        return $this->found;
    }

    private function say(string $level, string $check, string $found, string $mend = ''): void
    {
        if (! in_array($check, (array) config('launch-check.skip'), true)) {
            $this->found[] = compact('level', 'check', 'found', 'mend');
        }
    }

    private function settings(): void
    {
        config('app.debug')
            ? $this->say(self::MEND, 'debug', 'on, so an error shows visitors your code and settings', 'APP_DEBUG=false')
            : $this->say(self::OK, 'debug', 'off');

        $this->app->environment('production')
            ? $this->say(self::OK, 'environment', 'production')
            : $this->say(self::LOOK, 'environment', "'".$this->app->environment()."'. Is this the machine that goes live?", 'APP_ENV=production');

        if (! config('app.key')) {
            $this->say(self::MEND, 'key', 'none, so sessions and encrypted values fail', 'php artisan key:generate');
        }

        $name = trim((string) config('app.name'));
        in_array($name, ['', 'Laravel'], true)
            ? $this->say(self::MEND, 'name', $name === '' ? 'empty' : "still 'Laravel', and it stands in titles and in every mail", 'APP_NAME')
            : $this->say(self::OK, 'name', $name);

        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '' || $this->isTestHost($host)) {
            $this->say(self::MEND, 'url', ($url ?: 'empty').'. Links in mails and in queued jobs are made from it', 'APP_URL');
        } elseif (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $this->say(self::MEND, 'url', $url.', without https', 'APP_URL');
        } else {
            $this->say(self::OK, 'url', $url);
            if (config('session.secure') === false) {
                $this->say(self::LOOK, 'session cookie', 'may travel without https', 'SESSION_SECURE_COOKIE=true');
            }
        }

        if ((string) config('session.driver') === 'array') {
            $this->say(self::MEND, 'session', "kept in memory only ('array'), so nobody stays signed in", 'SESSION_DRIVER');
        }

        if ($this->app->bound('debugbar') && config('debugbar.enabled', config('app.debug'))) {
            $this->say(self::MEND, 'debugbar', 'on', 'DEBUGBAR_ENABLED=false');
        }

        $cached = array_keys(array_filter([
            'config:cache' => ! $this->app->configurationIsCached(),
            'route:cache' => ! $this->app->routesAreCached(),
        ]));
        if ($cached && $this->app->environment('production')) {
            $this->say(self::LOOK, 'caches', 'not built, so every visit reads the files again', 'php artisan optimize');
        }
    }

    private function mail(): void
    {
        $mailer = (string) config('mail.default');
        $transport = (string) config("mail.mailers.{$mailer}.transport", $mailer);
        if (in_array($transport, ['log', 'array'], true)) {
            $this->say(self::MEND, 'mail', "goes to '{$transport}', so no reset link or receipt ever arrives", 'MAIL_MAILER');
        } elseif ($transport === 'smtp' && $this->isTestHost((string) config("mail.mailers.{$mailer}.host"))) {
            $this->say(self::LOOK, 'mail', 'is handed to '.config("mail.mailers.{$mailer}.host").'. A catcher for tests, or a real mail server?', 'MAIL_HOST');
        } else {
            $this->say(self::OK, 'mail', "by '{$transport}'");
        }

        $from = (string) config('mail.from.address');
        if ($from === '' || preg_match('/@(.+\.)?example\.(com|org|net)$/i', $from)) {
            $this->say(self::MEND, 'mail sender', $from === '' ? 'none' : $from, 'MAIL_FROM_ADDRESS');
        }
    }

    private function database(): void
    {
        try {
            $migrator = $this->app->make('migrator');
            $paths = array_merge($migrator->paths(), [$this->app->databasePath('migrations')]);
            if (! $migrator->repositoryExists()) {
                $this->say(self::MEND, 'migrations', 'none has run', 'php artisan migrate');

                return;
            }
            $waiting = array_diff(array_keys($migrator->getMigrationFiles($paths)), $migrator->getRepository()->getRan());
            $waiting
                ? $this->say(self::MEND, 'migrations', count($waiting).' waiting: '.implode(', ', array_slice($waiting, 0, 3)).(count($waiting) > 3 ? ' and more' : ''), 'php artisan migrate')
                : $this->say(self::OK, 'migrations', 'all have run');
        } catch (Throwable $e) {
            $this->say(self::MEND, 'database', 'no answer: '.strtok($e->getMessage(), "\n"), 'DB_CONNECTION and the lines below it');
        }
    }

    private function background(): void
    {
        $queue = (string) config('queue.default');
        if ($queue === 'sync') {
            $this->say(self::LOOK, 'queue', "'sync', so visitors wait for every job", 'QUEUE_CONNECTION');
        } elseif ($queue !== 'null') {
            $this->say(self::LOOK, 'queue', "'{$queue}'. Is a worker running, and does it start again after a restart?", 'php artisan queue:work, kept alive by Supervisor or systemd');
        }

        try {
            $tasks = count($this->app->make(Schedule::class)->events());
            if ($tasks) {
                $this->say(self::LOOK, 'scheduler', $tasks.($tasks === 1 ? ' task is' : ' tasks are').' planned. Does cron call it each minute?', '* * * * * php artisan schedule:run');
            }
        } catch (Throwable) {
            // A schedule that can't be read says so itself in schedule:list.
        }
    }

    private function files(): void
    {
        foreach ((array) config('filesystems.links') as $link => $target) {
            if (is_dir($target) && ! file_exists($link) && count(glob($target.'/*') ?: [])) {
                $this->say(self::MEND, 'storage link', 'missing, so uploaded files give a 404', 'php artisan storage:link');
            }
        }

        $icon = $this->app->publicPath('favicon.ico');
        if (is_file($icon) && filesize($icon) === 0) {
            $this->say(self::LOOK, 'favicon', 'public/favicon.ico is still the empty file that came with Laravel', 'Put your own icon there');
        }

        $welcome = $this->app->resourcePath('views/welcome.blade.php');
        if (is_file($welcome) && str_contains((string) file_get_contents($welcome), 'https://laravel.com/docs')) {
            foreach ($this->app->make('router')->getRoutes()->getRoutes() as $route) {
                $action = $route->getAction('uses');
                if ($route->uri() === '/' && in_array('GET', $route->methods(), true) && $action instanceof \Closure && $this->shows($action, 'welcome')) {
                    $this->say(self::MEND, 'home page', "still Laravel's own welcome page", 'routes/web.php');
                }
            }
        }
    }

    /** Does this route return that view? Read from its own lines, it isn't run. */
    private function shows(\Closure $action, string $view): bool
    {
        $at = new \ReflectionFunction($action);
        $lines = is_file((string) $at->getFileName()) ? file($at->getFileName()) : [];
        $code = implode('', array_slice($lines, $at->getStartLine() - 1, $at->getEndLine() - $at->getStartLine() + 1));

        return (bool) preg_match('/view\(\s*[\'"]'.preg_quote($view, '/').'[\'"]/', $code);
    }

    /** What a stranger gets at the live address. */
    private function outside(string $url): void
    {
        $home = $this->get($url.'/');
        if (! $home || ! $home->ok()) {
            $this->say(self::MEND, 'live address', $home ? 'answers '.$home->status() : 'gives no answer: '.$this->error, $url);

            return;
        }
        $this->say(self::OK, 'live address', 'opens');
        $html = (string) preg_replace('/<!--.*?-->/s', '', $home->body());

        $robots = $this->meta($html, 'robots').' '.$home->header('X-Robots-Tag');
        if (stripos($robots, 'noindex') !== false) {
            $this->say(self::MEND, 'live noindex', 'the home page asks search engines to stay away');
        }
        $txt = $this->get($url.'/robots.txt');
        if ($txt?->ok() && preg_match('/^user-agent:\s*\*\s*$(?:\R(?!user-agent).*)*?\R\s*disallow:\s*\/\s*$/im', $txt->body())) {
            $this->say(self::MEND, 'live robots.txt', 'shuts out every search engine', 'public/robots.txt');
        }

        $title = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES)) : '';
        in_array($title, ['', 'Laravel'], true)
            ? $this->say(self::MEND, 'live title', $title === '' ? 'none' : "still 'Laravel'")
            : $this->say(self::OK, 'live title', $title);
        if ($this->meta($html, 'description') === '') {
            $this->say(self::LOOK, 'live description', 'none, so search engines and chat programs choose some words themselves');
        }

        $picture = $this->meta($html, 'og:image');
        if ($picture === '') {
            $this->say(self::LOOK, 'live share picture', 'none (og:image), so a shared link shows no picture');
        } elseif (! preg_match('#^https?://#i', $picture)) {
            $this->say(self::MEND, 'live share picture', 'its address has no https:// in front, most apps then show nothing', $picture);
        } else {
            $answer = $this->get($picture);
            $answer?->ok()
                ? $this->say(self::OK, 'live share picture', 'opens')
                : $this->say(self::MEND, 'live share picture', $answer ? 'answers '.$answer->status() : 'gives no answer', $picture);
        }

        $open = [];
        foreach ((array) config('launch-check.private_files') as $file) {
            $answer = $this->get($url.$file);
            if ($answer?->ok() && ! preg_match('/<html|<!doctype/i', substr($answer->body(), 0, 2000)) && trim($answer->body()) !== '') {
                $open[] = $file;
            }
        }
        $open
            ? $this->say(self::MEND, 'live files', 'anybody can read '.implode(', ', $open).'. Change every password in it', "Let the web server's root be the folder public")
            : $this->say(self::OK, 'live files', 'settings and logs are shut');

        $missing = $this->get($url.'/launch-check-'.bin2hex(random_bytes(4)));
        if ($missing?->ok()) {
            $this->say(self::LOOK, 'live missing page', 'an address that does not exist answers 200, so search engines may list nonsense');
        } elseif ($missing && preg_match('/NotFoundHttpException|vendor\/laravel\/framework/', $missing->body())) {
            $this->say(self::MEND, 'live errors', 'a missing page shows your code', 'APP_DEBUG=false');
        }
    }

    private function meta(string $html, string $name): string
    {
        preg_match_all('/<meta\b[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/\s(?:name|property)\s*=\s*(["\']?)'.preg_quote($name, '/').'\1(?=[\s\/>])/i', $tag)
                && preg_match('/\scontent\s*=\s*(["\'])(.*?)\1/is', $tag, $m)) {
                return trim(html_entity_decode($m[2], ENT_QUOTES));
            }
        }

        return '';
    }

    private function get(string $url): ?Response
    {
        try {
            return $this->http->timeout(15)->withUserAgent('launch-check')->get($url);
        } catch (Throwable $e) {
            $this->error = strtok($e->getMessage(), "\n");

            return null;
        }
    }

    private function isTestHost(string $host): bool
    {
        return (bool) preg_match('/^(localhost|127\.\d+\.\d+\.\d+|::1|mailpit|mailhog|(staging|dev|test)[.-].+|.+\.(local|test|localhost|invalid|example)|example\.(com|org|net))$/i', $host);
    }
}
