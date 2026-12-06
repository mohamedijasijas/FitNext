<?php

$root = dirname(__DIR__);
foreach (['artisan', 'routes/assets.php', 'routes/assets-console.php', 'routes/library.php', 'routes/people.php'] as $required) {
    if (! is_file($root.'/'.$required)) {
        fwrite(STDERR, "Merge Module 04 into your working Module 01-03 backend first. Missing: {$required}\n");
        exit(1);
    }
}
$plans = [];
foreach (['api.php' => 'assets.php', 'console.php' => 'assets-console.php'] as $file => $includeFile) {
    $path = $root.'/routes/'.$file;
    $source = file_get_contents($path);
    $include = "require __DIR__.'/".$includeFile."';";
    if (str_contains($source, $include)) { continue; }
    if (str_contains($source, $includeFile) || str_contains($source, '?>')) {
        fwrite(STDERR, "Manual route review needed for {$file}. Add {$include} inside PHP once. No file changed.\n");
        exit(1);
    }
    $plans[] = ['path' => $path, 'source' => $source, 'new' => rtrim($source)."\n\n".$include."\n", 'backup' => $path.'.before-module04-'.date('Ymd-His').'.bak'];
}
foreach ($plans as $plan) {
    if (! copy($plan['path'], $plan['backup'])) {
        fwrite(STDERR, "Could not back up route file. No route content changed.\n");
        exit(1);
    }
}
foreach ($plans as $plan) {
    if (file_put_contents($plan['path'], $plan['new'], LOCK_EX) === false) {
        foreach ($plans as $restore) { file_put_contents($restore['path'], $restore['source'], LOCK_EX); }
        fwrite(STDERR, "Could not install routes. Original contents restored; backups also available.\n");
        exit(1);
    }
    echo 'Route backup: '.$plan['backup']."\n";
}
echo $plans === [] ? "Module 04 routes are already installed.\n" : "Module 04 API and cleanup command routes installed.\n";
