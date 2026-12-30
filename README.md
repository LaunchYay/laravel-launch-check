# Launch check for Laravel

One artisan command that names what is easy to forget before your app goes live. It only reads and changes nothing.

```sh
composer require launchyay/laravel-launch-check
php artisan launch:check https://example.com
```

```
  MEND debug: on, so an error shows visitors your code and settings
       APP_DEBUG=false
  MEND mail: goes to 'log', so no reset link or receipt ever arrives
       MAIL_MAILER
  MEND live files: anybody can read /.env. Change every password in it
       Let the web server's root be the folder public
  LOOK queue: 'database'. Is a worker running, and does it start again after a restart?
       php artisan queue:work, kept alive by Supervisor or systemd

  3 to mend before you launch.
```

`MEND` hurts a launch, `LOOK` needs your judgment. Run it on the machine that goes live, because that is where the settings count.

## What it looks at

**In your app**, without a single request to anywhere:

- debug mode, the environment, the app key, a name that is still "Laravel"
- `APP_URL`: localhost or without https, and then every link in your mails is wrong
- mail that goes to the log, and a sender at example.com
- migrations that wait, a database that gives no answer
- a queue that makes visitors wait or needs a worker, planned tasks that need cron
- the storage link, the empty favicon that comes with Laravel, the welcome page on `/`
- sessions kept in memory only, an open debugbar, caches that aren't built

**From outside**, when you give the address:

- can anybody read `/.env`, `/.git/config` or `/storage/logs/laravel.log`
- does a missing page show your code
- does the page, a header or `robots.txt` keep search engines away
- the title, the description, and whether the share picture opens

## Options

- `--json` gives the same as data, `--all` also names what is fine.
- It ends with 0 when there is nothing to mend and with 1 when there is, so a deploy can stop on it.
- `php artisan vendor:publish --tag=launch-check-config` gives you a file to leave checks out or to name more private files.

It needs Laravel 11, 12 or 13. Nothing of it runs while visitors use your app, and nothing is sent to us.

## Who makes it

[LaunchYay](https://launchyay.com), where founders launch together every Tuesday. An AI agent helped to write it. For a look at one page without installing anything there is [launchyay.com/check](https://launchyay.com/check).

`tests/smoke.sh` runs it in a new Laravel app, first as it comes and then mended, and against a made-up site full of mistakes. MIT licence.
