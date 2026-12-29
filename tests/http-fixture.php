<?php
if (PHP_SAPI !== 'cli' || getenv('NEXA_TEST') !== '1'
    || getenv('WORDPRESS_DB_HOST') !== 'testdb:3306'
    || getenv('WORDPRESS_DB_USER') !== 'nexa_app') {
    exit(1);
}
require '/var/www/html/wp-load.php';
if ($wpdb->get_var('SELECT CURRENT_USER()') !== 'nexa_app@%') {
    throw new RuntimeException('Unexpected test identity.');
}
$input = json_decode(stream_get_contents(STDIN), true, 10, JSON_THROW_ON_ERROR);
foreach ($input['users'] as $user) {
    $id = wp_insert_user([
        'user_login' => $user['login'],
        'user_pass' => $user['password'],
        'user_email' => $user['login'] . '@example.test',
        'role' => 'administrator',
    ]);
    if (is_wp_error($id)) {
        throw new RuntimeException('Synthetic user creation failed.');
    }
}
$page = wp_insert_post([
    'post_type' => 'page',
    'post_status' => 'draft',
    'post_author' => $id,
    'post_title' => 'HTTP integration fixture',
    'post_name' => $input['slug'],
], true);
if (is_wp_error($page)) {
    throw new RuntimeException('Synthetic page creation failed.');
}
echo (int) $page;
