<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI execution only.\n");
    exit(1);
}

$mode = $argv[1] ?? '';

if (!in_array($mode, ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: migrate.php --check|--apply\n");
    exit(2);
}

$wordpress_root = dirname(__DIR__, 4);
$wp_load = $wordpress_root . '/wp-load.php';

if (!is_readable($wp_load)) {
    fwrite(STDERR, "WordPress bootstrap unavailable.\n");
    exit(1);
}

require_once $wp_load;

global $wpdb;

$identity = $wpdb->get_row(
    'SELECT CURRENT_USER() AS db_user, DATABASE() AS db_name',
    ARRAY_A
);

if (!$identity) {
    fwrite(STDERR, "Database identity verification failed.\n");
    exit(1);
}

if (
    strpos($identity['db_user'], 'nexa_migrator@') !== 0 ||
    $identity['db_name'] !== 'nexa_db' ||
    $wpdb->prefix !== 'nexa_'
) {
    fwrite(STDERR, "Unexpected database identity, database, or table prefix. Refusing execution.\n");
    exit(1);
}

if (!class_exists('Nexa_CMS_Schema')) {
    fwrite(STDERR, "Nexa CMS schema class is unavailable.\n");
    exit(1);
}

fwrite(STDOUT, "Database identity verified: {$identity['db_user']}\n");
fwrite(STDOUT, "Database: {$identity['db_name']}\n");

if ($mode === '--check') {
    if (!Nexa_CMS_Schema::verify_installed_schema()) {
        fwrite(STDERR, "Installed schema verification failed.\n");
        exit(3);
    }

    fwrite(STDOUT, "Installed schema verification passed.\n");
    fwrite(STDOUT, "Schema version: " . get_option('nexa_cms_schema_version', '0') . "\n");
    exit(0);
}

try {
    Nexa_CMS_Schema::activate();
} catch (Throwable $exception) {
    fwrite(STDERR, "Migration failed: " . $exception->getMessage() . "\n");
    exit(1);
}

if (!Nexa_CMS_Schema::verify_installed_schema()) {
    fwrite(STDERR, "Post-migration verification failed.\n");
    exit(3);
}

fwrite(STDOUT, "Migration and post-migration verification passed.\n");
fwrite(STDOUT, "Schema version: " . get_option('nexa_cms_schema_version', '0') . "\n");