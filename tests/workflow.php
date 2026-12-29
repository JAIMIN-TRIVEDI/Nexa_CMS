<?php
if (PHP_SAPI !== 'cli' || getenv('NEXA_TEST') !== '1' || getenv('WORDPRESS_DB_HOST') !== 'testdb:3306') {
    exit(2);
}
require '/var/www/html/wp-load.php';

$count = 0;
function check_case($ok, string $label): void
{
    global $count;
    if (!$ok || is_wp_error($ok)) {
        throw new RuntimeException("Failure after $count assertions: $label");
    }
    ++$count;
}

function api(int $user, string $route, int $status = 200, ?array $body = null, string $verb = 'POST')
{
    wp_set_current_user($user);
    $request = new WP_REST_Request($body === null ? 'GET' : $verb, '/nexa/v1/' . $route);
    if ($body !== null) {
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode($body));
    }
    $response = rest_do_request($request);
    $data = $response->get_data();
    check_case($response->get_status() === $status,
        "$user $route expected $status got " . $response->get_status() . ' ' . ($data['code'] ?? ''));
    return $data;
}

function transition(int $user, string $action, int $status = 200, string $reason = '', ?array $target = null)
{
    global $page, $token, $workflow;
    $target ??= $token;
    $route = in_array($action, ['withdraw','restore'], true)
        ? "pages/$page/$action" : "workflow/revisions/{$target['revisionId']}/$action";
    $out = api($user, $route, $status, [
        'revisionId' => $target['revisionId'], 'contentHash' => $target['contentHash'],
        'expectedWorkflowVersion' => $workflow, 'reason' => $reason,
    ]);
    if ($status === 200) {
        check_case($out['workflowVersion'] === ++$workflow, "workflow version after $action");
    }
}

function inject_failure(string $table, callable $operation): void
{
    global $wpdb;
    $filter = static function ($sql) use ($table) {
        return str_contains($sql, $table) ? 'SELECT * FROM nexa_missing_fixture_table' : $sql;
    };
    $previous = $wpdb->suppress_errors();
    add_filter('query', $filter);
    try {
        $operation();
    } finally {
        remove_filter('query', $filter);
        $wpdb->suppress_errors($previous);
    }
}

check_case($wpdb->get_var('SELECT CURRENT_USER()') === 'nexa_app@%', 'CRUD account');
check_case(get_option('nexa_cms_schema_version') === '3', 'version');
check_case(Nexa_CMS_Payload_Canonicalizer::canonicalize(['z' => [true, null, 1.0], 'a' => 1])
    === '{"a":1,"z":[true,null,1.0]}', 'canonical types and ordering');
check_case(is_wp_error(Nexa_CMS_Payload_Canonicalizer::hash([NAN])), 'invalid float');
check_case(is_wp_error(Nexa_CMS_Transaction_Manager::run(fn() => throw new Exception())), 'exception rollback');

