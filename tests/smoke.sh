#!/bin/bash
# tests/smoke.sh FOLDER : a new Laravel app in FOLDER with this package installed. First as it comes, then mended, then from outside.
# PHP=php, or the php to use
set -u
P=${PHP:-php}; T=$(cd "$(dirname "$0")" && pwd); cd "$1" || exit 2; bad=0
has() { echo "$out" | grep -qF -- "$1" && echo "ok   $2" || { echo "BAD  $2"; bad=1; }; }
not() { echo "$out" | grep -qF -- "$1" && { echo "BAD  $2"; bad=1; } || echo "ok   $2"; }
level() { has "\"level\": \"$1\", \"check\": \"$2\"" "$2 is $1"; }
run() { out=$($P artisan launch:check "$@" --json | $P -r '$a = json_decode(stream_get_contents(STDIN), true); foreach ($a as $l) echo "\"level\": \"$l[level]\", \"check\": \"$l[check]\" $l[found]\n";'); }
cp .env .env.smoke; trap 'cp .env.smoke .env; rm -f .env.smoke; [ -n "${S:-}" ] && kill $S 2>/dev/null' EXIT

run
for c in debug name mail 'mail sender' url 'home page'; do level mend "$c"; done
level look favicon; level ok migrations
$P artisan launch:check > /dev/null && { echo 'BAD  ends with 1'; bad=1; } || echo 'ok   ends with 1'

sed -i 's/^APP_NAME=.*/APP_NAME="Hill Street"/;s/^APP_ENV=.*/APP_ENV=production/;s/^APP_DEBUG=.*/APP_DEBUG=false/;s#^APP_URL=.*#APP_URL=https://hillstreet.shop#;s/^MAIL_MAILER=.*/MAIL_MAILER=sendmail/;s/^MAIL_FROM_ADDRESS=.*/MAIL_FROM_ADDRESS=hi@hillstreet.shop/' .env
run
for c in debug name mail url environment; do level ok "$c"; done
not '"mail sender"' 'mail sender is quiet'; level look caches

$P -S 127.0.0.1:8097 "$T/server.php" > /dev/null 2>&1 & S=$!
sleep 1; run http://127.0.0.1:8097
for c in 'live files' 'live robots.txt' 'live share picture' 'live title' 'live noindex' 'live errors'; do level mend "$c"; done
has '/.env' 'names the readable file'; level look 'live description'
run http://127.0.0.1:8097/good
level ok 'live files'; level ok 'live share picture'; level ok 'live title'
exit $bad
