<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers structured metadata for Nexa Studio pages.
 */
final class Nexa_CMS_Page_Metadata
{
    public static function register(): void
    {
        foreach (['add', 'update', 'delete'] as $operation) {
            add_filter("{$operation}_post_metadata", [self::class, 'guard_key'], PHP_INT_MAX, 3);
        }
        add_filter('update_post_metadata_by_mid', [self::class, 'guard_id'], PHP_INT_MAX, 4);
        add_filter('delete_post_metadata_by_mid', [self::class, 'guard_id'], PHP_INT_MAX, 2);
        add_filter('wp_insert_post_empty_content', [self::class, 'guard_update'], PHP_INT_MAX, 2);
        add_filter('pre_trash_post', [self::class, 'guard_delete'], PHP_INT_MAX, 2);
        add_filter('pre_delete_post', [self::class, 'guard_delete'], PHP_INT_MAX, 2);
        add_filter('query', [self::class, 'guard_core_publish'], PHP_INT_MAX);

        register_post_meta('page', '_nexa_sections', [
            'type'              => 'array',
            'single'            => true,
            'show_in_rest'      => false,
            'sanitize_callback' => [self::class, 'sanitize_sections'],
            'auth_callback'     => '__return_false',
        ]);

        register_post_meta('page', '_nexa_schema_version', [
            'type'              => 'integer',
            'single'            => true,
            'show_in_rest'      => false,
            'sanitize_callback' => [self::class, 'sanitize_schema_version'],
            'auth_callback'     => '__return_false',
        ]);
    }

    /**
     * Validate and sanitize page sections.
     *
     * @param mixed $value
     * @return array|WP_Error
     */
    public static function sanitize_sections($value)
    {
        return Nexa_CMS_Section_Schema::validate($value);
    }

    /**
     * Accept only the currently supported schema version.
     *
     * @param mixed $value
     * @return int|WP_Error
     */
    public static function sanitize_schema_version($value)
    {
        if ($value !== 1 && $value !== '1') {
            return new WP_Error(
                'nexa_unsupported_schema_version',
                'The supplied content schema version is not supported.'
            );
        }

        return 1;
    }

    // Registered auth callbacks alone do not cover update_post_meta() or metadata-by-ID.
    public static function guard_key($result, $id, $key)
    {
        global $wpdb;
        $key = strtolower(rtrim((string) $key));
        if (in_array($key, ['_nexa_sections', '_nexa_schema_version'], true)) {
            return false;
        }
        // MariaDB's case/accent-insensitive collation can also match non-ASCII aliases.
        if (preg_match('/[^ -~]/', $key)) {
            $matches = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$wpdb->postmeta}
                 WHERE meta_key = %s AND meta_key IN ('_nexa_sections','_nexa_schema_version') LIMIT 1",
                $key
            ));
            if ($matches || $wpdb->last_error) {
                return false;
            }
        }
        return $result;
    }

    public static function guard_id($result, $id, $value = null, $new_key = false)
    {
        $meta = get_metadata_by_mid('post', $id);
        if (!$meta || self::guard_key(null, $id, $meta->meta_key) === false) {
            return false;
        }
        return self::guard_key($result, $id, $new_key);
    }

    private static function managed(int $id): bool
    {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT EXISTS(SELECT 1 FROM {$wpdb->postmeta}
                WHERE post_id = %d AND meta_key IN ('_nexa_sections','_nexa_schema_version'))
             OR EXISTS(SELECT 1 FROM {$wpdb->prefix}page_workflow WHERE page_id = %d)",
            $id, $id
        ));
        return $exists === null || (bool) $exists;
    }

    public static function guard_update($empty, $post): bool
    {
        return $empty || (!empty($post['ID']) && get_post_type($post['ID']) === 'page'
            && self::managed((int) $post['ID']));
    }

    public static function guard_delete($result, $post)
    {
        return $post->post_type === 'page' && self::managed($post->ID) ? false : $result;
    }

    /**
     * Core wp_publish_post() skips wp_insert_post() and updates a single column
     * directly, including via cron. Constrain that exact statement atomically.
     * The workflow service explicitly updates modification timestamps as well.
     */
    public static function guard_core_publish(string $sql): string
    {
        global $wpdb;
        $prefix = "UPDATE `{$wpdb->posts}` SET `post_status` = 'publish' WHERE `ID` = ";
        if (!str_starts_with($sql, $prefix)) {
            return $sql;
        }
        $id = trim(substr($sql, strlen($prefix)), "'");
        if (!ctype_digit($id)) {
            return $sql;
        }
        return $sql . $wpdb->prepare(
            " AND NOT EXISTS(SELECT 1 FROM {$wpdb->prefix}page_workflow WHERE page_id = %d)
              AND NOT EXISTS(SELECT 1 FROM {$wpdb->postmeta}
                WHERE post_id = %d AND meta_key IN ('_nexa_sections','_nexa_schema_version'))",
            $id, $id
        );
    }
}
