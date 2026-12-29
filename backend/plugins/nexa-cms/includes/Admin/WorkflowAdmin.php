<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Nexa_CMS_Workflow_Admin
{
    public static function register_menu(): void
    {
        $administrator = current_user_can('manage_options');
        $review = $administrator || current_user_can('nexa_view_review_queue');
        $publishing = $administrator || current_user_can('nexa_view_approved_queue');
        // Legacy editor history is mapped per assigned page. A bare capability
        // check would hide the menu from these editors.
        if (!$review && !$publishing && !current_user_can('nexa_view_workflow_history')
            && !in_array('nexa_page_editor', wp_get_current_user()->roles, true)) {
            return;
        }

        $hook = add_menu_page(
            'Nexa Workflow',
            'Nexa Workflow',
            'read',
            'nexa-workflow',
            [self::class, 'render_page'],
            'dashicons-clipboard',
            59
        );

        add_action('admin_enqueue_scripts', static function ($screen) use ($hook, $review, $publishing) {
            if ($screen !== $hook) {
                return;
            }
            wp_enqueue_script(
                'nexa-workflow',
                NEXA_CMS_URL . 'assets/js/workflow.js',
                ['wp-api-fetch'],
                NEXA_CMS_VERSION,
                true
            );
            wp_localize_script('nexa-workflow', 'NexaWorkflow', [
                'review' => (int) $review,
                'publishing' => (int) $publishing,
            ]);
        });
    }

    public static function render_page(): void
    {
        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'numberposts' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        ?>
        <div class="wrap" id="nexa-workflow">
            <h1>Nexa Workflow</h1>
            <p role="status" aria-live="polite"></p>
            <fieldset>
                <button type="button" class="button" id="nexa-refresh">Refresh</button>
                <div id="nexa-queues"></div>
                <h2>Page history</h2>
                <label for="nexa-history-page">Page</label>
                <select id="nexa-history-page">
                    <option value="">Choose a page</option>
                    <?php foreach ($pages as $page) :
                        if (Nexa_CMS_Workflow_Service::allowed('history', (int) $page->ID)) : ?>
                            <option value="<?php echo (int) $page->ID; ?>">
                                <?php echo esc_html($page->post_title . ' (#' . $page->ID . ')'); ?>
                            </option>
                        <?php endif;
                    endforeach; ?>
                </select>
                <div id="nexa-history"></div>
                <section id="nexa-revision" tabindex="-1" style="overflow-wrap:anywhere"></section>
            </fieldset>
        </div>
        <?php
    }
}
