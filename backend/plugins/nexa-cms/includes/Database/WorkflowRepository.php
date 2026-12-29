<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Coordinates versioned workflow transitions and their audit events.
 */
final class Nexa_CMS_Workflow_Repository
{
    private static function table(string $suffix): string
    {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }

    private const TRANSITIONS = [
        'cancel' => ['from' => ['submitted_for_review'], 'to' => 'draft'],
        'release' => ['from' => ['under_review'], 'to' => 'submitted_for_review'],
        'return' => ['from' => ['approved'], 'to' => 'changes_requested'],
        'submit' => [
            'from' => ['draft', 'changes_requested'],
            'to' => 'submitted_for_review',
        ],
        'claim_review' => [
            'from' => ['submitted_for_review'],
            'to' => 'under_review',
        ],
        'request_changes' => [
            'from' => ['under_review'],
            'to' => 'changes_requested',
        ],
        'approve' => [
            'from' => ['under_review'],
            'to' => 'approved',
        ],
        'publish' => [
            'from' => ['approved'],
            'to' => 'published',
        ],
        'withdraw' => [
            'from' => ['published', 'draft', 'changes_requested', 'submitted_for_review', 'under_review', 'approved'],
            'to' => 'withdrawn',
        ],
        'restore' => [
            'from' => ['withdrawn'],
            'to' => 'published',
        ],
    ];

