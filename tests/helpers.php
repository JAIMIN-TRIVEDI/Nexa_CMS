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
