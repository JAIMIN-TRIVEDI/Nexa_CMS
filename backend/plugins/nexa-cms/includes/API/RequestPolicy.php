<?php
defined('ABSPATH') || exit;

/** Keep transport validation separate from page authorization and section semantics. */
final class Nexa_CMS_Request_Policy
{
    public static function before_dispatch($result, $server, WP_REST_Request $request)
    {
        $route = strtolower(rtrim($request->get_route(), '/'));
        if ($result !== null || !str_starts_with($route, '/nexa/v1/')) {
            return $result;
        }
        // Run before WordPress parses the JSON parameters.
        $limit = $route === '/nexa/v1/contact' ? 32768 : 1048576;
        if (strlen($request->get_body()) > $limit) {
            return new WP_Error('nexa_size', 'Request body too large.', ['status' => 413]);
        }
        return $result;
    }

    public static function body(WP_REST_Request $request, string $action): array|WP_Error
    {
        if (in_array($request->get_method(), ['GET', 'HEAD'], true)) {
            return [];
        }
        if (!$request->is_json_content_type()) {
            return new WP_Error('nexa_type', 'A JSON request is required.', ['status' => 415]);
        }
        $object = json_decode($request->get_body(), false, 16);
        $invalid = new WP_Error('nexa_input', 'Invalid request fields.', ['status' => 400]);
        if (!is_object($object)) {
            return $invalid;
        }
        $allowed = match ($action) {
            'contact' => ['name', 'email', 'subject', 'message'],
            'save' => ['expectedWorkflowVersion', 'expectedDraftVersion', 'sections', 'schemaVersion'],
            'submit' => ['expectedWorkflowVersion', 'expectedDraftVersion'],
            default => ['expectedWorkflowVersion', 'contentHash', 'reason', 'revisionId'],
        };
        if (array_diff(array_keys((array) $object), $allowed)) {
            return $invalid;
        }
        // WordPress decodes JSON objects into associative arrays. Check list
        // boundaries first, including empty objects and numeric object keys.
        if ($action === 'save') {
            if (!is_array($object->sections ?? null)) {
                return $invalid;
            }
            foreach ($object->sections as $section) {
                if (!is_object($section) || !is_object($section->data ?? null)) {
                    return $invalid;
                }
                if (property_exists($section->data, 'items')) {
                    if (!is_array($section->data->items)) {
                        return $invalid;
                    }
                    foreach ($section->data->items as $item) {
                        if (!is_object($item) || (property_exists($item, 'capabilities') && !is_array($item->capabilities))) {
                            return $invalid;
                        }
                    }
                }
            }
        }
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return $invalid;
        }
        foreach (['expectedWorkflowVersion', 'expectedDraftVersion', 'revisionId'] as $key) {
            if (array_key_exists($key, $body) && (!is_int($body[$key])
                || $body[$key] < ($key === 'expectedDraftVersion' ? 0 : 1) || $body[$key] > 9007199254740991)) {
                return $invalid;
            }
        }
        if (array_key_exists('contentHash', $body)
            && (!is_string($body['contentHash']) || !preg_match('/^[a-f0-9]{64}$/D', $body['contentHash']))) {
            return $invalid;
        }
        if (array_key_exists('reason', $body) && !self::text($body['reason'])) {
            return $invalid;
        }
        return $body;
    }

    public static function text(mixed $value): bool
    {
        return is_string($value) && preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $value) === 0;
    }
}
