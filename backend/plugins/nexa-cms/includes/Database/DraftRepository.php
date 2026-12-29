<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persists mutable working drafts with per-page concurrency protection.
 */
final class Nexa_CMS_Draft_Repository
{
    private static function table(string $suffix): string
    {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }

    /**
     * Save a draft only when its current version matches the caller's version.
     *
     * expected_version must be 0 when creating the first draft.
     *
     * @return array|WP_Error
     */
    public static function save(
        int $page_id,
        array $payload,
        int $updated_by,
        int $expected_version,
        int $schema_version = 1
    ) {
        global $wpdb;

        $page = get_post($page_id);

        if (!$page || $page->post_type !== 'page') {
            return new WP_Error(
                'nexa_draft_invalid_page',
                'The requested page does not exist.',
                ['status' => 404]
            );
        }

        if ($updated_by < 1 || !get_userdata($updated_by)) {
            return new WP_Error(
                'nexa_draft_invalid_actor',
                'A valid editing user is required.',
                ['status' => 400]
            );
        }

        if ($expected_version < 0 || $schema_version < 1 || $schema_version > 65535) {
            return new WP_Error(
                'nexa_draft_invalid_version',
                'The draft version or content schema version is invalid.',
                ['status' => 400]
            );
        }

        $canonical = Nexa_CMS_Payload_Canonicalizer::canonicalize($payload);

        if (is_wp_error($canonical)) {
            return $canonical;
        }

        $draft_table = self::table('page_drafts');
        $workflow_table = self::table('page_workflow');
        $now = current_time('mysql', true);

        return Nexa_CMS_Transaction_Manager::participate(
            static function () use (
                $wpdb,
                $page_id,
                $updated_by,
                $expected_version,
                $schema_version,
                $canonical,
                $draft_table,
                $workflow_table,
                $now
            ) {
                // Ensure a stable per-page mutex exists.
                $mutex = $wpdb->query(
                    $wpdb->prepare(
                        "INSERT IGNORE INTO {$workflow_table}
                            (page_id, state, workflow_version, created_at, updated_at)
                         VALUES (%d, 'draft', 1, %s, %s)",
                        $page_id,
                        $now,
                        $now
                    )
                );

                if ($mutex === false) {
                    return new WP_Error(
                        'nexa_draft_lock_initialization_failed',
                        'The page draft lock could not be initialized.',
                        ['status' => 500]
                    );
                }

                $locked = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id
                         FROM {$workflow_table}
                         WHERE page_id = %d
                         FOR UPDATE",
                        $page_id
                    )
                );

                if (!$locked) {
                    return new WP_Error(
                        'nexa_draft_lock_failed',
                        'The page draft could not be locked.',
                        ['status' => 500]
                    );
                }

                $existing = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT id, draft_version, created_at
                         FROM {$draft_table}
                         WHERE page_id = %d
                         FOR UPDATE",
                        $page_id
                    ),
                    ARRAY_A
                );

                if ($wpdb->last_error !== '') {
                    return new WP_Error(
                        'nexa_draft_read_failed',
                        'The current draft could not be read.',
                        ['status' => 500]
                    );
                }

                $current_version = $existing
                    ? (int) $existing['draft_version']
                    : 0;

                if ($current_version !== $expected_version) {
                    return new WP_Error(
                        'nexa_draft_version_conflict',
                        'The draft has changed since it was last loaded. Reload before saving.',
                        [
                            'status' => 409,
                            'expectedVersion' => $expected_version,
                            'currentVersion' => $current_version,
                        ]
                    );
                }

                $next_version = $current_version + 1;

                if ($existing) {
                    $updated = $wpdb->update(
                        $draft_table,
                        [
                            'payload' => $canonical,
                            'schema_version' => $schema_version,
                            'draft_version' => $next_version,
                            'updated_by' => $updated_by,
                            'updated_at' => $now,
                        ],
                        [
                            'page_id' => $page_id,
                            'draft_version' => $current_version,
                        ],
                        ['%s', '%d', '%d', '%d', '%s'],
                        ['%d', '%d']
                    );

                    if ($updated !== 1) {
                        return new WP_Error(
                            'nexa_draft_update_failed',
                            'The draft could not be updated.',
                            ['status' => 500]
                        );
                    }

                    $created_at = $existing['created_at'];
                } else {
                    $inserted = $wpdb->insert(
                        $draft_table,
                        [
                            'page_id' => $page_id,
                            'payload' => $canonical,
                            'schema_version' => $schema_version,
                            'draft_version' => $next_version,
                            'updated_by' => $updated_by,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        ['%d', '%s', '%d', '%d', '%d', '%s', '%s']
                    );

                    if ($inserted !== 1) {
                        return new WP_Error(
                            'nexa_draft_insert_failed',
                            'The initial draft could not be created.',
                            ['status' => 500]
                        );
                    }

                    $created_at = $now;
                }

                return [
                    'pageId' => $page_id,
                    'payload' => $canonical,
                    'schemaVersion' => $schema_version,
                    'draftVersion' => $next_version,
                    'updatedBy' => $updated_by,
                    'createdAt' => $created_at,
                    'updatedAt' => $now,
                ];
            }
        );
    }

    /**
     * Retrieve the current working draft.
     *
     * @return array|null|WP_Error
     */
    public static function get(int $page_id)
    {
        global $wpdb;

        if ($page_id < 1) {
            return new WP_Error(
                'nexa_draft_invalid_page',
                'The page ID is invalid.',
                ['status' => 400]
            );
        }

        $table = self::table('page_drafts');

        $draft = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT page_id, payload, schema_version, draft_version,
                        updated_by, created_at, updated_at
                 FROM {$table}
                 WHERE page_id = %d
                 LIMIT 1",
                $page_id
            ),
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'nexa_draft_read_failed',
                'The working draft could not be retrieved.',
                ['status' => 500]
            );
        }

        if (!$draft) {
            return null;
        }

        $payload = json_decode($draft['payload'], true);

        if (!is_array($payload)) {
            return new WP_Error(
                'nexa_draft_payload_invalid',
                'The stored working draft is invalid.',
                ['status' => 500]
            );
        }

        return [
            'pageId' => (int) $draft['page_id'],
            'payload' => $payload,
            'schemaVersion' => (int) $draft['schema_version'],
            'draftVersion' => (int) $draft['draft_version'],
            'updatedBy' => (int) $draft['updated_by'],
            'createdAt' => $draft['created_at'],
            'updatedAt' => $draft['updated_at'],
        ];
    }
}
