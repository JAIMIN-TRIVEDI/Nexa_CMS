<?php
require __DIR__ . '/helpers.php';

// Only new records in the guarded tmpfs project.
$admin = (int) get_users(['role' => 'administrator', 'number' => 1])[0]->ID;
wp_set_current_user($admin);
Nexa_CMS_Role_Manager::provision(true);
$slug = 'sec-' . bin2hex(random_bytes(5));
$page = wp_insert_post(['post_type' => 'page', 'post_title' => 'Security fixture', 'post_name' => $slug]);
$second = wp_insert_post(['post_type' => 'page', 'post_title' => 'Other fixture', 'post_name' => "$slug-other"]);
check_case($page && $second, 'synthetic pages');
foreach (['editor' => 'page_editor', 'reviewer' => 'reviewer', 'publisher' => 'publisher'] as $key => $role) {
    $$key = wp_insert_user(['user_login' => "$slug-$key", 'user_pass' => wp_generate_password(), 'role' => "nexa_$role"]);
    check_case(is_int($$key), "create $key");
    check_case(Nexa_CMS_Page_Permission_Service::grant($$key, $page, $key), "grant $key");
    check_case(!user_can($$key, 'manage_options') && !user_can($$key, 'promote_users')
        && !user_can($$key, 'publish_pages') && !user_can($$key, 'nexa_manage_workflow_assignments'), "restricted $key");
}
$before = api($admin, "pages/$page/workflow-history")['events'];
check_case(Nexa_CMS_Page_Permission_Service::grant($editor, $page), 'idempotent grant');
inject_failure('INSERT INTO `nexa_workflow_events`', function () use ($page, $editor) {
    check_case(is_wp_error(Nexa_CMS_Page_Permission_Service::revoke($editor, $page)), 'failed assignment audit');
});
check_case(Nexa_CMS_Page_Permission_Service::has_assignment($editor, $page), 'revocation rolled back');
wp_set_current_user($editor);
check_case(is_wp_error(Nexa_CMS_Page_Permission_Service::grant($editor, $page, 'publisher')), 'scope escalation denied');
check_case(!user_can($editor, 'edit_post', $second), 'native cross-page denial');
check_case(!update_post_meta($page, '_nexa_sections', []), 'direct editor metadata denial');
check_case(!add_post_meta($page, '_NEXA_SCHEMA_VERSION', 1), 'metadata key case');
check_case(!current_user_can('edit_post_meta', $page, '_nexa_sections'), 'REST meta capability denial');

$draft = "pages/$page/draft";
$input = ['expectedWorkflowVersion' => 1, 'expectedDraftVersion' => 0];
$hero = ['id' => 'hero', 'type' => 'hero', 'visible' => true, 'order' => 0,
    'data' => ['heading' => "<b>Today's</b> café ☀"]];
$link = ['id' => 'next', 'type' => 'cta', 'visible' => true, 'order' => 1,
    'data' => ['heading' => 'Next', 'description' => 'Details', 'buttonLabel' => 'Open', 'buttonUrl' => '/about']];
foreach (['//example.test', 'ftp://example.test', 'https://user@example.test', 'https://', 'https:///bad',
          '/path with spaces', '/bad\\path', '/bad%0Apath', 'javascript:void(0)', '/' . str_repeat('a', 2048)] as $url) {
    $invalid = $link;
    $invalid['data']['buttonUrl'] = $url;
    api($editor, $draft, 400, $input + ['sections' => [$invalid]], 'PUT');
}
foreach ([
    ['type' => 'unknown'], ['id' => "bad\n"], ['visible' => 1], ['order' => 1.5],
    ['data' => ['heading' => ['text' => 'nested']]], ['data' => ['heading' => "control\0text"]],
    ['data' => ['heading' => str_repeat('a', 10001)]],
    ['type' => 'services', 'data' => ['items' => (object) []]],
    ['type' => 'services', 'data' => ['items' => [['title' => 'item', 'description' => 'description',
        'subtitle' => 'subtitle', 'capabilities' => (object) ['0' => 'capability']]]]],
    ['type' => 'contact_details', 'data' => ['location' => 'Here', 'email' => 'test@example.test', 'phone' => str_repeat('1', 129)]],
] as $change) {
    api($editor, $draft, 400, $input + ['sections' => [$change + $hero]], 'PUT');
}
api($editor, $draft, 400, $input + ['sections' => array_fill(0, 51, $hero)], 'PUT');
api($editor, $draft, 400, $input + ['schemaVersion' => 2, 'sections' => []], 'PUT');
check_case(!Nexa_CMS_Draft_Repository::get($page), 'invalid input never saved');
check_case(api($admin, "pages/$page/workflow-history")['events'] === $before, 'no false success evidence');

