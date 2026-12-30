<?php
defined('ABSPATH') || exit;

final class Nexa_CMS_Page_Content_Service
{
    // Compare canonical forms so a sanitizer or schema change cannot silently
    // change what a reviewer saw between submission and publication.
    public static function valid(array $record): bool
    {
        $payload = $record['payload'];
        if ($record['schemaVersion'] !== 1 || ($payload['schemaVersion'] ?? null) !== 1) {
            return false;
        }
        $sections = Nexa_CMS_Section_Schema::validate($payload['sections'] ?? null);
        return !is_wp_error($sections) && Nexa_CMS_Payload_Canonicalizer::canonicalize($payload)
            === Nexa_CMS_Payload_Canonicalizer::canonicalize(['schemaVersion' => 1, 'sections' => $sections]);
    }

    public static function verified(int $page, int $id)
    {
        $revision = Nexa_CMS_Revision_Repository::get($id);
        if (is_wp_error($revision) || $revision['pageId'] !== $page || !self::valid($revision)
            || !Nexa_CMS_Audit::evidence($revision, 'submit')) {
            return Nexa_CMS_Workflow_Service::conflict('Revision unavailable or invalid.');
        }
        return $revision;
    }

    public static function save(int $page, array $body)
    {
        $expected = $body['expectedWorkflowVersion'] ?? null;
        $version = $body['expectedDraftVersion'] ?? null;
        if (!is_int($expected) || $expected < 1 || !is_int($version) || $version < 0
            || (array_key_exists('schemaVersion', $body) && $body['schemaVersion'] !== 1)) {
            return new WP_Error('nexa_version', 'Provide valid draft and workflow versions and schema 1.', ['status' => 400]);
        }
        return Nexa_CMS_Workflow_Service::locked($page, 'save', $expected, static function ($post, $workflow) use ($page, $version, $body) {
            global $wpdb;
            $state = $workflow['state'] ?? 'draft';
            if (!in_array($state, ['draft', 'changes_requested', 'published'], true)) {
                return Nexa_CMS_Workflow_Service::conflict('Draft locked during review or withdrawal.');
            }
            if (!$workflow && !Nexa_CMS_Workflow_Service::eligible($post)) {
                return Nexa_CMS_Workflow_Service::conflict(
                    'Use a top-level page with a unique lowercase slug and empty native body, excerpt and password.'
                );
            }
            $sections = Nexa_CMS_Section_Schema::validate($body['sections'] ?? null);
            if (is_wp_error($sections)) {
                $sections->add_data(['status' => 400]);
                return $sections;
            }
            $payload = ['schemaVersion' => 1, 'sections' => $sections];
            $saved = Nexa_CMS_Draft_Repository::save($page, $payload, get_current_user_id(), $version);
            if (is_wp_error($saved)) {
                return $saved;
            }
            if ($state === 'published') {
                $changed = $wpdb->update($wpdb->prefix . 'page_workflow', [
                    'state' => 'draft', 'submitted_revision_id' => null, 'approved_revision_id' => null,
                    'workflow_version' => (int) $workflow['workflow_version'] + 1,
                    'updated_at' => current_time('mysql', true),
                ], ['page_id' => $page, 'workflow_version' => $workflow['workflow_version']]);
                if ($changed !== 1) {
                    return Nexa_CMS_Workflow_Service::conflict();
                }
            }
            $audit = Nexa_CMS_Audit::record($page, 'save_draft', 'draft_version=' . $saved['draftVersion'],
                hash('sha256', $saved['payload']), $state);
            return is_wp_error($audit) ? $audit : self::get($page);
        });
    }

