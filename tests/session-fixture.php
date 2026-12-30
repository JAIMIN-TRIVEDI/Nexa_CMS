<?php
if (PHP_SAPI !== 'cli' || getenv('NEXA_TEST') !== '1'
    || getenv('WORDPRESS_DB_HOST') !== 'testdb:3306'
    || getenv('WORDPRESS_DB_USER') !== 'nexa_app') {
    exit(1);
}
require '/var/www/html/wp-load.php';
if ($wpdb->get_var('SELECT CURRENT_USER()') !== 'nexa_app@%') {
    throw new RuntimeException('Unexpected test identity.');
}
$request = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$run = $request['run'];
if (!preg_match('/^session-[a-f0-9]{16}$/D', $run)) {
    throw new RuntimeException('Expected a synthetic run identifier.');
}
$action = $request['action'];
$roles = [
    'admin' => 'administrator',
    'editor' => 'nexa_page_editor',
    'reviewer' => 'nexa_reviewer',
    'publisher' => 'nexa_publisher',
];
if ($action === 'create') {
    Nexa_CMS_Role_Manager::provision(true);
    add_role($run, 'Temporary session test role', ['read' => true]);
    foreach ($roles as $key => $role) {
        $id = wp_insert_user([
            'user_login' => "$key-$run",
            'user_pass' => $request['passwords'][$key],
            'user_email' => "$key-$run@example.test",
            'role' => $role,
        ]);
        if (is_wp_error($id)) {
            throw new RuntimeException('Synthetic account setup failed.');
        }
    }
    get_user_by('login', "editor-$run")->add_role($run);
    foreach ([$run, "$run-other"] as $slug) {
        $id = wp_insert_post(['post_type' => 'page', 'post_title' => $slug, 'post_name' => $slug], true);
        if (is_wp_error($id)) {
            throw new RuntimeException('Synthetic page setup failed.');
        }
        $pages[] = $id;
    }
    echo wp_json_encode($pages);
    exit;
}

$page = get_page_by_path($run, OBJECT, 'page');
$admin = get_user_by('login', "admin-$run");
$scope = $request['scope'];
$user = get_user_by('login', "$scope-$run");
if (!$page || !$user || !$admin || !isset($roles[$scope])) {
    throw new RuntimeException('Unknown synthetic account or page.');
}
wp_set_current_user($admin->ID);
switch ($action) {
    case 'grant':
    case 'revoke':
        $result = Nexa_CMS_Page_Permission_Service::$action($user->ID, $page->ID, $scope);
        if ($result !== true) {
            throw new RuntimeException('Assignment failed.');
        }
        break;
    case 'demote':
        $user->set_role('subscriber');
        break;
    case 'direct':
        $user->add_cap('nexa_fixture_flag');
        break;
    case 'definition':
        get_role($run)->add_cap('nexa_fixture_flag');
        break;
    case 'expire':
        // Move only the synthetic user's server-side expiry into the past.
        $sessions = get_user_meta($user->ID, 'session_tokens', true);
        if (!$sessions) {
            throw new RuntimeException('Session missing before expiry test.');
        }
        foreach (array_keys($sessions) as $key) {
            $sessions[$key]['expiration'] = time() - 5;
        }
        update_user_meta($user->ID, 'session_tokens', $sessions);
        break;
    case 'logout':
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        break;
    case 'messages':
        // Exercise the UI filter with synthetic errors, without attempts at login.
        $_POST['log'] = $_POST['pwd'] = 'fixture';
        $messages = [];
        foreach (['invalid_username', 'invalid_email', 'incorrect_password'] as $code) {
            $error = apply_filters('wp_login_errors', new WP_Error($code, $code), '');
            $messages[] = [$error->get_error_code(), $error->get_error_message()];
        }
        echo wp_json_encode(count(array_unique($messages, SORT_REGULAR)) === 1
            && $messages[0][0] === 'nexa_login_failed');
        exit;
    default:
        throw new RuntimeException('Unknown fixture operation.');
}
echo 'true';
