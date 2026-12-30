<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Nexa_CMS_Schema
{
    private const SCHEMA_VERSION = '3';
    private const TRIGGER_BODY = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Nexa CMS immutable record'";

    public static function migration_account(): bool
    {
        global $wpdb;
        if (PHP_SAPI !== 'cli' || $wpdb->prefix !== 'nexa_' ||
            $wpdb->get_var("SELECT CURRENT_USER() = 'nexa_migrator@%' AND DATABASE() = 'nexa_db'") !== '1') {
            return false;
        }
        $rows = $wpdb->get_results(
            'SELECT GRANTEE, TABLE_SCHEMA, PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES',
            ARRAY_A
        );
        $grants = [];
        foreach ($rows as $row) {
            // MariaDB may escape literal underscores in the schema grant pattern.
            if ($row['GRANTEE'] === "'nexa_migrator'@'%'" &&
                in_array($row['TABLE_SCHEMA'], ['nexa_db', 'nexa\_db'], true)) {
                $grants[] = $row['PRIVILEGE_TYPE'];
            }
        }
        return !$wpdb->last_error && !array_diff(
            ['SELECT', 'INSERT', 'UPDATE', 'CREATE', 'ALTER', 'INDEX', 'TRIGGER'], $grants
        );
    }

    public static function activate(): void
    {
        if (!self::migration_account()) {
            throw new RuntimeException('Migration account verification failed.');
        }
        $installed = (string) get_option('nexa_cms_schema_version', '0');
        if (!ctype_digit($installed) || (int) $installed > (int) self::SCHEMA_VERSION) {
            throw new RuntimeException('Unknown schema version. Refusing migration.');
        }
        // Avoid dbDelta issuing ALTERs on a healthy, already-installed schema.
        if ($installed === self::SCHEMA_VERSION && self::verify_schema()) {
            return;
        }
        if (self::missing_triggers() === null) {
            throw new RuntimeException('Unexpected or unreadable immutable triggers.');
        }
        self::create_contact_submissions_table();
        self::create_user_page_permissions_table();
        self::create_page_drafts_table();
        self::create_page_revisions_table();
        self::create_page_workflow_table();
        self::create_workflow_events_table();
        self::create_missing_triggers();

        if (!self::verify_schema()) {
            throw new RuntimeException(
                'Nexa CMS schema verification failed. Installed version was not updated.'
            );
        }

        if ($installed !== self::SCHEMA_VERSION &&
            !update_option('nexa_cms_schema_version', self::SCHEMA_VERSION)) {
            throw new RuntimeException('Could not record the verified schema version.');
        }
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

    // An empty list means verified. Null means an existing trigger is invalid
    // or metadata is unavailable. Never attempt to replace unknown definitions.
    private static function missing_triggers(): ?array
    {
        global $wpdb;
        $missing = [];
        foreach (self::immutability_trigger_definitions() as $suffix => $definition) {
            $name = $wpdb->prefix . $suffix;
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT EVENT_MANIPULATION, ACTION_TIMING, EVENT_OBJECT_TABLE, ACTION_STATEMENT
                 FROM information_schema.TRIGGERS
                 WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = %s',
                $name
            ), ARRAY_A);
            if ($wpdb->last_error) {
                return null;
            }
            if (!$row) {
                $missing[$name] = $definition;
                continue;
            }
            $body = preg_replace('/\s+/', ' ', trim((string) $row['ACTION_STATEMENT']));
            if ($row['EVENT_MANIPULATION'] !== $definition['event']
                || $row['ACTION_TIMING'] !== 'BEFORE'
                || $row['EVENT_OBJECT_TABLE'] !== $definition['table']
                || $body !== self::TRIGGER_BODY) {
                return null;
            }
        }
        return $missing;
    }

    private static function create_missing_triggers(): void
    {
        global $wpdb;
        $missing = self::missing_triggers();
        if ($missing === null) {
            throw new RuntimeException('Cannot verify existing immutable triggers.');
        }
        foreach ($missing as $name => $definition) {
            $sql = "CREATE TRIGGER `{$name}`
                    BEFORE {$definition['event']} ON `{$definition['table']}`
                    FOR EACH ROW " . self::TRIGGER_BODY;
            if ($wpdb->query($sql) === false) {
                throw new RuntimeException('Could not install an immutable trigger.');
            }
        }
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
        // Check the full ordered key. A matching index name alone does not
        // guarantee one workflow per page or unique revision sequence numbers.
        $unique = [
            'contact_submissions' => ['submission_id' => ['submission_id']],
            'user_page_permissions' => ['user_page' => ['user_id', 'page_id']],
            'page_drafts' => ['page_id' => ['page_id']],
            'page_revisions' => [
                'revision_uuid' => ['revision_uuid'],
                'page_revision' => ['page_id', 'revision_number'],
            ],
            'page_workflow' => ['page_id' => ['page_id']],
            'workflow_events' => ['event_uuid' => ['event_uuid']],
        ];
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

            $rows = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A);
            if (!$rows || $wpdb->last_error) {
                return false;
            }
            $indexes = [];
            foreach ($rows as $row) {
                $indexes[$row['Key_name']][(int) $row['Seq_in_index']] =
                    (int) $row['Non_unique'] === 0 && $row['Sub_part'] === null
                        ? $row['Column_name'] : null;
            }
            if (array_diff($definition['indexes'], array_keys($indexes))) {
                return false;
            }
            foreach (['PRIMARY' => ['id']] + $unique[$suffix] as $name => $expected) {
                ksort($indexes[$name]);
                if (array_values($indexes[$name]) !== $expected) {
                    return false;
                }
            }
        }

        return self::missing_triggers() === [];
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
