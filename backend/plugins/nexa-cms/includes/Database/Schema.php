<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Nexa_CMS_Schema
{
    private const SCHEMA_VERSION = '3';

    public static function activate(): void
    {
        self::create_contact_submissions_table();
        self::create_user_page_permissions_table();
        self::create_page_drafts_table();
        self::create_page_revisions_table();
        self::create_page_workflow_table();
        self::create_workflow_events_table();
        self::ensure_immutability_triggers();

        if (!self::verify_schema()) {
            throw new RuntimeException(
                'Nexa CMS schema verification failed. Installed version was not updated.'
            );
        }

        update_option('nexa_cms_schema_version', self::SCHEMA_VERSION);
    }

    public static function verify_installed_schema(): bool
    {
        return (string) get_option('nexa_cms_schema_version', '0') === self::SCHEMA_VERSION
            && self::verify_schema();
    }
    public static function maybe_upgrade(): void
    {
        $installed = (string) get_option('nexa_cms_schema_version', '0');

        if (version_compare($installed, self::SCHEMA_VERSION, '<')) {
            self::activate();
        }
    }

    private static function immutability_trigger_definitions(): array
    {
        global $wpdb;

        return [
            'page_revisions_block_update' => [
                'table' => self::table('page_revisions'),
                'event' => 'UPDATE',
            ],
            'page_revisions_block_delete' => [
                'table' => self::table('page_revisions'),
                'event' => 'DELETE',
            ],
            'workflow_events_block_update' => [
                'table' => self::table('workflow_events'),
                'event' => 'UPDATE',
            ],
            'workflow_events_block_delete' => [
                'table' => self::table('workflow_events'),
                'event' => 'DELETE',
            ],
        ];
    }

    private static function ensure_immutability_triggers(): void
    {
        global $wpdb;

        foreach (self::immutability_trigger_definitions() as $suffix => $definition) {
            $trigger_name = $wpdb->prefix . $suffix;

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT TRIGGER_NAME, EVENT_MANIPULATION,
                            ACTION_TIMING, EVENT_OBJECT_TABLE,
                            ACTION_STATEMENT
                     FROM information_schema.TRIGGERS
                     WHERE TRIGGER_SCHEMA = DATABASE()
                       AND TRIGGER_NAME = %s
                     LIMIT 1',
                    $trigger_name
                ),
                ARRAY_A
            );

            if ($existing) {
                if (
                    $existing['EVENT_MANIPULATION'] !== $definition['event'] ||
                    $existing['ACTION_TIMING'] !== 'BEFORE' ||
                    $existing['EVENT_OBJECT_TABLE'] !== $definition['table'] ||
                    stripos($existing['ACTION_STATEMENT'], 'SIGNAL SQLSTATE') === false
                ) {
                    throw new RuntimeException(
                        'An existing Nexa immutability trigger has an unexpected definition: '
                        . $trigger_name
                    );
                }

                continue;
            }

            $table = $definition['table'];

            $sql = "CREATE TRIGGER `{$trigger_name}`
                    BEFORE {$definition['event']} ON `{$table}`
                    FOR EACH ROW
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Nexa CMS immutable record'";

            if ($wpdb->query($sql) === false) {
                throw new RuntimeException(
                    'Could not create immutability trigger: ' . $trigger_name
                );
            }
        }

        if (!self::verify_immutability_triggers()) {
            throw new RuntimeException(
                'Nexa CMS immutability trigger verification failed.'
            );
        }
    }

    private static function verify_immutability_triggers(): bool
    {
        global $wpdb;

        foreach (self::immutability_trigger_definitions() as $suffix => $definition) {
            $trigger_name = $wpdb->prefix . $suffix;

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT EVENT_MANIPULATION, ACTION_TIMING,
                            EVENT_OBJECT_TABLE, ACTION_STATEMENT
                     FROM information_schema.TRIGGERS
                     WHERE TRIGGER_SCHEMA = DATABASE()
                       AND TRIGGER_NAME = %s
                     LIMIT 1',
                    $trigger_name
                ),
                ARRAY_A
            );

            if (
                !$existing ||
                $existing['EVENT_MANIPULATION'] !== $definition['event'] ||
                $existing['ACTION_TIMING'] !== 'BEFORE' ||
                $existing['EVENT_OBJECT_TABLE'] !== $definition['table'] ||
                stripos($existing['ACTION_STATEMENT'], 'SIGNAL SQLSTATE') === false
            ) {
                return false;
            }
        }

        return true;
    }
    private static function verify_schema(): bool
    {
        global $wpdb;

        if (strtoupper((string) $wpdb->get_var($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $wpdb->posts
        ))) !== 'INNODB') {
            return false;
        }
        $required = [
            'contact_submissions' => [
                'columns' => [
                    'id', 'submission_id', 'name', 'email', 'subject',
                    'message', 'status', 'created_at',
                ],
                'indexes' => [
                    'PRIMARY', 'submission_id', 'status_created',
                ],
            ],
            'user_page_permissions' => [
                'columns' => [
                    'id', 'user_id', 'page_id', 'granted_by', 'created_at',
                ],
                'indexes' => [
                    'PRIMARY', 'user_page', 'page_id', 'granted_by',
                ],
            ],
            'page_drafts' => [
                'columns' => [
                    'id', 'page_id', 'payload', 'schema_version',
                    'draft_version', 'updated_by', 'created_at', 'updated_at',
                ],
                'indexes' => [
                    'PRIMARY', 'page_id', 'updated_by', 'updated_at',
                ],
            ],
            'page_revisions' => [
                'columns' => [
                    'id', 'revision_uuid', 'page_id', 'revision_number',
                    'payload', 'content_hash', 'schema_version',
                    'submitted_by', 'created_at',
                ],
                'indexes' => [
                    'PRIMARY', 'revision_uuid', 'page_revision',
                    'page_created', 'content_hash', 'submitted_by',
                ],
            ],
            'page_workflow' => [
                'columns' => [
                    'id', 'page_id', 'state', 'submitted_revision_id',
                    'approved_revision_id', 'published_revision_id',
                    'workflow_version', 'review_claimed_by', 'review_claimed_at',
                    'withdrawn_by', 'withdrawn_at', 'created_at', 'updated_at',
                ],
                'indexes' => [
                    'PRIMARY', 'page_id', 'state_updated',
                    'submitted_revision_id', 'approved_revision_id',
                    'published_revision_id', 'review_claimed_by',
                ],
            ],
            'workflow_events' => [
                'columns' => [
                    'id', 'event_uuid', 'page_id', 'revision_id',
                    'actor_user_id', 'action', 'from_state', 'to_state',
                    'content_hash', 'reason', 'correlation_id', 'created_at',
                ],
                'indexes' => [
                    'PRIMARY', 'event_uuid', 'page_created', 'revision_id',
                    'actor_user_id', 'action_created', 'correlation_id',
                ],
            ],
        ];

        foreach ($required as $suffix => $definition) {
            $table = self::table($suffix);

            $exists = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*)
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE()
                     AND TABLE_NAME = %s AND ENGINE = %s',
                    $table, 'InnoDB'
                )
            );

            if ((int) $exists !== 1) {
                return false;
            }

            $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

            if (
                !is_array($columns) ||
                array_diff($definition['columns'], $columns)
            ) {
                return false;
            }

            $indexes = $wpdb->get_col("SHOW INDEX FROM {$table}", 2);

            if (
                !is_array($indexes) ||
                array_diff($definition['indexes'], $indexes)
            ) {
                return false;
            }
        }

        return self::verify_immutability_triggers();
    }
    private static function table(string $suffix): string
    {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }

    private static function charset(): string
    {
        global $wpdb;
        return $wpdb->get_charset_collate();
    }

    private static function migrate(string $sql): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    private static function create_contact_submissions_table(): void
    {
        $table = self::table('contact_submissions');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            submission_id char(36) NOT NULL,
            name varchar(100) NOT NULL,
            email varchar(254) NOT NULL,
            subject varchar(50) NOT NULL,
            message text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'new',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY submission_id (submission_id),
            KEY status_created (status,created_at)
        ) " . self::charset() . ";");
    }

    private static function create_user_page_permissions_table(): void
    {
        $table = self::table('user_page_permissions');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            page_id bigint(20) unsigned NOT NULL,
            granted_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_page (user_id,page_id),
            KEY page_id (page_id),
            KEY granted_by (granted_by)
        ) " . self::charset() . ";");
    }

    private static function create_page_drafts_table(): void
    {
        $table = self::table('page_drafts');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_id bigint(20) unsigned NOT NULL,
            payload longtext NOT NULL,
            schema_version smallint(5) unsigned NOT NULL DEFAULT 1,
            draft_version bigint(20) unsigned NOT NULL DEFAULT 1,
            updated_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY page_id (page_id),
            KEY updated_by (updated_by),
            KEY updated_at (updated_at)
        ) " . self::charset() . ";");
    }

    private static function create_page_revisions_table(): void
    {
        $table = self::table('page_revisions');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            revision_uuid char(36) NOT NULL,
            page_id bigint(20) unsigned NOT NULL,
            revision_number bigint(20) unsigned NOT NULL,
            payload longtext NOT NULL,
            content_hash char(64) NOT NULL,
            schema_version smallint(5) unsigned NOT NULL DEFAULT 1,
            submitted_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY revision_uuid (revision_uuid),
            UNIQUE KEY page_revision (page_id,revision_number),
            KEY page_created (page_id,created_at),
            KEY content_hash (content_hash),
            KEY submitted_by (submitted_by)
        ) " . self::charset() . ";");
    }

    private static function create_page_workflow_table(): void
    {
        $table = self::table('page_workflow');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_id bigint(20) unsigned NOT NULL,
            state varchar(32) NOT NULL DEFAULT 'draft',
            submitted_revision_id bigint(20) unsigned NULL,
            approved_revision_id bigint(20) unsigned NULL,
            published_revision_id bigint(20) unsigned NULL,
            workflow_version bigint(20) unsigned NOT NULL DEFAULT 1,
            review_claimed_by bigint(20) unsigned NULL,
            review_claimed_at datetime NULL,
            withdrawn_by bigint(20) unsigned NULL,
            withdrawn_at datetime NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY page_id (page_id),
            KEY state_updated (state,updated_at),
            KEY submitted_revision_id (submitted_revision_id),
            KEY approved_revision_id (approved_revision_id),
            KEY published_revision_id (published_revision_id),
            KEY review_claimed_by (review_claimed_by)
        ) " . self::charset() . ";");
    }

    private static function create_workflow_events_table(): void
    {
        $table = self::table('workflow_events');

        self::migrate("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_uuid char(36) NOT NULL,
            page_id bigint(20) unsigned NOT NULL,
            revision_id bigint(20) unsigned NULL,
            actor_user_id bigint(20) unsigned NOT NULL,
            action varchar(64) NOT NULL,
            from_state varchar(32) NULL,
            to_state varchar(32) NULL,
            content_hash char(64) NULL,
            reason text NULL,
            correlation_id char(36) NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY event_uuid (event_uuid),
            KEY page_created (page_id,created_at),
            KEY revision_id (revision_id),
            KEY actor_user_id (actor_user_id),
            KEY action_created (action,created_at),
            KEY correlation_id (correlation_id)
        ) " . self::charset() . ";");
    }
}
