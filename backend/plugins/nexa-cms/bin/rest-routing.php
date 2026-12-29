<?php
// Optional Apache rule for local WordPress sites using plain permalinks.
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__, 4);
if (!is_file($root . '/wp-load.php')) {
    throw new RuntimeException('Missing WordPress root.');
}
$path = $root . '/.htaccess';
$file = fopen($path, 'c+');
if (!$file || !flock($file, LOCK_EX)) {
    throw new RuntimeException('Cannot lock .htaccess.');
}
$old = stream_get_contents($file);
$rule = <<<'RULE'
# BEGIN Nexa REST
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule ^wp-json(?:/(.*))?$ index.php?rest_route=/$1 [B,QSA,L]
</IfModule>
# END Nexa REST
RULE;
if (str_starts_with($old, $rule)) {

    exit("REST rule already installed.\n");
}
if (str_contains($old, '# BEGIN Nexa REST')) {
    throw new RuntimeException('Existing Nexa rules differ. Inspect manually.');
}
$backup = $path . '.nexa-' . bin2hex(random_bytes(8)) . '.bak';
if ($old === false || !copy($path, $backup) || file_get_contents($backup) !== $old) {
    throw new RuntimeException('Backup failed.');
}
$append = $rule . "\n" . $old;
rewind($file);
if (fwrite($file, $append) !== strlen($append) || !fflush($file)) {
    rewind($file);
    fwrite($file, $old);
    ftruncate($file, strlen($old));
    throw new RuntimeException('REST rule write failed.');
}
fclose($file);
echo "REST rule installed. Backup: ", basename($backup), "\n";
