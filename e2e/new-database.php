<?php

// Start the browser tests from an empty database. Only ever their own file.
$path = getenv('DB_DATABASE');

if ($path === false || basename($path) !== 'e2e.sqlite') {
    fwrite(STDERR, "Refusing to replace any database but e2e.sqlite.\n");
    exit(1);
}

file_put_contents($path, '');