$result = api($admin, $draft, 200, $input + ['sections' => [$hero, $link]], 'PUT');
check_case($result['page']['sections'][0]['data']['heading'] === "Today's café ☀", 'plain Unicode preserved');
$input['expectedDraftVersion'] = 1;
$draftTable = $wpdb->prefix . 'page_drafts';
$where = ['page_id' => $page];
$wpdb->update($draftTable, ['updated_by' => $editor], $where);
api($admin, "pages/$page/submit", 409, $input);
check_case(!Nexa_CMS_Revision_Repository::list_for_page($page), 'invalid draft evidence rolled back');
$wpdb->update($draftTable, ['updated_by' => $admin], $where);
$token = api($admin, "pages/$page/submit", 200, $input);
$workflow = $token['workflowVersion'];
$table = $wpdb->prefix . 'page_workflow';
$wpdb->update($table, ['workflow_version' => ++$workflow], $where);
transition($admin, 'claim', 409);
$wpdb->update($table, ['workflow_version' => --$workflow], $where);
transition($admin, 'claim');
transition($admin, 'approve', 403);
transition($admin, 'release');
transition($reviewer, 'claim');
$wpdb->update($table, ['review_claimed_by' => $admin], $where);
transition($admin, 'request-changes', 409, 'Inconsistent ownership');
$wpdb->update($table, ['review_claimed_by' => $reviewer], $where);
transition($reviewer, 'approve');
transition($admin, 'return', 200, 'Review again');
check_case(api($editor, $draft)['page']['feedback'] === 'Review again', 'admin feedback visible');
$previous = $token;
$input['expectedWorkflowVersion'] = $workflow;
$token = api($admin, "pages/$page/submit", 200, $input);
$workflow = $token['workflowVersion'];
transition($reviewer, 'claim');
transition($reviewer, 'approve');
check_case($previous['revisionId'] !== $token['revisionId'] && $previous['contentHash'] === $token['contentHash'],
    'identical content has distinct revision identity');
$swap = static function ($revision) use ($wpdb, $table, $where) {
    check_case($wpdb->update($table, ['submitted_revision_id' => $revision, 'approved_revision_id' => $revision], $where) === 1,
        'synthetic pointer change');
};
$swap($previous['revisionId']);
transition($publisher, 'publish', 409, '', $previous);
api(0, "pages/$slug", 404);
$swap($token['revisionId']);
transition($publisher, 'publish');
$revision = api($publisher, "workflow/revisions/{$token['revisionId']}")['revision'];
check_case(Nexa_CMS_Audit::evidence($revision, 'publish'), 'publication evidence');
check_case(!Nexa_CMS_Audit::evidence(['submittedBy' => $reviewer] + $revision, 'approve'), 'approval identity check');
check_case(!Nexa_CMS_Audit::evidence(['pageId' => $second] + $revision, 'publish'), 'evidence scoped to page');
api(0, "pages/$slug");
$wpdb->update($wpdb->posts, ['post_password' => wp_generate_password()], ['ID' => $page]);
api(0, "pages/$slug", 404);
$wpdb->update($wpdb->posts, ['post_password' => '', 'post_status' => 'draft'], ['ID' => $page]);
api(0, "pages/$slug", 404);
$wpdb->update($wpdb->posts, ['post_status' => 'publish', 'post_modified_gmt' => gmdate('Y-m-d H:i:s')], ['ID' => $page]);
api(0, "pages/$slug");
$wpdb->update($table, ['state' => 'invalid'], $where);
api(0, "pages/$slug", 404);
$wpdb->update($table, ['state' => 'published'], $where);
transition($editor, 'withdraw', 403, 'Denied');
transition($publisher, 'withdraw', 200, 'Pause');
transition($reviewer, 'restore', 403);
transition($publisher, 'restore', 409, '', $previous);
api(0, "pages/$slug", 404);
transition($publisher, 'restore');
$events = api($admin, "pages/$page/workflow-history")['events'];
check_case(count(array_unique(array_column($events, 'event_uuid'))) === count($events), 'unique audit ids');
check_case(count(array_filter($events, fn($event) => $event['action'] === 'publish')) === 1, 'single successful publish');
echo "$count PHP security checks passed\n";
