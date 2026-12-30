<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Defines and validates structured Nexa page sections.
 */
final class Nexa_CMS_Section_Schema
{
    private const MAX_SECTIONS = 50;

    /**
     * Supported section types and their allowed fields.
     */
    private const SECTION_FIELDS = [
        'hero' => [
            'required' => ['heading'],
            'optional' => ['eyebrow', 'description'],
        ],

        'intro' => [
            'required' => ['heading', 'body'],
            'optional' => [],
        ],

        'services' => [
            'required' => ['items'],
            'optional' => ['heading'],
        ],

        'story' => [
            'required' => ['heading', 'body'],
            'optional' => [],
        ],

        'values' => [
            'required' => ['items'],
            'optional' => ['heading'],
        ],

        'cta' => [
            'required' => ['heading', 'description', 'buttonLabel', 'buttonUrl'],
            'optional' => [],
        ],

        'contact_details' => [
            'required' => ['email', 'location'],
            'optional' => ['phone'],
        ],
    ];

    /**
     * Validate a complete page section collection.
     *
     * @param mixed $sections Untrusted section data.
     * @return array|WP_Error
     */
    public static function validate($sections)
    {
        if (!is_array($sections) || !array_is_list($sections)) {
            return new WP_Error(
                'nexa_invalid_sections',
                'Sections must be a list.'
            );
        }

        if (count($sections) > self::MAX_SECTIONS) {
            return new WP_Error(
                'nexa_too_many_sections',
                'A page cannot contain more than 50 sections.'
            );
        }

        $validated = [];
        $used_ids = [];

        foreach ($sections as $section) {
            if (!self::bounded_text($section)) {
                return new WP_Error('nexa_text', 'Invalid or oversized section text.');
            }
            $result = self::validate_section($section);

            if (is_wp_error($result)) {
                return $result;
            }

            if (isset($used_ids[$result['id']])) {
                return new WP_Error(
                    'nexa_duplicate_section_id',
                    'Section IDs must be unique within a page.'
                );
            }

            $used_ids[$result['id']] = true;
            $validated[] = $result;
        }

        usort(
            $validated,
            static fn(array $a, array $b): int => $a['order'] <=> $b['order']
        );

        return $validated;
    }

    /**
     * Validate one section.
     *
     * @param mixed $section
     * @return array|WP_Error
     */
    private static function validate_section($section)
    {
        if (!is_array($section)) {
            return new WP_Error(
                'nexa_invalid_section',
                'Every section must be an object.'
            );
        }

        $allowed_keys = ['id', 'type', 'visible', 'order', 'data'];

        if (array_diff(array_keys($section), $allowed_keys)) {
            return new WP_Error(
                'nexa_unknown_section_field',
                'A section contains unsupported fields.'
            );
        }

        foreach ($allowed_keys as $key) {
            if (!array_key_exists($key, $section)) {
                return new WP_Error(
                    'nexa_missing_section_field',
                    sprintf('Section field "%s" is required.', $key)
                );
            }
        }

        if (
            !is_string($section['id']) ||
            !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $section['id'])
        ) {
            return new WP_Error(
                'nexa_invalid_section_id',
                'Section ID is invalid.'
            );
        }

        if (
            !is_string($section['type']) ||
            !isset(self::SECTION_FIELDS[$section['type']])
        ) {
            return new WP_Error(
                'nexa_unknown_section_type',
                'The section type is not supported.'
            );
        }

        if (!is_bool($section['visible'])) {
            return new WP_Error(
                'nexa_invalid_visibility',
                'Section visibility must be a boolean.'
            );
        }

        if (
            !is_int($section['order']) ||
            $section['order'] < 0 ||
            $section['order'] > 1000
        ) {
            return new WP_Error(
                'nexa_invalid_section_order',
                'Section order must be an integer between 0 and 1000.'
            );
        }

        if (!is_array($section['data'])) {
            return new WP_Error(
                'nexa_invalid_section_data',
                'Section data must be an object.'
            );
        }

        $schema = self::SECTION_FIELDS[$section['type']];
        $required = $schema['required'];
        $optional = $schema['optional'];

        foreach ($required as $field) {
            if (!array_key_exists($field, $section['data'])) {
                return new WP_Error(
                    'nexa_missing_content_field',
                    sprintf('Required content field "%s" is missing.', $field)
                );
            }
        }

        if (
            array_diff(
                array_keys($section['data']),
                array_merge($required, $optional)
            )
        ) {
            return new WP_Error(
                'nexa_unknown_content_field',
                'Section data contains unsupported fields.'
            );
        }

        $data = self::validate_section_data(
            $section['type'],
            $section['data']
        );

        if (is_wp_error($data)) {
            return $data;
        }

