<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Executes atomic operations using the WordPress database connection.
 */
final class Nexa_CMS_Transaction_Manager
{
    private static bool $active = false;

    // Repositories return errors directly to the owning service transaction.
    public static function participate(callable $operation)
    {
        global $wpdb;
        return self::$active ? $operation($wpdb) : self::run($operation);
    }

    /**
     * Run an operation atomically.
     *
     * The callback receives the active wpdb instance.
     *
     * @return mixed|WP_Error
     */
    public static function run(callable $operation)
    {
        global $wpdb;

        if (self::$active) {
            return new WP_Error(
                'nexa_nested_transaction',
                'Nested database transactions are not supported.',
                ['status' => 500]
            );
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error(
                'nexa_transaction_start_failed',
                'The database transaction could not be started.',
                ['status' => 500]
            );
        }

        // wpdb debug output can include the full SQL payload.
        $previous = $wpdb->suppress_errors();
        self::$active = true;

        try {
            $result = $operation($wpdb);

            if (is_wp_error($result) || $result === false) {
                $wpdb->query('ROLLBACK');

                return is_wp_error($result)
                    ? $result
                    : new WP_Error(
                        'nexa_transaction_operation_failed',
                        'The database operation could not be completed.',
                        ['status' => 500]
                    );
            }

            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');

                return new WP_Error(
                    'nexa_transaction_commit_failed',
                    'The database transaction could not be committed.',
                    ['status' => 500]
                );
            }

            return $result;
        } catch (Throwable $exception) {
            $wpdb->query('ROLLBACK');

            return new WP_Error(
                'nexa_transaction_exception',
                'The database transaction failed unexpectedly.',
                ['status' => 500]
            );
        } finally {
            self::$active = false;
            $wpdb->suppress_errors($previous);
        }
    }
}
