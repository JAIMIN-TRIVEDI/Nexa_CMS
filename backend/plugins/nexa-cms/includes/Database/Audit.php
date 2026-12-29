<?php
defined('ABSPATH') || exit;

final class Nexa_CMS_Audit
{
    // Called inside the transaction holding the page lock.
    public static function record(int $page, string $action, string $reason, ?string $hash = null, ?string $from = null)
    {
        global $wpdb;
        $workflow = Nexa_CMS_Workflow_Repository::get($page);
        if (is_wp_error($workflow)) {
            return $workflow;
        }
        $state = $workflow['state'] ?? 'draft';
        $ok = $wpdb->insert($wpdb->prefix . 'workflow_events', [
            'event_uuid' => wp_generate_uuid4(),
            'page_id' => $page,
            'actor_user_id' => get_current_user_id(),
            'action' => $action,
            'from_state' => $from ?? $state,
            'to_state' => $state,
            'content_hash' => $hash,
            'reason' => $reason,
            'correlation_id' => wp_generate_uuid4(),
            'created_at' => current_time('mysql', true),
        ]);
        return $ok === 1 ? true : new WP_Error('nexa_audit', 'Audit write failed.', ['status' => 500]);
    }

    public static function evidence(array $revision, string $action): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}workflow_events
             WHERE page_id=%d AND revision_id=%d AND action=%s AND content_hash=%s LIMIT 1",
            $revision['pageId'], $revision['id'], $action, $revision['contentHash']
        ));
    }

    public static function history(int $page)
    {
        global $wpdb;
        if (!Nexa_CMS_Workflow_Service::allowed('history', $page)) {
            return Nexa_CMS_Workflow_Service::denied();
        }
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}workflow_events WHERE page_id=%d ORDER BY id DESC", $page
        ), ARRAY_A);
        return $wpdb->last_error ? new WP_Error('nexa_history', 'History unavailable.', ['status' => 500])
            : ['events' => $events];
    }
}
