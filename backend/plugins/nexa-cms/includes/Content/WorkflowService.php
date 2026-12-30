<?php
defined('ABSPATH') || exit;

final class Nexa_CMS_Workflow_Service
{
    private const RIGHTS = [
        'save' => ['editor', 'save_draft'],
        'submit' => ['editor', 'submit_revision'],
        'cancel' => ['editor', 'submit_revision'],
        'review-queue' => ['reviewer', 'view_review_queue'],
        'claim' => ['reviewer', 'claim_review'],
        'release' => ['reviewer', 'claim_review'],
        'approve' => ['reviewer', 'approve_revision'],
        'request-changes' => ['reviewer', 'request_changes'],
        'publishing-queue' => ['publisher', 'view_approved_queue'],
        'publish' => ['publisher', 'publish_revision'],
        'withdraw' => ['publisher', 'withdraw_publication'],
        'restore' => ['publisher', 'restore_publication'],
    ];

    public static function denied(): WP_Error
    {
        return new WP_Error('nexa_forbidden', 'Workflow access denied.', ['status' => is_user_logged_in() ? 403 : 401]);
    }

    public static function conflict(string $message = 'Workflow changed. Reload before retrying.'): WP_Error
    {
        return new WP_Error('nexa_conflict', $message, ['status' => 409]);
    }

    public static function allowed(string $action, int $page): bool
    {
        $user = get_current_user_id();
        if (!$user || $page < 1 || get_post_type($page) !== 'page') {
            return false;
        }
        if (!isset(self::RIGHTS[$action]) && !in_array($action, ['history', 'return'], true)) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        if ($action === 'history') {
            return current_user_can('nexa_view_workflow_history', $page) &&
                (self::allowed('save', $page) || self::allowed('review-queue', $page)
                    || self::allowed('publishing-queue', $page));
        }
        if (!isset(self::RIGHTS[$action])) {
            return false;
        }
        [$scope, $cap] = self::RIGHTS[$action];
        return current_user_can('nexa_' . $cap, $page)
            && Nexa_CMS_Page_Permission_Service::has_scope($user, $page, $scope)
            && ($scope !== 'editor' || current_user_can('edit_post', $page));
    }

