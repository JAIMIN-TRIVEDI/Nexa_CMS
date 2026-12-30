<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Nexa_CMS_Page_Permissions_Admin
{
    public static function register_menu(): void
    {
        add_menu_page(
            'Nexa Page Permissions',
            'Nexa CMS',
            'nexa_manage_workflow_assignments',
            'nexa-page-permissions',
            [self::class, 'render_page'],
            'dashicons-lock',
            58
        );
    }

    public static function grant_permission(): void
    {
        self::authorize_request();
        check_admin_referer('nexa_grant_page_permission');

        [$user_id, $page_id, $scope] = self::assignment_input();

        $result = Nexa_CMS_Page_Permission_Service::grant(
            $user_id,
            $page_id,
            $scope
        );

        if (is_wp_error($result)) {
            wp_die(
                esc_html($result->get_error_message()),
                'Permission assignment failed',
                ['response' => 400]
            );
        }

        self::redirect('granted');
    }

    public static function revoke_permission(): void
    {
        self::authorize_request();
        check_admin_referer('nexa_revoke_page_permission');

        [$user_id, $page_id, $scope] = self::assignment_input();

        $result = Nexa_CMS_Page_Permission_Service::revoke(
            $user_id,
            $page_id,
            $scope
        );

        if (is_wp_error($result)) {
            wp_die(
                esc_html($result->get_error_message()),
                'Permission revocation failed',
                ['response' => 400]
            );
        }

        self::redirect('revoked');
    }

    private static function assignment_input(): array
    {
        $user = $_POST['user_id'] ?? null;
        $page = $_POST['page_id'] ?? null;
        $scope = $_POST['scope'] ?? 'editor';
        foreach ([$user, $page] as $value) {
            if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)
                || (string) (int) $value !== $value) {
                wp_die('Invalid assignment identifier.', 'Invalid request', ['response' => 400]);
            }
        }
        if (!in_array($scope, ['editor', 'reviewer', 'publisher'], true)) {
            wp_die('Invalid assignment scope.', 'Invalid request', ['response' => 400]);
        }
        return [(int) $user, (int) $page, $scope];
    }

    private static function authorize_request(): void
    {
        if (!current_user_can('nexa_manage_workflow_assignments')) {
            wp_die(
                'You are not allowed to manage Nexa page permissions.',
                'Access denied',
                ['response' => 403]
            );
        }
    }

    private static function redirect(string $notice): void
    {
        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'nexa-page-permissions',
                    'nexa_notice' => $notice,
                ],
                admin_url('admin.php')
            )
        );

        exit;
    }

    public static function render_page(): void
    {
        self::authorize_request();

        $users = get_users([
            'role__in' => ['nexa_page_editor', 'nexa_reviewer', 'nexa_publisher'],
            'orderby' => 'display_name',
            'order' => 'ASC',
        ]);

        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => [
                'publish',
                'draft',
                'pending',
                'private',
                'future',
            ],
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        $assignments =
            Nexa_CMS_Page_Permission_Service::get_all_assignments();

        echo '<div class="wrap">';
        echo '<h1>Nexa Page Permissions</h1>';
        echo '<p>Assign each responsibility separately. The account also needs the corresponding role or capabilities.</p>';

        $notice = sanitize_key($_GET['nexa_notice'] ?? '');

        if ($notice === 'granted') {
            echo '<div class="notice notice-success is-dismissible"><p>Page access assigned.</p></div>';
        } elseif ($notice === 'revoked') {
            echo '<div class="notice notice-success is-dismissible"><p>Page access revoked.</p></div>';
        }

        echo '<h2>Assign page access</h2>';

        if (!$users) {
            echo '<p>Assign a Nexa editor, reviewer or publisher role to an account first.</p>';
        } elseif (!$pages) {
            echo '<p>No WordPress pages are available.</p>';
        } else {
            echo '<form method="post" action="' .
                esc_url(admin_url('admin-post.php')) . '">';

            echo '<input type="hidden" name="action" value="nexa_grant_page_permission">';

            wp_nonce_field('nexa_grant_page_permission');

            echo '<table class="form-table"><tbody>';

            echo '<tr><th><label for="nexa-user">Account</label></th><td>';
            echo '<select required name="user_id" id="nexa-user">';

            foreach ($users as $user) {
                printf(
                    '<option value="%d">%s (%s)</option>',
                    (int) $user->ID,
                    esc_html($user->display_name),
                    esc_html($user->user_email)
                );
            }

            echo '</select></td></tr>';

            echo '<tr><th><label for="nexa-scope">Responsibility</label></th><td>';
            echo '<select required name="scope" id="nexa-scope">';
            echo '<option value="editor">Editor</option><option value="reviewer">Reviewer</option>';
            echo '<option value="publisher">Publisher</option></select></td></tr>';
            echo '<tr><th><label for="nexa-page">Page</label></th><td>';
            echo '<select required name="page_id" id="nexa-page">';

            foreach ($pages as $page) {
                printf(
                    '<option value="%d">%s [%s]</option>',
                    (int) $page->ID,
                    esc_html($page->post_title),
                    esc_html($page->post_status)
                );
            }

            echo '</select></td></tr>';

            echo '</tbody></table>';

            submit_button('Assign page access');

            echo '</form>';
        }

        echo '<hr>';
        echo '<h2>Current assignments</h2>';

        if (!$assignments) {
            echo '<p>No page assignments have been created.</p>';
        } else {
            echo '<table class="widefat striped">';
            echo '<thead><tr>';
            echo '<th>Account</th><th>Responsibility</th>';
            echo '<th>Page</th>';
            echo '<th>Granted by</th>';
            echo '<th>Created</th>';
            echo '<th>Action</th>';
            echo '</tr></thead><tbody>';

            foreach ($assignments as $assignment) {
                $user = get_userdata((int) $assignment['user_id']);
                $page = get_post((int) $assignment['page_id']);
                $granter = get_userdata((int) $assignment['granted_by']);

                echo '<tr>';

                echo '<td>' . esc_html(
                    $user ? $user->display_name : 'Unknown user'
                ) . '</td>';
                echo '<td>' . esc_html(ucfirst($assignment['scope'])) . '</td>';

                echo '<td>' . esc_html(
                    $page ? $page->post_title : 'Unknown page'
                ) . '</td>';

                echo '<td>' . esc_html(
                    $granter ? $granter->display_name : 'Unknown'
                ) . '</td>';

                echo '<td>' . esc_html($assignment['created_at']) . '</td>';

                echo '<td>';

                echo '<form method="post" action="' .
                    esc_url(admin_url('admin-post.php')) . '">';

                echo '<input type="hidden" name="action" value="nexa_revoke_page_permission">';
                echo '<input type="hidden" name="scope" value="' . esc_attr($assignment['scope']) . '">';

                echo '<input type="hidden" name="user_id" value="' .
                    (int) $assignment['user_id'] . '">';

                echo '<input type="hidden" name="page_id" value="' .
                    (int) $assignment['page_id'] . '">';

                wp_nonce_field('nexa_revoke_page_permission');

                submit_button(
                    'Revoke',
                    'delete',
                    'submit',
                    false
                );

                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }

        echo '</div>';
    }
}