$admin = (int) get_users(['role' => 'administrator', 'number' => 1])[0]->ID;
wp_set_current_user($admin);
Nexa_CMS_Role_Manager::provision(true);
$slug = 'case-' . bin2hex(random_bytes(5));
foreach (['editor' => 'page_editor', 'review' => 'reviewer', 'other' => 'reviewer', 'publisher' => 'publisher'] as $key => $role) {
    $$key = wp_insert_user(['user_login' => "$slug-$key", 'user_pass' => wp_generate_password(), 'role' => "nexa_$role"]);
    check_case(is_int($$key), "create $role");
}
$page = wp_insert_post(['post_type' => 'page', 'post_title' => 'Test', 'post_name' => $slug]);
$second = wp_insert_post(['post_type' => 'page', 'post_title' => 'Second', 'post_name' => "$slug-b"]);
$hero = ['id' => 'one', 'type' => 'hero', 'visible' => true, 'order' => 0, 'data' => ['heading' => 'Original']];
$original = $hero;
$hidden = array_replace($hero, ['id' => 'two', 'visible' => false, 'order' => 1]);
foreach (['_nexa_sections' => [$hero], '_nexa_schema_version' => 1] as $key => $value) {
    $wpdb->insert($wpdb->postmeta, ['post_id' => $page, 'meta_key' => $key, 'meta_value' => maybe_serialize($value)]);
    $mid = $wpdb->insert_id;
    check_case(!update_metadata_by_mid('post', $mid, 9), 'update by mid');
    check_case(!delete_metadata_by_mid('post', $mid), 'delete by mid');
    check_case(!update_post_meta($page, $key, $value), 'update');
    check_case(!add_post_meta($page, $key, $value), 'add');
    check_case(!delete_post_meta($page, $key), 'delete');
}
wp_cache_delete($page, 'post_meta');
foreach ([$editor => 'editor', $review => 'reviewer', $other => 'reviewer', $publisher => 'publisher'] as $id => $scope) {
    check_case(Nexa_CMS_Page_Permission_Service::grant($id, $page, $scope), "grant $scope");
}
$draft = "pages/$page/draft";
$public = "pages/$slug";
$history = "pages/$page/workflow-history";
$workflow = 1;
$version = 0;
$input = static function () use (&$version, &$workflow, &$hero, $hidden) {
    return ['expectedDraftVersion' => $version, 'expectedWorkflowVersion' => $workflow, 'sections' => [$hidden, $hero]];
};
$submit = static function ($status = 200) use ($editor, $page, $input, &$workflow, &$token) {
    $out = api($editor, "pages/$page/submit", $status, $input());
    if ($status === 200) {
        $token = $out;
        check_case($token['workflowVersion'] === ++$workflow, 'submit version');
    }
};
api(0, $draft, 401);
api($editor, "pages/$second/content", 403);
api($review, $draft, 403);
api($publisher, 'workflow/review-queue', 403);
api($editor, 'workflow/publishing-queue', 403);
api($review, "pages/$second/workflow-history", 403);
check_case(is_wp_error(Nexa_CMS_Page_Permission_Service::grant($review, $second, 'reviewer')), 'no self assignment');
check_case(api($editor, "pages/$page/content")['page']['sections'] === [$hero], 'legacy initial view');
api($editor, $draft, 400, [], 'PUT');
api($editor, $draft, 400, ['sections' => (object) []] + $input(), 'PUT');
api($editor, $draft, 400, ['expectedDraftVersion' => '0'] + $input(), 'PUT');
api($editor, $draft, 409, ['expectedWorkflowVersion' => 3] + $input(), 'PUT');
api($editor, $draft, 400, ['sections' => [$hero,$hero]] + $input(), 'PUT');
api($editor, $draft, 400, ['sections' => [$hero + ['extra' => true]]] + $input(), 'PUT');
inject_failure('INSERT INTO `nexa_workflow_events`', fn() => api($editor, $draft, 500, $input(), 'PUT'));
check_case(!Nexa_CMS_Draft_Repository::get($page) && !Nexa_CMS_Workflow_Repository::get($page), 'draft rollback');
$saved = api($editor, "pages/$page/content", 200, $input(), 'PUT')['page'];
check_case($saved['sections'][0]['id'] === 'one' && $saved['draftVersion'] === 1, 'ordered save');
api($editor, $draft, 409, $input(), 'PUT');
$submit(409);
++$version;
inject_failure('INSERT INTO `nexa_workflow_events`', fn() => $submit(500));
check_case(Nexa_CMS_Revision_Repository::list_for_page($page) === [], 'submission rollback');
$submit();
$cancelled = $token;
transition($editor, 'cancel');
$submit();
$submit(409);
api($editor, $draft, 409, $input(), 'PUT');
api(0, $public, 404);
$queue = api($review, 'workflow/review-queue')['items'];
check_case(count($queue) === 1 && $queue[0]['revisionId'] === $token['revisionId'], 'scope filtered');
transition($publisher, 'publish', 409);
transition($editor, 'claim', 403);
transition($review, 'claim', 409, '', $cancelled);
transition($review, 'claim');
transition($other, 'release', 403);
transition($other, 'approve', 403);
transition($review, 'release');
transition($other, 'claim');
transition($other, 'request-changes', 400);
transition($other, 'request-changes', 200, 'Fix heading');
check_case(api($editor, $draft)['page']['feedback'] === 'Fix heading', 'feedback');
$hero['data']['heading'] = 'Corrected';
api($editor, $draft, 200, $input(), 'PUT');
++$version;
$submit();
wp_set_current_user($admin);
(new WP_User($editor))->add_role('nexa_reviewer');
(new WP_User($editor))->add_role('nexa_publisher');
foreach (['reviewer','publisher'] as $scope) {
    check_case(Nexa_CMS_Page_Permission_Service::grant($editor, $page, $scope), 'dual scope');
}
transition($editor, 'claim');
transition($editor, 'approve', 403);
transition($admin, 'release');
transition($review, 'claim');
transition($review, 'approve', 409, '', ['contentHash' => str_repeat('0',64)] + $token);
transition($review, 'approve');
transition($publisher, 'return', 403);
transition($admin, 'return', 200, 'Recheck');
$submit();
transition($review, 'claim');
transition($review, 'approve');
transition($editor, 'publish', 403);
transition($review, 'publish', 403);
transition($publisher, 'publish', 409, '', $cancelled);
api(0, $public, 404);
wp_publish_post($page);
check_case(get_post_status($page) === 'draft', 'native direct publish blocked');
check_case(!wp_update_post(['ID' => $page, 'post_status' => 'publish']), 'native update blocked');
check_case(!wp_trash_post($page) && !wp_delete_post($page, true), 'history deletion blocked');
inject_failure('UPDATE `nexa_posts` SET', fn() => transition($publisher, 'publish', 500));
check_case(Nexa_CMS_Workflow_Repository::get($page)['state'] === 'approved', 'publication rollback');
transition($publisher, 'publish');
$first = $token;
check_case(api(0, $public)['page']['sections'][0]['data']['heading'] === 'Corrected', 'published');
$hero['data']['heading'] = 'Replacement';
api($editor, $draft, 200, $input(), 'PUT');
++$version;
++$workflow;
$submit();
transition($review, 'claim');
transition($review, 'approve');
check_case(api(0, $public)['page']['sections'][0]['data']['heading'] === 'Corrected', 'old projection');
transition($publisher, 'publish');
check_case(api(0, $public)['page']['sections'][0]['data']['heading'] === 'Replacement', 'replacement');
transition($publisher, 'withdraw', 400);
transition($publisher, 'withdraw', 200, 'Pause');
api(0, $public, 404);
transition($publisher, 'restore', 409, '', $cancelled);
transition($publisher, 'restore', 200, '', $first);
check_case(api(0, $public)['page']['sections'][0]['data']['heading'] === 'Corrected', 'historical restore');
check_case(get_post_meta($page, '_nexa_sections', true) === [$original], 'metadata intact');
$events = api($review, $history)['events'];
check_case(count(array_filter($events, fn($e) => $e['action'] === 'publish')) === 2, 'exact publication count');
check_case($events[0]['action'] === 'restore' && (int) $events[0]['actor_user_id'] === $publisher
    && $events[0]['content_hash'] === $first['contentHash'], 'audit binding');
