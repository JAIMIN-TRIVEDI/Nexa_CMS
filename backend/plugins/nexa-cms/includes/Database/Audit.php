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
        $actor = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT actor_user_id FROM {$wpdb->prefix}workflow_events
             WHERE page_id=%d AND revision_id=%d AND action=%s AND BINARY content_hash=%s ORDER BY id DESC LIMIT 1",
            $revision['pageId'], $revision['id'], $action, $revision['contentHash']
        ));
        return $actor > 0 && match ($action) {
            'submit' => $actor === $revision['submittedBy'],
            'approve' => $actor !== $revision['submittedBy'],
            'publish' => true,
            default => false,
        };
    }

    // A historical approval alone must never authorize a new publication.
    // Compare mutable state with the most recent immutable lifecycle decision.
    public static function matches(array $workflow): bool
    {
        global $wpdb;
        // Workflow version starts at one and advances once per state change.
        // Assignment decisions and ordinary draft saves keep the same state.
        $version = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 + COUNT(*) FROM {$wpdb->prefix}workflow_events
             WHERE page_id=%d AND from_state <> to_state", $workflow['page_id']
        ));
        if ($version === null || (int) $version !== (int) $workflow['workflow_version']) {
            return false;
        }
        $last = $wpdb->get_row($wpdb->prepare(
            "SELECT action, revision_id FROM {$wpdb->prefix}workflow_events
             WHERE page_id=%d AND action IN ('publish','restore','withdraw') ORDER BY id DESC LIMIT 1",
            $workflow['page_id']
        ));
        if ($wpdb->last_error || (int) ($last->revision_id ?? 0) !== (int) $workflow['published_revision_id']
            || (($last?->action === 'withdraw') !== ($workflow['state'] === 'withdrawn'))) {
            return false;
        }
        $event = $wpdb->get_row($wpdb->prepare(
            "SELECT action, to_state, actor_user_id, revision_id, content_hash
             FROM {$wpdb->prefix}workflow_events WHERE page_id=%d
             AND action IN ('submit','claim_review','release','cancel','approve','request_changes',
                            'return','publish','withdraw','restore','save_draft')
             ORDER BY id DESC LIMIT 1", $workflow['page_id']
        ));
        if (!$event || $event->to_state !== $workflow['state']) {
            return false;
        }
        $id = (int) $event->revision_id;
        $submitted = (int) $workflow['submitted_revision_id'];
        $claimed = (int) $workflow['review_claimed_by'];
        if ($workflow['state'] !== 'under_review' && $claimed !== 0) {
            return false;
        }
        $matches = match ($workflow['state']) {
            'draft' => $submitted === 0,
            'changes_requested' => $event->action === 'save_draft' || $event->action === 'return' || $submitted === $id,
            'submitted_for_review' => $submitted === $id,
            'under_review' => $submitted === $id && $claimed === (int) $event->actor_user_id,
            'approved' => $submitted === $id && (int) $workflow['approved_revision_id'] === $id,
            'published', 'withdrawn' => (int) $workflow['published_revision_id'] === $id,
            default => false,
        };
        if (!$matches || !$id) {
            return $matches && $event->action === 'save_draft';
        }
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}page_revisions WHERE id=%d AND page_id=%d AND BINARY content_hash=%s",
            $id, $workflow['page_id'], $event->content_hash
        ));
    }

    public static function matches_draft(array $draft): bool
    {
        global $wpdb;
        $event = $wpdb->get_row($wpdb->prepare(
            "SELECT actor_user_id, reason, content_hash FROM {$wpdb->prefix}workflow_events
             WHERE page_id=%d AND action='save_draft' ORDER BY id DESC LIMIT 1", $draft['pageId']
        ));
        $hash = Nexa_CMS_Payload_Canonicalizer::hash($draft['payload']);
        return $event && $draft['updatedBy'] === (int) $event->actor_user_id
            && $event->reason === 'draft_version=' . $draft['draftVersion']
            && is_string($hash) && hash_equals($hash, (string) $event->content_hash);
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
