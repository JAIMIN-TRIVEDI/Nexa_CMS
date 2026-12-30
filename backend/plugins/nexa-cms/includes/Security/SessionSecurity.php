<?php
defined('ABSPATH') || exit;

final class Nexa_CMS_Session_Security
{
    public static function register(): void
    {
        global $wpdb;
        // WordPress persists both role membership and direct grants in this
        // site's capabilities key. Session metadata uses a different key.
        foreach (['added', 'updated', 'deleted'] as $event) {
            add_action("{$event}_user_meta", [self::class, 'membership_changed'], 10, 3);
        }
        add_action("update_option_{$wpdb->prefix}user_roles", [self::class, 'roles_changed'], 10, 2);
        add_filter('wp_login_errors', [self::class, 'login_errors']);
    }

    public static function membership_changed($meta_ids, int $user_id, string $key): void
    {
        global $wpdb;
        if ($user_id > 0 && $key === $wpdb->get_blog_prefix() . 'capabilities') {
            WP_Session_Tokens::get_instance($user_id)->destroy_all();
        }
    }

    // A role definition can change without a membership write. Require a new
    // login for its members only. Leave normal page assignments to live checks.
    public static function roles_changed($before, $after): void
    {
        $changed = [];
        foreach (array_keys((array) $before + (array) $after) as $role) {
            if (($before[$role]['capabilities'] ?? null) !== ($after[$role]['capabilities'] ?? null)) {
                $changed[] = $role;
            }
        }
        if ($changed) {
            foreach (get_users(['role__in' => $changed, 'fields' => 'ID']) as $user_id) {
                WP_Session_Tokens::get_instance($user_id)->destroy_all();
            }
        }
    }

    public static function login_errors(WP_Error $errors): WP_Error
    {
        if (isset($_POST['log'], $_POST['pwd']) && array_intersect(
            ['invalid_username', 'invalid_email', 'incorrect_password'], $errors->get_error_codes()
        )) {
            return new WP_Error('nexa_login_failed', 'Unable to sign in. Check your login details and try again.');
        }
        return $errors;
    }
}