    /**
     * Read current workflow state.
     *
     * @return array|null|WP_Error
     */
    public static function get(int $page_id)
    {
        global $wpdb;

        if ($page_id < 1) {
            return new WP_Error(
                'nexa_workflow_invalid_page',
                'The page ID is invalid.',
                ['status' => 400]
            );
        }

        $table = self::table('page_workflow');

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$table}
                 WHERE page_id = %d
                 LIMIT 1",
                $page_id
            ),
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'nexa_workflow_read_failed',
                'The workflow state could not be retrieved.',
                ['status' => 500]
            );
        }

        return $row ?: null;
    }

    /**
     * Apply one authorized, version-checked workflow transition.
     *
     * Authorization must be performed by the calling service.
     *
     * @return array|WP_Error
     */
    public static function transition(
        int $page_id,
        string $action,
        int $actor_user_id,
        int $expected_version,
        ?int $revision_id = null,
        ?string $reason = null,
        ?string $correlation_id = null
    ) {
        global $wpdb;

        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return new WP_Error(
                'nexa_workflow_invalid_page',
                'The requested page does not exist.',
                ['status' => 404]
            );
        }

        if ($actor_user_id < 1 || !get_userdata($actor_user_id)) {
            return new WP_Error(
                'nexa_workflow_invalid_actor',
                'A valid workflow actor is required.',
                ['status' => 400]
            );
        }

        if (!isset(self::TRANSITIONS[$action])) {
            return new WP_Error(
                'nexa_workflow_invalid_action',
                'The requested workflow action is not supported.',
                ['status' => 400]
            );
        }

        if ($expected_version < 0) {
            return new WP_Error(
                'nexa_workflow_invalid_version',
                'The expected workflow version is invalid.',
                ['status' => 400]
            );
        }

        if (!$revision_id || $revision_id < 1) {
            return new WP_Error(
                'nexa_workflow_revision_required',
                'This workflow action requires a revision.',
                ['status' => 400]
            );
        }

        if (in_array($action, ['request_changes', 'return', 'withdraw'], true) && trim((string) $reason) === '') {
            return new WP_Error(
                'nexa_workflow_reason_required',
                'A reason is required.',
                ['status' => 400]
            );
        }

        if (
            $correlation_id !== null &&
            !wp_is_uuid($correlation_id, 4)
        ) {
            return new WP_Error(
                'nexa_workflow_invalid_correlation',
                'The correlation ID is invalid.',
                ['status' => 400]
            );
        }

        $transition = self::TRANSITIONS[$action];
        $workflow_table = self::table('page_workflow');
        $revision_table = self::table('page_revisions');
        $event_table = self::table('workflow_events');
        $now = current_time('mysql', true);

        return Nexa_CMS_Transaction_Manager::participate(
            static function () use (
                $wpdb,
                $page_id,
                $action,
                $actor_user_id,
                $expected_version,
                $revision_id,
                $reason,
                $correlation_id,
                $transition,
                $workflow_table,
                $revision_table,
                $event_table,
                $now
            ) {
                // Initialize the stable per-page mutex if necessary.
                $initialized = $wpdb->query(
                    $wpdb->prepare(
                        "INSERT IGNORE INTO {$workflow_table}
                            (page_id, state, workflow_version, created_at, updated_at)
                         VALUES (%d, 'draft', 1, %s, %s)",
                        $page_id,
                        $now,
                        $now
                    )
                );

                if ($initialized === false) {
                    return new WP_Error(
                        'nexa_workflow_initialize_failed',
                        'The workflow record could not be initialized.',
                        ['status' => 500]
                    );
                }

                $workflow = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT *
                         FROM {$workflow_table}
                         WHERE page_id = %d
                         FOR UPDATE",
                        $page_id
                    ),
                    ARRAY_A
                );

                if (!$workflow) {
                    return new WP_Error(
                        'nexa_workflow_lock_failed',
                        'The workflow record could not be locked.',
                        ['status' => 500]
                    );
                }

                $version = (int) $workflow['workflow_version'];
                $from_state = $workflow['state'];

                if ($version !== $expected_version) {
                    return new WP_Error(
                        'nexa_workflow_version_conflict',
                        'The workflow changed. Reload before retrying.',
                        [
                            'status' => 409,
                            'expectedVersion' => $expected_version,
                            'currentVersion' => $version,
                        ]
                    );
                }

                if (!in_array($from_state, $transition['from'], true)) {
                    return new WP_Error(
                        'nexa_workflow_invalid_transition',
                        'The requested action is not valid in the current state.',
                        [
                            'status' => 409,
                            'currentState' => $from_state,
                            'requestedAction' => $action,
                        ]
                    );
                }

                if (
                    $action === 'claim_review' &&
                    !empty($workflow['review_claimed_by']) &&
                    (int) $workflow['review_claimed_by'] !== $actor_user_id
                ) {
                    return new WP_Error(
                        'nexa_workflow_already_claimed',
                        'This review is already assigned to another reviewer.',
                        ['status' => 409]
                    );
                }

                if (
                    in_array($action, ['approve', 'request_changes'], true) &&
                    (int) $workflow['review_claimed_by'] !== $actor_user_id
                ) {
                    return new WP_Error(
                        'nexa_workflow_claim_required',
                        'You must own the review claim before completing this review.',
                        ['status' => 403]
                    );
                }

                if ($action === 'release' && (int) $workflow['review_claimed_by'] !== $actor_user_id
                    && !current_user_can('manage_options')) {
                    return new WP_Error('nexa_claim', 'Only the claimant or an administrator can release.', ['status' => 403]);
                }
                $effective_revision_id = match ($action) {
                    'submit', 'restore' => $revision_id,
                    'withdraw' => (int) $workflow['published_revision_id'],
                    'publish', 'return' => (int) $workflow['approved_revision_id'],
                    default => (int) $workflow['submitted_revision_id'],
                };
                if ($revision_id !== $effective_revision_id ||
                    (in_array($action, ['publish', 'return'], true) &&
                        $revision_id !== (int) $workflow['submitted_revision_id'])) {
                    return new WP_Error('nexa_pointer', 'Revision no longer matches workflow.', ['status' => 409]);
                }

                $revision = null;

                if ($effective_revision_id) {
                    $revision = $wpdb->get_row(
                        $wpdb->prepare(
                            "SELECT id, page_id, payload, content_hash, submitted_by
                             FROM {$revision_table}
                             WHERE id = %d
                             LIMIT 1",
                            $effective_revision_id
                        ),
                        ARRAY_A
                    );

                    if (
                        !$revision ||
                        (int) $revision['page_id'] !== $page_id
                    ) {
                        return new WP_Error(
                            'nexa_workflow_revision_mismatch',
                            'The selected revision does not belong to this page.',
                            ['status' => 409]
                        );
                    }

                    if (!Nexa_CMS_Payload_Canonicalizer::verify(
                        $revision['payload'],
                        $revision['content_hash']
                    )) {
                        return new WP_Error(
                            'nexa_workflow_revision_integrity_failed',
                            'The selected revision failed its integrity check.',
                            ['status' => 500]
                        );
                    }

                    if (
                        $action === 'approve' &&
                        (int) $revision['submitted_by'] === $actor_user_id
                    ) {
                        return new WP_Error(
                            'nexa_workflow_self_approval_forbidden',
                            'A submitter cannot approve their own revision.',
                            ['status' => 403]
                        );
                    }
                }

                $changes = [
                    'state' => $transition['to'],
                    'workflow_version' => $version + 1,
                    'updated_at' => $now,
                ];

                if ($action === 'submit') {
                    $changes['submitted_revision_id'] = $effective_revision_id;
                    $changes['approved_revision_id'] = null;
                    $changes['review_claimed_by'] = null;
                    $changes['review_claimed_at'] = null;
                }

                if ($action === 'claim_review') {
                    $changes['review_claimed_by'] = $actor_user_id;
                    $changes['review_claimed_at'] = $now;
                }

                if (in_array($action, ['cancel', 'return', 'withdraw'], true)) {
                    $changes['submitted_revision_id'] = null;
                    $changes['approved_revision_id'] = null;
                }
                if (in_array($action, ['request_changes', 'release', 'withdraw'], true)) {
                    $changes['review_claimed_by'] = null;
                    $changes['review_claimed_at'] = null;
                }

                if ($action === 'approve') {
                    $changes['approved_revision_id'] = $effective_revision_id;
                    $changes['review_claimed_by'] = null;
                    $changes['review_claimed_at'] = null;
                }

                if ($action === 'publish' || $action === 'restore') {
                    $changes['published_revision_id'] = $effective_revision_id;
                    $changes['withdrawn_by'] = null;
                    $changes['withdrawn_at'] = null;
                }

                if ($action === 'withdraw') {
                    $changes['withdrawn_by'] = $actor_user_id;
                    $changes['withdrawn_at'] = $now;
                }

                $updated = $wpdb->update(
                    $workflow_table,
                    $changes,
                    [
                        'page_id' => $page_id,
                        'workflow_version' => $version,
                    ]
                );

                if ($updated !== 1) {
                    return new WP_Error(
                        'nexa_workflow_update_failed',
                        'The workflow state could not be updated.',
                        ['status' => 500]
                    );
                }

                $event_uuid = wp_generate_uuid4();

                $event_inserted = $wpdb->insert(
                    $event_table,
                    [
                        'event_uuid' => $event_uuid,
                        'page_id' => $page_id,
                        'revision_id' => $effective_revision_id,
                        'actor_user_id' => $actor_user_id,
                        'action' => $action,
                        'from_state' => $from_state,
                        'to_state' => $transition['to'],
                        'content_hash' => $revision['content_hash'] ?? null,
                        'reason' => $reason,
                        'correlation_id' => $correlation_id,
                        'created_at' => $now,
                    ]
                );

                if ($event_inserted !== 1) {
                    return new WP_Error(
                        'nexa_workflow_event_failed',
                        'The workflow audit event could not be recorded.',
                        ['status' => 500]
                    );
                }

                return [
                    'pageId' => $page_id,
                    'state' => $transition['to'],
                    'workflowVersion' => $version + 1,
                    'revisionId' => $effective_revision_id,
                    'eventUuid' => $event_uuid,
                    'action' => $action,
                ];
            }
        );
    }
}


