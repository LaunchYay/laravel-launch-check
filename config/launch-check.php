<?php

return [

    // Checks to leave out, by the name the command shows, such as 'scheduler'.
    'skip' => [],

    // Files that nobody should be able to read from outside.
    'private_files' => ['/.env', '/.git/config', '/storage/logs/laravel.log', '/composer.lock'],

];
