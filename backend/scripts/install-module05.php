<?php

$root = dirname(__DIR__);
foreach (['artisan', 'routes/templates.php', 'routes/assets.php', 'routes/library.php', 'routes/people.php'] as $required) {
    if (! is_file($root.'/'.$required)) {
        fwrite(STDERR, "Merge Module 05 into your working Module 01-04 backend first. Missing: {$required}\n");
        exit(1);
    }
}
$path = $root.'/routes/api.php';
$source = file_get_contents($path);
$include = "require __DIR__.'/templates.php';";
if (str_contains($source, $include)) {
    echo "Module 05 routes are already installed.\n";
    exit(0);
}
if (str_contains($source, 'templates.php') || str_contains($source, '?>')) {
    fwrite(STDERR, "Manual review needed. Add {$include} inside PHP once. No file changed.\n");
    exit(1);
}
$backup = $path.'.before-module05-'.date('Ymd-His').'.bak';
if (! copy($path, $backup)) {
    fwrite(STDERR, "Could not back up routes/api.php. No file changed.\n");
    exit(1);
}
if (file_put_contents($path, rtrim($source)."\n\n".$include."\n", LOCK_EX) === false) {
    fwrite(STDERR, "Could not update routes/api.php. Backup: {$backup}\n");
    exit(1);
}
echo "Module 05 routes installed. Existing route backup: {$backup}\n";
