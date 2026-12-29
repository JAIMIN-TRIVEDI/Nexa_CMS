<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers and maintains the Nexa Page Editor role.
 */
final class Nexa_CMS_Role_Manager
{
    private const ROLE = 'nexa_page_editor';

    /**
     * Capabilities required to edit assigned pages.
     *
     * Deliberately excludes publishing, deleting and administration.
     */
    private const CAPABILITIES = [
        'read' => true,
        'edit_pages' => true,
        'edit_others_pages' => true,
        'edit_published_pages' => true,
    ];

    /**
     * Capabilities that this managed role must never retain.
     */
    private const FORBIDDEN_CAPABILITIES = [
        'publish_pages',
        'delete_pages',
        'delete_others_pages',
        'delete_published_pages',
        'delete_private_pages',
        'edit_private_pages',
        'read_private_pages',
        'manage_options',
        'manage_categories',
        'edit_users',
        'create_users',
        'delete_users',
        'promote_users',
        'install_plugins',
        'activate_plugins',
        'edit_plugins',
        'update_plugins',
        'switch_themes',
        'edit_themes',
    ];

    /**
     * Create or reconcile the managed role.
     */
    public static function ensure_role(): void
    {
        $role = get_role(self::ROLE);

        if (!$role) {
            add_role(
                self::ROLE,
                'Nexa Page Editor',
                self::CAPABILITIES
            );

            $role = get_role(self::ROLE);
        }

        if (!$role) {
            return;
        }

        foreach (self::CAPABILITIES as $capability => $grant) {
            if ($grant) {
                $role->add_cap($capability);
            }
        }

        foreach (self::FORBIDDEN_CAPABILITIES as $capability) {
            $role->remove_cap($capability);
        }
    }

    /** Run explicitly during provisioning. Normal bootstrap never grants workflow capabilities. */
    public static function provision(bool $editors = false): void
    {
        if (PHP_SAPI !== 'cli' && !current_user_can('manage_options')) {
            throw new RuntimeException('Only administrators may provision workflow roles.');
        }

        $roles = [
            'nexa_reviewer' => ['Nexa Reviewer', [
                'nexa_view_review_queue', 'nexa_claim_review',
                'nexa_request_changes', 'nexa_approve_revision',
            ]],
            'nexa_publisher' => ['Nexa Publisher', [
                'nexa_view_approved_queue', 'nexa_publish_revision',
                'nexa_withdraw_publication', 'nexa_restore_publication',
            ]],
        ];
        if ($editors) {
            self::ensure_role();
            $roles[self::ROLE] = ['Nexa Page Editor', ['nexa_save_draft', 'nexa_submit_revision']];
        }

        foreach ($roles as $slug => [$label, $caps]) {
            $role = get_role($slug) ?? add_role($slug, $label, ['read' => true]);
            if (!$role) {
                throw new RuntimeException('Could not provision ' . $label);
            }
            foreach ([...$caps, 'nexa_view_workflow_history'] as $cap) {
                if (!$role->has_cap($cap)) {
                    $role->add_cap($cap);
                }
            }
        }
    }

    /**
     * Return the role slug.
     */
    public static function get_role_name(): string
    {
        return self::ROLE;
    }
}
 
