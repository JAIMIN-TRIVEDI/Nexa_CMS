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
                foreach (['page_id', 'revision_id'] as $key) {
                    if (isset($params[$key]) && (int) $params[$key] > 9007199254740991) {
                        return new WP_Error('nexa_id', 'Invalid identifier.', ['status' => 400]);
                    }
                }
                $page = (int) ($params['page_id'] ?? 0);
                if ($page && !Nexa_CMS_Workflow_Service::allowed($action === 'get' ? 'save' : $action, $page)) {
                    return Nexa_CMS_Workflow_Service::denied();
                }
                $body = Nexa_CMS_Request_Policy::body($request, $action);
                if (is_wp_error($body)) {
                    return $body;
                }
                $id = (int) ($params['revision_id'] ?? $body['revisionId'] ?? 0);
                if (isset($body['revisionId']) && $id !== $body['revisionId']) {
                    return new WP_Error('nexa_id', 'Revision identifiers differ.', ['status' => 400]);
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
        if (str_starts_with(strtolower($request->get_route()), '/nexa/v1/')) {
            $response->header('X-Content-Type-Options', 'nosniff');
            $response->header('Referrer-Policy', 'no-referrer');
            $response->header('Cache-Control', 'private, no-store, max-age=0');
        }
        return $response;
    }
}
