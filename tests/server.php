<?php

// A made-up site for tests/smoke.sh. Everything under / is wrong, everything under /good is right.
$at = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$pages = [
    '/' => '<html><title>Laravel</title><meta name="robots" content="noindex"><meta property="og:image" content="/share.png"></html>',
    '/robots.txt' => "User-agent: *\nDisallow: /\n",
    '/.env' => "APP_KEY=made-up\n",
    '/good/' => '<html><title>Hill Street</title><meta name="description" content="Bread"><meta property="og:image" content="http://127.0.0.1:8097/good/share.png"></html>',
    '/good/share.png' => 'a picture',
];
if (! isset($pages[$at])) {
    http_response_code(404);
    echo str_starts_with($at, '/good') ? '<html>Not here</html>' : '<html>Symfony\Component\HttpKernel\Exception\NotFoundHttpException in vendor/laravel/framework/src</html>';

    return;
}
echo $pages[$at];
