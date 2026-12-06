<?php

$root = dirname(__DIR__);
$path = $root.'/routes/api.php';
if (! is_file($root.'/artisan') || ! is_file($root.'/routes/library.php') || ! is_file($root.'/routes/people.php')) {
    fwrite(STDERR, "Merge Module 03 into the working Module 01 + 02 backend first.\n");
    exit(1);
}
$source = file_get_contents($path);
$include = "require __DIR__.'/library.php';";
if (str_contains($source, $include)) {
    echo "Module 03 routes are already installed.\n";
    exit(0);
}
if (str_contains($source, 'library.php') || str_contains($source, '?>')) {
    fwrite(STDERR, "Manual review needed. Add require __DIR__.'/library.php'; inside PHP once. No file changed.\n");
    exit(1);
}
$backup = $path.'.before-module03-'.date('Ymd-His').'.bak';
if (! copy($path, $backup)) {
    fwrite(STDERR, "Could not back up routes/api.php. No file changed.\n");
    exit(1);
}
if (file_put_contents($path, rtrim($source)."\n\n".$include."\n", LOCK_EX) === false) {
    fwrite(STDERR, "Could not update routes/api.php. Backup: ".$backup."\n");
    exit(1);
}
echo "Module 03 routes installed. Existing route backup: ".$backup."\n";
