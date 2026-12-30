<?php
// Only inspect synthetic databases. Drift tests substitute query results in this process.
if (PHP_SAPI !== 'cli' || getenv('NEXA_TEST') !== '1' || getenv('WORDPRESS_DB_HOST') !== 'testdb:3306') {
    exit(2);
}
require '/var/www/html/wp-load.php';

$count = 0;
function db_expect(bool $condition, string $label): void
{
    global $count;
    if (!$condition) {
        throw new RuntimeException("Database check failed: $label");
    }
    ++$count;
}

function substitute_query(string $needle, string $replacement, callable $test): void
{
    $matched = false;
    $filter = static function ($query) use ($needle, $replacement, &$matched) {
        if (str_contains($query, $needle)) {
            $matched = true;
            return $replacement;
        }
        return $query;
    };
    add_filter('query', $filter);
    try {
        db_expect($test() && $matched, "schema guard for $needle");
    } finally {
        remove_filter('query', $filter);
    }
}

$role = $argv[1] ?? '';
if (!in_array($role, ['runtime', 'migrator'], true)) {
    exit(2);
}
$runtime = $role === 'runtime';
$user = $runtime ? 'nexa_app' : 'nexa_migrator';
db_expect($wpdb->get_var('SELECT CURRENT_USER()') === "$user@%", 'active account');
db_expect($wpdb->get_var('SELECT DATABASE()') === 'nexa_db' && $wpdb->prefix === 'nexa_', 'target');
db_expect(get_option('nexa_cms_schema_version') === '3', 'installed version');
db_expect(Nexa_CMS_Schema::migration_account() === !$runtime, 'account separation');

// Both roles must have no global admin rights, delegation or active role.
db_expect($wpdb->get_var('SELECT CURRENT_ROLE()') === null && !$wpdb->last_error, 'no active role');
db_expect($wpdb->get_col('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES') === ['USAGE'],
    'only global usage');
foreach (['TABLE', 'COLUMN'] as $scope) {
    db_expect($wpdb->get_var("SELECT COUNT(*) FROM information_schema.{$scope}_PRIVILEGES") === '0',
        "$scope grants");
}
$rows = $wpdb->get_results(
    'SELECT GRANTEE,TABLE_SCHEMA,PRIVILEGE_TYPE,IS_GRANTABLE FROM information_schema.SCHEMA_PRIVILEGES'
);
$privileges = [];
foreach ($rows as $row) {
    if ($row->GRANTEE !== "'$user'@'%'" || $row->IS_GRANTABLE !== 'NO'
        || !in_array($row->TABLE_SCHEMA, ['nexa_db', 'nexa\_db'], true)) {
        throw new RuntimeException('Unexpected schema grant scope.');
    }
    $privileges[] = $row->PRIVILEGE_TYPE;
}
sort($privileges);
$crud = ['DELETE', 'INSERT', 'SELECT', 'UPDATE'];
db_expect($runtime ? $privileges === $crud : !array_diff([...$crud, 'ALTER', 'CREATE', 'INDEX', 'TRIGGER'], $privileges),
    'required privileges and runtime allowlist');

// Keep failure paths read-only even if a regression skips a safety check.
add_filter('query', static function ($sql) {
    if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE)\b/i', $sql)) {
        throw new LogicException('An unexpected write reached the database test.');
    }
    return $sql;
}, PHP_INT_MAX);

if (!$runtime) {
    db_expect(Nexa_CMS_Schema::verify_installed_schema(), 'real installed schema');
    $triggers = $wpdb->get_col('SELECT DEFINER FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()');
    db_expect(count($triggers) === 4 && array_unique($triggers) === ['nexa_migrator@%'], 'four migrator triggers');
    $invalid = static fn() => !Nexa_CMS_Schema::verify_installed_schema();
    substitute_query('FROM information_schema.SCHEMA_PRIVILEGES',
        'SELECT GRANTEE,TABLE_SCHEMA,PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE 0',
        static fn() => !Nexa_CMS_Schema::migration_account());
    substitute_query('FROM information_schema.TRIGGERS',
        "SELECT EVENT_MANIPULATION,ACTION_TIMING,EVENT_OBJECT_TABLE,
                CONCAT('altered ',ACTION_STATEMENT) AS ACTION_STATEMENT
         FROM information_schema.TRIGGERS WHERE TRIGGER_NAME='nexa_page_revisions_block_update'", $invalid);
    foreach (['1 AS Non_unique, NULL AS Sub_part', '0 AS Non_unique, 1 AS Sub_part'] as $change) {
        substitute_query('SHOW INDEX FROM nexa_page_revisions',
            "SELECT INDEX_NAME AS Key_name,SEQ_IN_INDEX AS Seq_in_index,COLUMN_NAME AS Column_name,$change
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='nexa_page_revisions'",
            $invalid);
    }
    substitute_query('SELECT ENGINE FROM information_schema.TABLES', "SELECT 'MyISAM'", $invalid);
    add_filter('pre_option_nexa_cms_schema_version', static fn() => '999');
    db_expect($invalid(), 'future version rejected by check');
}
$denied = false;
try {
    Nexa_CMS_Schema::activate();
} catch (RuntimeException $error) {
    $denied = str_contains($error->getMessage(), $runtime ? 'account verification' : 'Unknown schema version');
}
db_expect($denied, 'activation refused before any write');
echo "$count database $role checks passed\n";
