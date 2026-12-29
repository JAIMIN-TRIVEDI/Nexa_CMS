<?php
if (PHP_SAPI !== 'cli' || getenv('NEXA_TEST') !== '1'
    || getenv('WORDPRESS_DB_HOST') !== 'testdb:3306'
    || getenv('WORDPRESS_DB_USER') !== 'nexa_migrator') {
    exit(1);
}
define('WP_INSTALLING', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:18085';
$_SERVER['REQUEST_URI'] = '/wp-admin/install.php';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail', '__return_true');
if (!is_blog_installed()) {
    wp_install('Nexa fixture', 'fixture', 'fixture@example.test', false, '', wp_generate_password(40));
}
wp_installing(false);
if (is_wp_error(activate_plugin('nexa-cms/nexa-cms.php'))) {
    throw new RuntimeException('Fixture plugin activation failed.');
}
echo "Fixture installed.\n";
