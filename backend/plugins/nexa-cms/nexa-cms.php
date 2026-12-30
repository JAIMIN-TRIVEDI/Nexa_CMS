<?php
/**
 * Plugin Name: Nexa CMS
 * Description: Custom content management functionality for Nexa Studio.
 * Version: 1.2.0
 * Author: Nexa Studio
 * Requires PHP: 8.3
 */

if (!defined('ABSPATH')) {
    exit;
}

define('NEXA_CMS_VERSION', '1.2.0');
define('NEXA_CMS_PATH', plugin_dir_path(__FILE__));
define('NEXA_CMS_URL', plugin_dir_url(__FILE__));

require_once NEXA_CMS_PATH . 'includes/Database/Audit.php';
require_once NEXA_CMS_PATH . 'includes/Content/WorkflowService.php';
require_once NEXA_CMS_PATH . 'includes/Admin/WorkflowAdmin.php';

add_action('admin_menu', [Nexa_CMS_Workflow_Admin::class, 'register_menu']);
add_filter('rest_post_dispatch', [Nexa_CMS_Content_Controller::class, 'prevent_caching'], 10, 3);

require_once NEXA_CMS_PATH . 'includes/Database/Schema.php';
require_once NEXA_CMS_PATH . 'includes/Database/PayloadCanonicalizer.php';
require_once NEXA_CMS_PATH . 'includes/Database/TransactionManager.php';
require_once NEXA_CMS_PATH . 'includes/Database/RevisionRepository.php';
require_once NEXA_CMS_PATH . 'includes/Database/DraftRepository.php';
require_once NEXA_CMS_PATH . 'includes/Database/WorkflowRepository.php';
require_once NEXA_CMS_PATH . 'includes/API/RequestPolicy.php';
add_filter('rest_pre_dispatch', [Nexa_CMS_Request_Policy::class, 'before_dispatch'], 1, 3);
require_once NEXA_CMS_PATH . 'includes/API/ContactController.php';
require_once NEXA_CMS_PATH . 'includes/Content/SectionSchema.php';
require_once NEXA_CMS_PATH . 'includes/Content/PageMetadata.php';
require_once NEXA_CMS_PATH . 'includes/Content/PageContentService.php';
require_once NEXA_CMS_PATH . 'includes/API/ContentController.php';
require_once NEXA_CMS_PATH . 'includes/Security/PagePermissionService.php';
require_once NEXA_CMS_PATH . 'includes/Security/RoleManager.php';
require_once NEXA_CMS_PATH . 'includes/Security/SessionSecurity.php';
Nexa_CMS_Session_Security::register();
require_once NEXA_CMS_PATH . 'includes/Admin/PagePermissionsAdmin.php';
require_once NEXA_CMS_PATH . 'includes/Admin/PageBuilderAdmin.php';

add_action(
    'init',
    [Nexa_CMS_Role_Manager::class, 'ensure_role'],
    5
);

add_action(
    'init',
    [Nexa_CMS_Page_Metadata::class, 'register']
);



add_filter(
    'map_meta_cap',
    [Nexa_CMS_Page_Permission_Service::class, 'map_page_edit_capabilities'],
    10,
    4
);

add_action(
    'admin_menu',
    [Nexa_CMS_Page_Permissions_Admin::class, 'register_menu']
);

add_action(
    'admin_menu',
    [Nexa_CMS_Page_Builder_Admin::class, 'register_menu']
);

add_action(
    'admin_post_nexa_grant_page_permission',
    [Nexa_CMS_Page_Permissions_Admin::class, 'grant_permission']
);

add_action(
    'admin_post_nexa_revoke_page_permission',
    [Nexa_CMS_Page_Permissions_Admin::class, 'revoke_permission']
);

// Register the REST API route.
add_action(
    'rest_api_init',
    [Nexa_CMS_Contact_Controller::class, 'register_routes']
);

add_action(
    'rest_api_init',
    [Nexa_CMS_Content_Controller::class, 'register_routes']
);
/**
 * Preserve user data when the plugin is deactivated.
 */
function nexa_cms_deactivate(): void
{
    // Intentionally preserve database tables and user data.
}

register_deactivation_hook(__FILE__, 'nexa_cms_deactivate');






