<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Permission-aware Nexa Studio page builder administration screen.
 */
final class Nexa_CMS_Page_Builder_Admin
{
    private static ?string $hook_suffix = null;

    public static function register_menu(): void
    {
        self::$hook_suffix = add_submenu_page(
            'edit.php?post_type=page',
            'Nexa Page Builder',
            'Nexa Page Builder',
            'edit_pages',
            'nexa-page-builder',
            [self::class, 'render_page']
        );

        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    public static function enqueue_assets(string $hook): void
    {
        if (!$hook || $hook !== self::$hook_suffix) {
            return;
        }

        $page_id = absint($_GET['page_id'] ?? 0);

        if (
            $page_id < 1 ||
            !Nexa_CMS_Workflow_Service::allowed('save', $page_id)
        ) {
            return;
        }

        wp_enqueue_script(
            'nexa-page-builder',
            NEXA_CMS_URL . 'assets/js/page-builder.js',
            ['wp-api-fetch'],
            NEXA_CMS_VERSION,
            true
        );

        wp_localize_script(
            'nexa-page-builder',
            'NexaPageBuilder',
            [
                'pageId' => $page_id,
            ]
        );
    }

    /**
     * Return only pages the current user is authorized to edit.
     *
     * @return WP_Post[]
     */
    private static function get_accessible_pages(): array
    {
        $user_id = get_current_user_id();

        if ($user_id < 1) {
            return [];
        }

        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => ['publish', 'draft', 'pending'],
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        return array_values(array_filter(
            $pages,
            static function (WP_Post $page): bool {
                return Nexa_CMS_Workflow_Service::allowed('save', (int) $page->ID);
            }
        ));
    }

    public static function render_page(): void
    {
        if (!current_user_can('edit_pages')) {
            wp_die(
                'You are not allowed to access the Nexa Page Builder.',
                'Access denied',
                ['response' => 403]
            );
        }

        $pages = self::get_accessible_pages();
        $selected_page_id = absint($_GET['page_id'] ?? 0);
        $selected_page = null;

        if ($selected_page_id > 0) {
            if (!Nexa_CMS_Workflow_Service::allowed('save', $selected_page_id)
                || !in_array(get_post_status($selected_page_id), ['publish', 'draft', 'pending'], true)) {
                wp_die(
                    'You are not allowed to access this page.',
                    'Access denied',
                    ['response' => 403]
                );
            }

            $selected_page = get_post($selected_page_id);

            if (!$selected_page || $selected_page->post_type !== 'page') {
                wp_die(
                    'The requested page does not exist.',
                    'Page not found',
                    ['response' => 404]
                );
            }
        }

        echo '<div class="wrap">';
        echo '<h1>Nexa Page Builder</h1>';
        echo '<p>Select a page you are authorized to manage.</p>';

        if (!$pages) {
            echo '<div class="notice notice-info"><p>';
            echo 'No pages are currently assigned to your account.';
            echo '</p></div></div>';
            return;
        }

        echo '<table class="widefat striped">';
        echo '<thead><tr><th>Page</th><th>Slug</th><th>Status</th><th>Action</th></tr></thead><tbody>';

        foreach ($pages as $page) {
            $builder_url = add_query_arg(
                [
                    'page' => 'nexa-page-builder',
                    'page_id' => (int) $page->ID,
                ],
                admin_url('edit.php?post_type=page')
            );

            echo '<tr>';
            echo '<td>' . esc_html($page->post_title) . '</td>';
            echo '<td>' . esc_html($page->post_name) . '</td>';
            echo '<td>' . esc_html($page->post_status) . '</td>';
            echo '<td><a class="button" href="' . esc_url($builder_url) . '">Open builder</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        if ($selected_page instanceof WP_Post) {
            echo '<hr>';
            echo '<h2>Editing: ' . esc_html($selected_page->post_title) . '</h2>';
            echo '<p>Status: <strong>' . esc_html($selected_page->post_status) . '</strong></p>';
            echo '<div id="nexa-page-builder-app" aria-live="polite">';
            echo '<p>Loading page content…</p>';
            echo '</div>';
        }

        echo '</div>';
    }
}
