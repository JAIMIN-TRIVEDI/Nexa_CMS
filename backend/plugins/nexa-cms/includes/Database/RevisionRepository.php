<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Append-only application repository for submitted page revisions.
 */
final class Nexa_CMS_Revision_Repository
{
    private static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'page_revisions';
    }

    /**
     * Create a new immutable revision.
     *
     * @return array|WP_Error
     */
    public static function create(
        int $page_id,
        array $payload,
        int $submitted_by,
        int $schema_version = 1
    ) {
        global $wpdb;

        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return new WP_Error(
                'nexa_revision_invalid_page',
                'The requested page does not exist.',
                ['status' => 404]
            );
        }

        if ($submitted_by < 1 || !get_userdata($submitted_by)) {
            return new WP_Error(
                'nexa_revision_invalid_actor',
                'A valid submitting user is required.',
                ['status' => 400]
            );
        }

        if ($schema_version < 1 || $schema_version > 65535) {
            return new WP_Error(
                'nexa_revision_invalid_schema',
                'The content schema version is invalid.',
                ['status' => 400]
            );
        }

        $canonical = Nexa_CMS_Payload_Canonicalizer::canonicalize($payload);

        if (is_wp_error($canonical)) {
            return $canonical;
        }

        $hash = hash('sha256', $canonical);
        $table = self::table();
        $workflow_table = $wpdb->prefix . 'page_workflow';
        $now = current_time('mysql', true);

        return Nexa_CMS_Transaction_Manager::participate(
            static function () use (
                $wpdb,
                $page_id,
                $submitted_by,
                $schema_version,
                $canonical,
                $hash,
                $table,
                $workflow_table,
                $now
            ) {
                // Acquire the same per-page mutex used by draft saves and workflow changes.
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
                        'nexa_revision_lock_initialization_failed',
                        'The revision lock could not be initialized.',
                        ['status' => 500]
                    );
                }

                $locked = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM {$workflow_table}
                         WHERE page_id = %d
                         FOR UPDATE",
                        $page_id
                    )
                );

                if (!$locked || $wpdb->last_error !== '') {
                    return new WP_Error(
                        'nexa_revision_lock_failed',
                        'The page revision sequence could not be locked.',
                        ['status' => 500]
                    );
                }

                $last_number = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT MAX(revision_number)
                         FROM {$table}
                         WHERE page_id = %d",
                        $page_id
                    )
                );

                if ($wpdb->last_error !== '') {
                    return new WP_Error('nexa_sequence', 'Revision sequence unavailable.', ['status' => 500]);
                }
                $revision_number = ((int) $last_number) + 1;

                $revision_uuid = wp_generate_uuid4();

                $inserted = $wpdb->insert(
                    $table,
                    [
                        'revision_uuid' => $revision_uuid,
                        'page_id' => $page_id,
                        'revision_number' => $revision_number,
                        'payload' => $canonical,
                        'content_hash' => $hash,
                        'schema_version' => $schema_version,
                        'submitted_by' => $submitted_by,
                    ],
                    ['%s', '%d', '%d', '%s', '%s', '%d', '%d']
                );

                if ($inserted !== 1) {
                    return new WP_Error(
                        'nexa_revision_insert_failed',
                        'The immutable revision could not be created.',
                        ['status' => 500]
                    );
                }

                $revision_id = (int) $wpdb->insert_id;

                return [
                    'id' => $revision_id,
                    'revisionUuid' => $revision_uuid,
                    'pageId' => $page_id,
                    'revisionNumber' => $revision_number,
                    'contentHash' => $hash,
                    'schemaVersion' => $schema_version,
                    'submittedBy' => $submitted_by,
                    'createdAt' => $now,
                ];
            }
        );
    }

    /**
     * Retrieve one revision by its database ID.
     *
     * @return array|WP_Error
     */
    public static function get(int $revision_id)
    {
        global $wpdb;

        if ($revision_id < 1) {
            return new WP_Error(
                'nexa_revision_invalid_id',
                'The revision ID is invalid.',
                ['status' => 400]
            );
        }

        $table = self::table();

        $revision = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, revision_uuid, page_id, revision_number,
                        payload, content_hash, schema_version,
                        submitted_by, created_at
                 FROM {$table}
                 WHERE id = %d
                 LIMIT 1",
                $revision_id
            ),
            ARRAY_A
        );

        if (!$revision) {
            return new WP_Error(
                'nexa_revision_not_found',
                'The requested revision was not found.',
                ['status' => 404]
            );
        }

        $decoded = json_decode($revision['payload'], true);

        if (!is_array($decoded) || Nexa_CMS_Payload_Canonicalizer::canonicalize($decoded) !== $revision['payload']) {
            return new WP_Error(
                'nexa_revision_payload_invalid',
                'The stored revision payload is invalid.',
                ['status' => 500]
            );
        }

        if (!Nexa_CMS_Payload_Canonicalizer::verify(
            $revision['payload'],
            $revision['content_hash']
        )) {
            return new WP_Error(
                'nexa_revision_integrity_failed',
                'The stored revision failed its integrity check.',
                ['status' => 500]
            );
        }

        return [
            'id' => (int) $revision['id'],
            'revisionUuid' => $revision['revision_uuid'],
            'pageId' => (int) $revision['page_id'],
            'revisionNumber' => (int) $revision['revision_number'],
            'payload' => $decoded,
            'contentHash' => $revision['content_hash'],
            'schemaVersion' => (int) $revision['schema_version'],
            'submittedBy' => (int) $revision['submitted_by'],
            'createdAt' => $revision['created_at'],
        ];
    }

    /**
     * Retrieve revision history for a page.
     *
     * @return array|WP_Error
     */
    public static function list_for_page(
        int $page_id,
        int $limit = 50,
        int $offset = 0
    ) {
        global $wpdb;

        if ($page_id < 1 || $limit < 1 || $limit > 100 || $offset < 0) {
            return new WP_Error(
                'nexa_revision_invalid_pagination',
                'The revision history pagination is invalid.',
                ['status' => 400]
            );
        }

        $table = self::table();

        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id
                 FROM {$table}
                 WHERE page_id = %d
                 ORDER BY revision_number DESC
                 LIMIT %d OFFSET %d",
                $page_id,
                $limit,
                $offset
            )
        );

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'nexa_revision_history_failed',
                'Revision history could not be retrieved.',
                ['status' => 500]
            );
        }

        $revisions = [];

        foreach ($ids as $id) {
            $revision = self::get((int) $id);

            if (is_wp_error($revision)) {
                return $revision;
            }

            $revisions[] = $revision;
        }

        return $revisions;
    }
}