    public static function get(int $page)
    {
        global $wpdb;
        if (!Nexa_CMS_Workflow_Service::allowed('save', $page)) {
            return Nexa_CMS_Workflow_Service::denied();
        }
        $post = get_post($page);
        $workflow = Nexa_CMS_Workflow_Repository::get($page);
        $draft = Nexa_CMS_Draft_Repository::get($page);
        if (is_wp_error($workflow) || is_wp_error($draft) || ($draft && (!self::valid($draft) || !Nexa_CMS_Audit::matches_draft($draft)))) {
            return new WP_Error('nexa_draft', 'Invalid or unavailable working draft.', ['status' => 500]);
        }
        $sections = $draft['payload']['sections'] ?? [];
        if (!$draft && metadata_exists('post', $page, '_nexa_sections')) {
            $sections = Nexa_CMS_Section_Schema::validate(get_post_meta($page, '_nexa_sections', true));
            if (is_wp_error($sections) || (int) get_post_meta($page, '_nexa_schema_version', true) !== 1) {
                return new WP_Error('nexa_legacy', 'Legacy content is invalid.', ['status' => 409]);
            }
        }
        $state = $workflow['state'] ?? 'draft';
        $id = (int) ($workflow['submitted_revision_id'] ?? 0);
        $revision = $id ? self::verified($page, $id) : null;
        if (is_wp_error($revision)) {
            return $revision;
        }
        $submit = Nexa_CMS_Workflow_Service::allowed('submit', $page);
        $feedback = $state === 'changes_requested' ? $wpdb->get_var($wpdb->prepare(
            "SELECT reason FROM {$wpdb->prefix}workflow_events WHERE page_id=%d
             AND action IN ('request_changes','return') ORDER BY id DESC LIMIT 1", $page
        )) : null;
        return ['success' => true, 'page' => [
            'id' => $page, 'pageId' => $page, 'title' => $post->post_title, 'slug' => $post->post_name,
            'status' => $post->post_status, 'schemaVersion' => 1, 'sections' => $sections,
            'draftVersion' => $draft['draftVersion'] ?? 0, 'workflowVersion' => (int) ($workflow['workflow_version'] ?? 1),
            'state' => $state, 'revisionId' => $id, 'contentHash' => $revision['contentHash'] ?? null,
            'feedback' => $feedback, 'canSave' => in_array($state, ['draft', 'changes_requested', 'published'], true),
            'canSubmit' => $submit && $draft && in_array($state, ['draft', 'changes_requested'], true),
            'canCancel' => $submit && $state === 'submitted_for_review'
                && (current_user_can('manage_options') || ($revision['submittedBy'] ?? 0) === get_current_user_id()),
        ]];
    }

    public static function published(string $slug)
    {
        global $wpdb;
        // Resolve both visibility gates and the most recent publication event
        // in one statement. Subsequent reads touch only immutable records.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT p.ID, p.post_title, p.post_name, w.published_revision_id, e.content_hash
             FROM {$wpdb->posts} p JOIN {$wpdb->prefix}page_workflow w ON w.page_id=p.ID
             JOIN {$wpdb->prefix}workflow_events e ON e.id=(
                SELECT MAX(id) FROM {$wpdb->prefix}workflow_events
                WHERE page_id=p.ID AND action IN ('publish','restore','withdraw'))
             WHERE p.post_type='page' AND p.post_status='publish' AND p.post_password=''
             AND p.post_parent=0 AND p.post_name=%s AND w.withdrawn_at IS NULL AND w.withdrawn_by IS NULL
             AND w.state IN ('published','draft','submitted_for_review','under_review','changes_requested','approved')
             AND e.action IN ('publish','restore') AND e.revision_id=w.published_revision_id", $slug
        ));
        $missing = new WP_Error('nexa_page_not_found', 'Published page unavailable.', ['status' => 404]);
        if (!$row || !is_string($row->content_hash) || $row->post_name !== $slug) {
            return $missing;
        }
        $revision = self::verified((int) $row->ID, (int) $row->published_revision_id);
        if (is_wp_error($revision) || !hash_equals($revision['contentHash'], $row->content_hash)
            || !Nexa_CMS_Audit::evidence($revision, 'approve') || !Nexa_CMS_Audit::evidence($revision, 'publish')) {
            return $missing;
        }
        return ['success' => true, 'page' => [
            'id' => (int) $row->ID, 'slug' => $row->post_name, 'title' => $row->post_title,
            'schemaVersion' => 1, 'sections' => array_values(array_filter(
                $revision['payload']['sections'], static fn($section) => $section['visible'] === true
            )),
        ]];
    }
}
