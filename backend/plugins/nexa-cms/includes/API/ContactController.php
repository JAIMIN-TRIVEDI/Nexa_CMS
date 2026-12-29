<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Nexa_CMS_Contact_Controller
{
    public static function register_routes(): void
    {
        register_rest_route('nexa/v1', '/contact', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [self::class, 'create'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function create(WP_REST_Request $request)
    {
        global $wpdb;

        // Read submitted values.
        $raw_name = $request->get_param('name');
        $raw_email = $request->get_param('email');
        $raw_subject = $request->get_param('subject');
        $raw_message = $request->get_param('message');

        // Reject unexpected data types.
        if (
            !is_string($raw_name) ||
            !is_string($raw_email) ||
            !is_string($raw_subject) ||
            !is_string($raw_message)
        ) {
            return new WP_Error(
                'nexa_invalid_input',
                'Please provide valid contact form information.',
                ['status' => 400]
            );
        }

        // Sanitize input on the server.
        $name = sanitize_text_field(trim($raw_name));
        $email = sanitize_email(trim($raw_email));
        $subject = sanitize_key(trim($raw_subject));
        $message = sanitize_textarea_field(trim($raw_message));

        // Validate the name.
        $name_length = self::text_length($name);

        if ($name_length < 2 || $name_length > 100) {
            return new WP_Error(
                'nexa_invalid_name',
                'Name must contain between 2 and 100 characters.',
                ['status' => 400]
            );
        }

        // Validate the email.
        if (
            strlen($email) > 254 ||
            !is_email($email)
        ) {
            return new WP_Error(
                'nexa_invalid_email',
                'Please enter a valid email address.',
                ['status' => 400]
            );
        }

        // Validate the selected service.
        $allowed_subjects = [
            'web-development',
            'ui-ux-design',
            'digital-strategy',
            'other',
        ];

        if (!in_array($subject, $allowed_subjects, true)) {
            return new WP_Error(
                'nexa_invalid_subject',
                'Please select a valid service.',
                ['status' => 400]
            );
        }

        // Validate the message.
        $message_length = self::text_length($message);

        if ($message_length < 10 || $message_length > 3000) {
            return new WP_Error(
                'nexa_invalid_message',
                'Message must contain between 10 and 3000 characters.',
                ['status' => 400]
            );
        }

        // Generate a server-controlled submission identifier.
        $submission_id = wp_generate_uuid4();

        $table_name = $wpdb->prefix . 'contact_submissions';

        // Persist the submission.
        $inserted = $wpdb->insert(
            $table_name,
            [
                'submission_id' => $submission_id,
                'name' => $name,
                'email' => $email,
                'subject' => $subject,
                'message' => $message,
                'status' => 'new',
            ],
            [
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ($inserted === false) {
            error_log('Nexa CMS: Contact submission could not be stored.');

            return new WP_Error(
                'nexa_submission_failed',
                'We could not process your message. Please try again later.',
                ['status' => 500]
            );
        }

        return new WP_REST_Response(
            [
                'success' => true,
                'message' => 'Your message has been submitted successfully.',
                'submissionId' => $submission_id,
            ],
            201
        );
    }

    private static function text_length(string $value): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    }
}
