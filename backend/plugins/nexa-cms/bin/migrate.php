<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$mode = $argv[1] ?? '';

if ($argc !== 2 || !in_array($mode, ['--check', '--apply'], true)) {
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

$wpdb->suppress_errors();
if (!class_exists('Nexa_CMS_Schema')) {
    fwrite(STDERR, "Nexa CMS schema class is unavailable.\n");
    exit(1);
}

if (!Nexa_CMS_Schema::migration_account()) {
    fwrite(STDERR, "Unexpected migration identity, grants, database, or prefix. Refusing execution.\n");
    exit(1);
}
fwrite(STDOUT, "Database identity verified: nexa_migrator@%\n");
fwrite(STDOUT, "Database: nexa_db\n");

if ($mode === '--check') {
    if (!Nexa_CMS_Schema::verify_installed_schema()) {
        fwrite(STDERR, "Installed schema verification failed.\n");
        exit(3);
    }

    fwrite(STDOUT, "Installed schema verification passed.\n");
    fwrite(STDOUT, "Schema version: " . get_option('nexa_cms_schema_version', '0') . "\n");
    exit(0);
}

if ($wpdb->get_var("SELECT GET_LOCK('nexa_db.schema_migration', 0)") !== '1') {
    fwrite(STDERR, "Migration lock unavailable. Check for another active migration.\n");
    exit(1);
}
try {
    try {
        Nexa_CMS_Schema::activate();
    } finally {
        $wpdb->query("SELECT RELEASE_LOCK('nexa_db.schema_migration')");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Migration failed. Inspect installed schema and triggers before retrying.\n");
    exit(1);
}

if (!Nexa_CMS_Schema::verify_installed_schema()) {
    fwrite(STDERR, "Post-migration verification failed.\n");
    exit(3);
}

fwrite(STDOUT, "Migration and post-migration verification passed.\n");
fwrite(STDOUT, "Schema version: " . get_option('nexa_cms_schema_version', '0') . "\n");
