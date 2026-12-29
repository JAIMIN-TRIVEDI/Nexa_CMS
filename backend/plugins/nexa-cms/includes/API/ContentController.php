<?php
defined('ABSPATH') || exit;

final class Nexa_CMS_Content_Controller
{
    public static function register_routes(): void
    {
        register_rest_route('nexa/v1', '/pages/(?P<slug>[a-z0-9-]+)', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => static fn($r) => Nexa_CMS_Page_Content_Service::published($r->get_url_params()['slug']),
        ]);
        $page = '/pages/(?P<page_id>[1-9]\d*)/';
        $revision = '/workflow/revisions/(?P<revision_id>[1-9]\d*)';
        foreach (['draft', 'content'] as $suffix) {
            self::route($page . $suffix, 'GET', 'get');
            self::route($page . $suffix, $suffix === 'draft' ? 'PUT' : WP_REST_Server::EDITABLE, 'save');
        }
        self::route($page . 'workflow-history', 'GET', 'history');
        foreach (['submit', 'withdraw', 'restore'] as $action) {
            self::route($page . $action, 'POST', $action);
        }
        foreach (['review-queue', 'publishing-queue'] as $queue) {
            self::route('/workflow/' . $queue, 'GET', $queue);
        }
        self::route($revision, 'GET', 'revision');
        foreach (['claim', 'release', 'cancel', 'request-changes', 'approve', 'return', 'publish'] as $action) {
            self::route($revision . '/' . $action, 'POST', $action);
        }
    }

    private static function route(string $path, string $methods, string $action): void
    {
        register_rest_route('nexa/v1', $path, [
            'methods' => $methods,
            'permission_callback' => static fn() => is_user_logged_in(),
            'callback' => static function (WP_REST_Request $request) use ($action) {
                $params = $request->get_url_params();
                $page = (int) ($params['page_id'] ?? 0);
                $body = $request->get_json_params() ?? [];
                // Associative JSON decoding otherwise turns an empty object into an empty section list.
                if ($action === 'save' && !is_array(json_decode($request->get_body())->sections ?? null)) {
                    return new WP_Error('nexa_sections', 'A JSON sections list is required.', ['status' => 400]);
                }
                if (!is_array($body)) {
                    return new WP_Error('nexa_json', 'Expected a JSON object.', ['status' => 400]);
                }
                $id = isset($params['revision_id']) ? (int) $params['revision_id']
                    : (is_int($body['revisionId'] ?? null) ? $body['revisionId'] : 0);
                if ($page && !Nexa_CMS_Workflow_Service::allowed($action === 'get' ? 'save' : $action, $page)) {
                    return Nexa_CMS_Workflow_Service::denied();
                }
                return match ($action) {
                    'get' => Nexa_CMS_Page_Content_Service::get($page),
                    'save' => Nexa_CMS_Page_Content_Service::save($page, $body),
                    'history' => Nexa_CMS_Audit::history($page),
                    'revision' => Nexa_CMS_Workflow_Service::revision($id),
                    'review-queue', 'publishing-queue' => Nexa_CMS_Workflow_Service::queue($action),
                    default => Nexa_CMS_Workflow_Service::act($action, $page, $id, $body),
                };
            },
        ]);
    }

    public static function prevent_caching($response, $server, $request)
    {
        if (str_starts_with($request->get_route(), '/nexa/v1/')) {
            $response->header('Cache-Control', 'private, no-store, max-age=0');
        }
        return $response;
    }
}
