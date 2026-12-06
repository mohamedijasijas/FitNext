<?php

// Run from backend: php scripts/install-module02.php
// Adds one route include. Existing source and .env are preserved.
$root = dirname(__DIR__);
$path = $root.'/routes/api.php';
if (! is_file($root.'/artisan') || ! is_file($root.'/routes/people.php')) {
    fwrite(STDERR, "Extract the backend folder over your existing FitNext backend first.\n");
    exit(1);
}
$source = file_get_contents($path);
$include = "require __DIR__.'/people.php';";
if (str_contains($source, $include)) {
    echo "Module 02 routes are already installed.\n";
    exit(0);
}
if (str_contains($source, 'people.php') || str_contains($source, '?>')) {
    fwrite(STDERR, "Route file requires manual review; add require __DIR__.'/people.php'; inside PHP once. No file changed.\n");
    exit(1);
}
$backup = $path.'.before-module02-'.date('Ymd-His').'.bak';
if (! copy($path, $backup)) {
    fwrite(STDERR, "Could not back up routes/api.php. No file changed.\n");
    exit(1);
}
if (file_put_contents($path, rtrim($source)."\n\n".$include."\n", LOCK_EX) === false) {
    fwrite(STDERR, "Could not update routes/api.php. Backup: ".$backup."\n");
    exit(1);
}
echo "Module 02 routes installed. Existing route backup: ".$backup."\n";