        return [
            'id' => $section['id'],
            'type' => $section['type'],
            'visible' => $section['visible'],
            'order' => $section['order'],
            'data' => $data,
        ];
    }

    /**
     * Validate the actual content for a section type.
     *
     * @param string $type
     * @param array $data
     * @return array|WP_Error
     */
    private static function validate_section_data(
        string $type,
        array $data
    ) {
        $validated = [];

        foreach ($data as $field => $value) {
            if ($field === 'items') {
                if (
                    !is_array($value) ||
                    !array_is_list($value) ||
                    count($value) > 30
                ) {
                    return new WP_Error(
                        'nexa_invalid_items',
                        'Section items must be a list containing no more than 30 entries.'
                    );
                }

                $items = [];

                foreach ($value as $item) {
                    if (!is_array($item)) {
                        return new WP_Error(
                            'nexa_invalid_item',
                            'Each section item must be an object.'
                        );
                    }


                    if ($type === 'services') {
                        $compact_keys = ['title', 'description'];

                        $expanded_keys = [
                            'title',
                            'subtitle',
                            'description',
                            'capabilities',
                        ];

                        $item_keys = array_keys($item);

                        $is_compact =
                            count($item_keys) === count($compact_keys) &&
                            !array_diff($compact_keys, $item_keys) &&
                            !array_diff($item_keys, $compact_keys);

                        $is_expanded =
                            count($item_keys) === count($expanded_keys) &&
                            !array_diff($expanded_keys, $item_keys) &&
                            !array_diff($item_keys, $expanded_keys);

                        if (!$is_compact && !$is_expanded) {
                            return new WP_Error(
                                'nexa_invalid_service',
                                'A service must contain either title and description, or title, subtitle, description and capabilities.'
                            );
                        }

                        $required_strings = $is_expanded
                            ? ['title', 'subtitle', 'description']
                            : ['title', 'description'];

                        foreach ($required_strings as $key) {
                            if (!is_string($item[$key])) {
                                return new WP_Error(
                                    'nexa_invalid_service_field',
                                    sprintf('Service field "%s" must be a string.', $key)
                                );
                            }
                        }

                        $title = sanitize_text_field($item['title']);
                        $description = sanitize_textarea_field($item['description']);

                        if (!$title || !$description) {
                            return new WP_Error(
                                'nexa_empty_service_field',
                                'Service title and description cannot be empty.'
                            );
                        }

                        $validated_service = [
                            'title' => $title,
                            'description' => $description,
                        ];

                        if ($is_expanded) {
                            $subtitle = sanitize_text_field($item['subtitle']);

                            if (!$subtitle) {
                                return new WP_Error(
                                    'nexa_empty_service_field',
                                    'Service subtitle cannot be empty.'
                                );
                            }

                            $capabilities = $item['capabilities'];

                            if (
                                !is_array($capabilities) ||
                                !array_is_list($capabilities) ||
                                count($capabilities) < 1 ||
                                count($capabilities) > 20
                            ) {
                                return new WP_Error(
                                    'nexa_invalid_capabilities',
                                    'Each expanded service must have between 1 and 20 capabilities.'
                                );
                            }

                            $validated_capabilities = [];

                            foreach ($capabilities as $capability) {
                                if (!is_string($capability)) {
                                    return new WP_Error(
                                        'nexa_invalid_capability',
                                        'Service capabilities must be strings.'
                                    );
                                }

                                $capability = sanitize_text_field($capability);

                                if (!$capability) {
                                    return new WP_Error(
                                        'nexa_empty_capability',
                                        'Service capabilities cannot be empty.'
                                    );
                                }

                                $validated_capabilities[] = $capability;
                            }

                            $validated_service = [
                                'title' => $title,
                                'subtitle' => $subtitle,
                                'description' => $description,
                                'capabilities' => $validated_capabilities,
                            ];
                        }

                        $items[] = $validated_service;

                        continue;
                    }

                    // Preserve the existing Values item structure.
                    if (
                        !isset($item['title'], $item['description']) ||
                        !is_string($item['title']) ||
                        !is_string($item['description']) ||
                        array_diff(
                            array_keys($item),
                            ['title', 'description']
                        )
                    ) {
                        return new WP_Error(
                            'nexa_invalid_item',
                            'Each item must contain only a title and description.'
                        );
                    }

                    $items[] = [
                        'title' => sanitize_text_field($item['title']),
                        'description' => sanitize_textarea_field(
                            $item['description']
                        ),
                    ];
                }

                $validated[$field] = $items;
                continue;
            }

            if (!is_string($value)) {
                return new WP_Error(
                    'nexa_invalid_content_value',
                    sprintf('Content field "%s" must be a string.', $field)
                );
            }

            if ($field === 'email') {
                if (strlen($value) > 254 || sanitize_email($value) !== $value || !is_email($value)) {
                    return new WP_Error(
                        'nexa_invalid_contact_email',
                        'Contact email address is invalid.'
                    );
                }
            } elseif ($field === 'buttonUrl') {
                if (!self::safe_link($value)) {
                    return new WP_Error(
                        'nexa_invalid_button_url',
                        'Button URLs must be relative paths or HTTPS URLs.'
                    );
                }
            } elseif (
                $field === 'body' ||
                $field === 'description'
            ) {
                $value = sanitize_textarea_field($value);
            } else {
                $value = sanitize_text_field($value);
            }

            $validated[$field] = $value;
        }

        return $validated;
    }

    // Bound text at every level, including service and capability lists.
    private static function bounded_text(mixed $value, int $depth = 0, int $limit = 10000): bool
    {
        if ($depth > 6) {
            return false;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (!self::bounded_text($item, $depth + 1, $key === 'phone' ? 128 : 10000)) {
                    return false;
                }
            }
        }
        if (!is_string($value)) {
            return true;
        }
        return Nexa_CMS_Request_Policy::text($value)
            && (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value)) <= $limit;
    }

    private static function safe_link(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048 || str_contains($url, '\\')
            || preg_match('/[\s\p{Cc}]|%(?:00|0a|0d|5c)/iu', $url)
            || esc_url_raw($url, ['https']) !== $url) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }
        $parts = wp_parse_url($url);
        return str_starts_with($url, 'https://') && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])
            && filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}