wp_set_current_user($admin);
check_case(Nexa_CMS_Page_Permission_Service::revoke($review, $page, 'reviewer'), 'revoke');
api($review, $history, 403);
api($review, "workflow/revisions/{$first['revisionId']}", 403);
check_case(api($review, 'workflow/review-queue')['items'] === [], 'queue revocation');
// Withdrawal must still work during replacement review.
api($editor, $draft, 200, $input(), 'PUT');
++$version;
++$workflow;
$submit();
transition($other, 'claim');
transition($publisher, 'withdraw', 409, 'Wrong target');
transition($publisher, 'withdraw', 200, 'Pause during review', $first);
api(0, $public, 404);
transition($other, 'approve', 409);
transition($publisher, 'restore', 200, '', $first);
api(0, $public);
$wpdb->suppress_errors();
foreach (['workflow_events','page_revisions'] as $table) {
    foreach (['UPDATE nexa_%s SET page_id=page_id','DELETE FROM nexa_%s'] as $statement) {
        check_case($wpdb->query(sprintf($statement, $table) . " WHERE page_id=$page LIMIT 1") === false
            && str_contains($wpdb->last_error, 'immutable record'), "$table trigger");
    }
}
$wpdb->suppress_errors(false);
$wpdb->insert('nexa_page_revisions', ['revision_uuid' => wp_generate_uuid4(), 'page_id' => $second,
    'revision_number' => 1, 'payload' => '[]', 'submitted_by' => $admin, 'content_hash' => str_repeat('a', 64)]);
$bad = (int) $wpdb->insert_id;
check_case($bad && is_wp_error(Nexa_CMS_Revision_Repository::get($bad)), 'corrupt hash rejected');
check_case(is_wp_error(Nexa_CMS_Page_Content_Service::verified($second, $first['revisionId'])), 'foreign revision rejected');
$wpdb->update('nexa_page_workflow', ['published_revision_id' => $bad], ['page_id' => $page]);
api(0, $public, 404);
echo "$count PHP integration checks passed\n";