    public static function revision(int $id)
    {
        global $wpdb;
        $page = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT page_id FROM {$wpdb->prefix}page_revisions WHERE id=%d", $id
        ));
        if (!self::allowed('history', $page)) {
            return self::denied();
        }
        $revision = Nexa_CMS_Page_Content_Service::verified($page, $id);
        return is_wp_error($revision) ? $revision : ['revision' => $revision];
    }

    public static function queue(string $queue)
    {
        global $wpdb;
        if (!isset(self::RIGHTS[$queue]) || (!current_user_can('manage_options')
            && !current_user_can('nexa_' . self::RIGHTS[$queue][1]))) {
            return self::denied();
        }
        $rows = $wpdb->get_results("SELECT w.*, p.post_title FROM {$wpdb->prefix}page_workflow w
            JOIN {$wpdb->posts} p ON p.ID=w.page_id WHERE p.post_type='page'
            AND p.post_status IN ('draft','publish','pending') ORDER BY w.updated_at, w.id", ARRAY_A);
        if ($wpdb->last_error) {
            return new WP_Error('nexa_queue', 'Queue unavailable.', ['status' => 500]);
        }
        $items = [];
        foreach ($rows as $row) {
            $page = (int) $row['page_id'];
            if (!self::allowed($queue, $page)) {
                continue;
            }
            $state = $row['state'];
            $owner = (int) $row['review_claimed_by'];
            $published = (int) $row['published_revision_id'];
            $revision = (int) $row['submitted_revision_id'];
            if ($queue === 'review-queue') {
                $actions = match ($state) {
                    'submitted_for_review' => ['claim'],
                    'under_review' => $owner === get_current_user_id() ? ['release', 'approve', 'request-changes']
                        : (current_user_can('manage_options') ? ['release'] : []),
                    default => null,
                };
                if ($actions === null) {
                    continue;
                }
            } else {
                $actions = $state === 'approved' ? ['publish', 'return'] : [];
                if ($published) {
                    $actions[] = $state === 'withdrawn' ? 'restore' : 'withdraw';
                    if ($state !== 'approved') {
                        $revision = $published;
                    }
                }
                if (!$actions) {
                    continue;
                }
            }
            $items[] = [
                'pageId' => $page, 'title' => $row['post_title'], 'state' => $state,
                'workflowVersion' => (int) $row['workflow_version'], 'revisionId' => $revision,
                'claimedBy' => $owner, 'publishedRevisionId' => $published,
                'actions' => array_values(array_filter($actions, fn($a) => self::allowed($a, $page))),
            ];
        }
        return ['items' => $items];
    }

    // Lock the native row before any consistent reads, including scope and draft checks.
    public static function locked(int $page, string $action, int $expected, callable $operation)
    {
        return Nexa_CMS_Transaction_Manager::run(static function ($db) use ($page, $action, $expected, $operation) {
            $post = $db->get_row($db->prepare(
                "SELECT * FROM {$db->posts} WHERE ID=%d AND post_type='page' FOR UPDATE", $page
            ));
            if (!$post || !self::allowed($action, $page)) {
                return self::denied();
            }
            if (!in_array($post->post_status, ['draft', 'pending', 'publish'], true)) {
                return self::conflict('Unsupported native page state.');
            }
            $workflow = Nexa_CMS_Workflow_Repository::get($page);
            if (is_wp_error($workflow)) {
                return $workflow;
            }
            if ((int) ($workflow['workflow_version'] ?? 1) !== $expected) {
                return self::conflict();
            }
            if ($workflow && !Nexa_CMS_Audit::matches($workflow)) {
                return self::conflict('Workflow evidence is inconsistent.');
            }
            return $operation($post, $workflow);
        });
    }

    // Native fields are locked once a workflow exists. Reject unsuitable
    // native pages before enrolling them, and recheck on every activation.
    public static function eligible(object $post): bool
    {
        return $post->post_password === '' && $post->post_content === '' && $post->post_excerpt === ''
            && !$post->post_parent && preg_match('/^[a-z0-9-]+$/D', $post->post_name)
            && wp_unique_post_slug($post->post_name, (int) $post->ID, 'publish', 'page', 0) === $post->post_name;
    }

    public static function act(string $action, int $page, int $id, array $body)
    {
        global $wpdb;
        $expected = $body['expectedWorkflowVersion'] ?? null;
        $reason = $body['reason'] ?? '';
        if (!is_int($expected) || $expected < 1 || !is_string($reason) || strlen($reason) > 8000 ||
            ($action === 'submit' ? !is_int($body['expectedDraftVersion'] ?? null)
                : (!is_string($body['contentHash'] ?? null) || $id < 1))) {
            return new WP_Error('nexa_input', 'Check expected versions, revision, hash and reason.', ['status' => 400]);
        }
        $reason = sanitize_textarea_field($reason);
        if (!$page && !in_array($action, ['submit', 'withdraw', 'restore'], true)) {
            $page = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT page_id FROM {$wpdb->prefix}page_revisions WHERE id=%d", $id
            ));
        }
        $native = in_array($action, ['publish', 'withdraw', 'restore'], true);
        $result = self::locked($page, $action, $expected, static function ($post, $workflow) use (
            $wpdb, $action, $page, $id, $body, $reason, $expected, $native
        ) {
            if (!$workflow) {
                return self::conflict('Save a draft first.');
            }
            $actor = get_current_user_id();
            if ($action === 'submit') {
                $draft = Nexa_CMS_Draft_Repository::get($page);
                if (is_wp_error($draft)) {
                    return $draft;
                }
                if (!$draft || $draft['draftVersion'] !== $body['expectedDraftVersion']) {
                    return self::conflict('Draft changed. Reload before submitting.');
                }
                if (!Nexa_CMS_Page_Content_Service::valid($draft) || !Nexa_CMS_Audit::matches_draft($draft)) {
                    return self::conflict('Invalid stored draft.');
                }
                $revision = Nexa_CMS_Revision_Repository::create($page, $draft['payload'], $actor);
            } else {
                $revision = Nexa_CMS_Page_Content_Service::verified($page, $id);
            }
            if (is_wp_error($revision)) {
                return $revision;
            }
            if ($action !== 'submit' && !hash_equals($revision['contentHash'], $body['contentHash'])) {
                return self::conflict('Content hash mismatch.');
            }
            if ($revision['submittedBy'] === $actor && ($action === 'approve' ||
                ($action === 'publish' && !current_user_can('manage_options')))) {
                return self::denied();
            }
            if ($action === 'cancel' && $actor !== $revision['submittedBy'] && !current_user_can('manage_options')) {
                return self::denied();
            }
            if ($native && (!Nexa_CMS_Audit::evidence($revision, 'approve') ||
                ($action !== 'publish' && !Nexa_CMS_Audit::evidence($revision, 'publish')))) {
                return self::conflict('Missing approval or publication evidence.');
            }
            $event = match ($action) {
                'claim' => 'claim_review',
                'request-changes' => 'request_changes',
                default => $action,
            };
            $result = Nexa_CMS_Workflow_Repository::transition(
                $page, $event, $actor, $expected, $revision['id'], $reason, wp_generate_uuid4()
            );
            if (is_wp_error($result)) {
                return $result;
            }
            if ($native) {
                $status = $action === 'withdraw' ? 'draft' : 'publish';
                if (($action === 'withdraw' && $post->post_status !== 'publish') ||
                    ($action === 'restore' && $post->post_status !== 'draft')) {
                    return self::conflict('Unexpected native publication state.');
                }
                if ($status === 'publish' && !self::eligible($post)) {
                    return self::conflict('Publication requires a unique top-level slug and empty native body, excerpt and password.');
                }
                $updated = $wpdb->update($wpdb->posts, [
                    'post_status' => $status, 'post_modified' => current_time('mysql'),
                    'post_modified_gmt' => current_time('mysql', true),
                ], ['ID' => $page]);
                if ($updated === false || ($post->post_status !== $status && !$updated)) {
                    return new WP_Error('nexa_native', 'Native status update failed.', ['status' => 500]);
                }
            }
            return $result + ['contentHash' => $revision['contentHash']];
        });
        if (!is_wp_error($result) && $native) {
            clean_post_cache($page);
        }
        return $result;
    }
}
