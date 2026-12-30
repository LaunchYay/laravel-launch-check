<?php

namespace LaunchYay\LaunchCheck;

use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

class LaunchCheckCommand extends Command
{
    protected $signature = 'launch:check
        {url? : The live address. Give it to look from outside too}
        {--json : The same as data}
        {--all : Also name what is fine}';

    protected $description = 'Name what is easy to forget before this app goes live. Changes nothing';

    public function handle(LaunchCheck $check): int
    {
        $url = $this->argument('url');
        if ($url && ! preg_match('#^https?://[^/]+#i', $url)) {
            $this->components->error('The address must begin with https:// or http://');

            return self::INVALID;
        }

        $found = $check->run($url);
        $mend = count(array_filter($found, fn ($line) => $line['level'] === LaunchCheck::MEND));

        if ($this->option('json')) {
            $this->line(json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $mend ? self::FAILURE : self::SUCCESS;
        }

        $fine = 0;
        foreach ([LaunchCheck::MEND => 'red', LaunchCheck::LOOK => 'yellow', LaunchCheck::OK => 'green'] as $level => $colour) {
            foreach ($found as $line) {
                if ($line['level'] !== $level) {
                    continue;
                }
                if ($level === LaunchCheck::OK && ! $this->option('all')) {
                    $fine++;

                    continue;
                }
                $this->line(sprintf('  <fg=%s;options=bold>%-4s</> <options=bold>%s</>: %s', $colour, strtoupper($level), $line['check'], OutputFormatter::escape($line['found'])));
                if ($line['mend']) {
                    $this->line('       <fg=gray>'.OutputFormatter::escape($line['mend']).'</>');
                }
            }
        }

        $this->newLine();
        $this->line($mend ? "  <fg=red;options=bold>{$mend} to mend before you launch.</>" : '  <fg=green;options=bold>Nothing to mend.</>');
        if ($fine) {
            $this->line('  <fg=gray>'.($fine === 1 ? '1 check was fine, --all names it.' : "{$fine} checks were fine, --all names them.").'</>');
        }
        if (! $url) {
            $this->line('  <fg=gray>Give the live address to look from outside too: php artisan launch:check https://example.com</>');
        }

        return $mend ? self::FAILURE : self::SUCCESS;
    }
}
