<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manages Nexa Studio user-to-page permissions.
 */
final class Nexa_CMS_Page_Permission_Service
{
    /**
     * Return the permission table name.
     */
    private static function table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'user_page_permissions';
    }

    /**
     * Validate that a user and page exist.
     */
    private static function validate_user_and_page(
        int $user_id,
        int $page_id
    ) {
        if ($user_id < 1 || !get_userdata($user_id)) {
            return new WP_Error(
                'nexa_invalid_user',
                'The requested WordPress user does not exist.',
                ['status' => 404]
            );
        }

        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return new WP_Error(
                'nexa_invalid_page',
                'The requested WordPress page does not exist.',
                ['status' => 404]
            );
        }

        return true;
    }

    /**
     * Check whether an assignment exists.
     */
    public static function has_assignment(
        int $user_id,
        int $page_id
    ): bool {
        global $wpdb;

        if ($user_id < 1 || $page_id < 1) {
            return false;
        }

        $table = self::table_name();

        $assignment = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table}
                 WHERE user_id = %d AND page_id = %d
                 LIMIT 1",
                $user_id,
                $page_id
            )
        );

        return $assignment !== null;
    }

    /**
     * Check whether a user can edit a particular page.
     *
     * Administrators with manage_options retain access to all pages.
     * Other users require both WordPress capability and Nexa assignment.
     */
    public static function can_edit_page(
        int $user_id,
        int $page_id
    ): bool {
        if ($user_id < 1 || $page_id < 1) {
            return false;
        }

        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return false;
        }

        if (user_can($user_id, 'manage_options')) {
            return true;
        }

        if (!user_can($user_id, 'edit_post', $page_id)) {
            return false;
        }

        return self::has_assignment($user_id, $page_id);
    }

    /** Resolve explicit page scope independently of action authority. */
    public static function has_scope(int $user_id, int $page_id, string $scope): bool
    {
        global $wpdb;
        if ($user_id < 1 || $page_id < 1) {
            return false;
        }
        if ($scope === 'editor') {
            return self::has_assignment($user_id, $page_id);
        }
        if (!in_array($scope, ['reviewer', 'publisher'], true)) {
            return false;
        }

        // Read the latest immutable decision directly. No mutable second copy or scope cache.
        $decision = $wpdb->get_var($wpdb->prepare(
            "SELECT action FROM {$wpdb->prefix}workflow_events
             WHERE page_id = %d AND action IN (%s, %s) AND reason = %s
             ORDER BY id DESC LIMIT 1",
            $page_id, "grant_$scope", "revoke_$scope", "user_id=$user_id"
        ));
        return $decision === "grant_$scope";
    }

    public static function grant(int $user_id, int $page_id, string $scope = 'editor')
    {
        return self::assign($user_id, $page_id, $scope, true);
    }

    public static function revoke(int $user_id, int $page_id, string $scope = 'editor')
    {
        return self::assign($user_id, $page_id, $scope, false);
    }

    private static function assign(int $user_id, int $page_id, string $scope, bool $grant)
    {
        if (!current_user_can('nexa_manage_workflow_assignments')) {
            return new WP_Error(
                'nexa_permission_management_forbidden',
                'You are not allowed to manage page assignments.',
                ['status' => 403]
            );
        }
        if (!in_array($scope, ['editor', 'reviewer', 'publisher'], true)) {
            return new WP_Error('nexa_scope_invalid', 'Unknown assignment scope.', ['status' => 400]);
        }

        return Nexa_CMS_Transaction_Manager::run(static function ($wpdb) use ($user_id, $page_id, $scope, $grant) {
            $locked = $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'page' FOR UPDATE",
                $page_id
            ));
            if (!$locked) {
                return new WP_Error('nexa_invalid_page', 'Could not lock the requested page.', ['status' => 409]);
            }
            $valid = self::validate_user_and_page($user_id, $page_id);
            if (is_wp_error($valid)) {
                return $valid;
            }
            if ($grant) {
                $user = get_userdata($user_id);
                $eligible = match ($scope) {
                    'editor' => in_array('nexa_page_editor', $user->roles, true),
                    'reviewer' => user_can($user, 'nexa_view_review_queue'),
                    'publisher' => user_can($user, 'nexa_view_approved_queue'),
                };
                if (!$eligible) {
                    return new WP_Error(
                        'nexa_invalid_role',
                        'The selected account lacks the required role or queue capability.',
                        ['status' => 400]
                    );
                }
            }

            $assigned = self::has_scope($user_id, $page_id, $scope);
            if ($wpdb->last_error !== '') {
                return new WP_Error('nexa_assignment_read', 'Cannot read assignments.', ['status' => 500]);
            }
            if ($assigned === $grant) {
                return true;
            }
            if ($scope === 'editor') {
                $pair = ['user_id' => $user_id, 'page_id' => $page_id];
                $changed = $grant
                    ? $wpdb->insert(self::table_name(), $pair + ['granted_by' => get_current_user_id()], ['%d', '%d', '%d'])
                    : $wpdb->delete(self::table_name(), $pair, ['%d', '%d']);
                if ($changed !== 1) {
                    return new WP_Error('nexa_assignment_write', 'Cannot change assignment.', ['status' => 500]);
                }
            }
            return Nexa_CMS_Audit::record($page_id, ($grant ? 'grant_' : 'revoke_') . $scope, "user_id=$user_id");
        });
    }

    /**
     * Retrieve the page IDs assigned to a user.
     *
     * @return int[]
     */
    public static function get_user_page_ids(int $user_id): array
    {
        global $wpdb;

        if ($user_id < 1) {
            return [];
        }

        $table = self::table_name();

        $page_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT page_id FROM {$table}
                 WHERE user_id = %d
                 ORDER BY page_id ASC",
                $user_id
            )
        );

        return array_map('intval', $page_ids);
    }

    /**
     * Retrieve all page assignments.
     *
     * @return array
     */
    public static function get_all_assignments(): array
    {
        global $wpdb;

        $table = self::table_name();

        $editors = $wpdb->get_results(
            "SELECT id, user_id, page_id, granted_by, created_at, 'editor' AS scope
             FROM {$table}
             ORDER BY user_id ASC, page_id ASC",
            ARRAY_A
        ) ?: [];

        $decisions = $wpdb->get_results(
            "SELECT id, page_id, actor_user_id AS granted_by, action, reason, created_at
             FROM {$wpdb->prefix}workflow_events
             WHERE action IN ('grant_reviewer','revoke_reviewer','grant_publisher','revoke_publisher')
             ORDER BY id",
            ARRAY_A
        );
        $scopes = [];
        foreach ($decisions as $event) {
            [$decision, $scope] = explode('_', $event['action'], 2);
            $user_id = (int) substr($event['reason'], strlen('user_id='));
            $key = $event['page_id'] . ":$scope:$user_id";
            if ($decision === 'grant') {
                $scopes[$key] = $event + compact('scope', 'user_id');
            } else {
                unset($scopes[$key]);
            }
        }
        return array_merge($editors, array_values($scopes));
    }


    /**
     * Restrict WordPress page editing to assigned users.
     *
     * This also protects standard WordPress editing interfaces.
     *
     * @param string[] $caps
     * @param string   $cap
     * @param int      $user_id
     * @param array    $args
     * @return string[]
     */
    public static function map_page_edit_capabilities(
        array $caps,
        string $cap,
        int $user_id,
        array $args
    ): array {
        if ($cap === 'nexa_manage_workflow_assignments') {
            // This is an administrator-only meta capability, never a standalone role grant.
            return ['manage_options'];
        }
        if (in_array($cap, ['nexa_save_draft', 'nexa_view_workflow_history'], true) && !empty($args[0])) {
            $user = get_userdata($user_id);
            // Keep Phase 5 editing available on assigned pages without changing stored roles.
            // Explicit denials and any other mapped restrictions still take precedence.
            if ($user && $caps === [$cap] && !array_key_exists($cap, $user->allcaps)
                && in_array('nexa_page_editor', $user->roles, true)
                && self::can_edit_page($user_id, (int) $args[0])) {
                return ['edit_pages'];
            }
        }
        if ($cap !== 'edit_post' || empty($args[0])) {
            return $caps;
        }

        $page_id = absint($args[0]);
        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return $caps;
        }

        // Administrators retain their existing WordPress access.
        if (user_can($user_id, 'manage_options')) {
            return $caps;
        }

        if (!self::has_assignment($user_id, $page_id)) {
            return ['do_not_allow'];
        }

        return $caps;
    }
}
