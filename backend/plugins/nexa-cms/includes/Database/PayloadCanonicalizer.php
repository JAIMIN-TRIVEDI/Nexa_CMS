<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Produces deterministic JSON and SHA-256 hashes for Nexa payloads.
 */
final class Nexa_CMS_Payload_Canonicalizer
{
    private const JSON_FLAGS =
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_PRESERVE_ZERO_FRACTION |
        JSON_THROW_ON_ERROR;

    /**
     * Normalize supported payload values recursively.
     *
     * Associative-array keys are sorted; list ordering is preserved.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function normalize($value)
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                $normalized = [];

                foreach ($value as $item) {
                    $normalized[] = self::normalize($item);
                }

                return $normalized;
            }

            $normalized = $value;
            ksort($normalized, SORT_STRING);

            foreach ($normalized as $key => $item) {
                $normalized[$key] = self::normalize($item);
            }

            return $normalized;
        }

        if (
            $value === null ||
            is_bool($value) ||
            is_int($value) ||
            is_string($value)
        ) {
            return $value;
        }

        if (is_float($value) && is_finite($value)) {
            return $value;
        }

        throw new InvalidArgumentException(
            'Payload contains an unsupported value.'
        );
    }

    /**
     * Return deterministic JSON for a payload.
     *
     * @param mixed $payload
     * @return string|WP_Error
     */
    public static function canonicalize($payload)
    {
        if (!is_array($payload)) {
            return new WP_Error(
                'nexa_invalid_payload',
                'The content payload must be an array.',
                ['status' => 400]
            );
        }

        try {
            return json_encode(
                self::normalize($payload),
                self::JSON_FLAGS,
                64
            );
        } catch (Throwable $exception) {
            return new WP_Error(
                'nexa_payload_canonicalization_failed',
                'The content payload could not be canonicalized.',
                ['status' => 400]
            );
        }
    }

    /**
     * Return the SHA-256 hash of canonical payload JSON.
     *
     * @param mixed $payload
     * @return string|WP_Error
     */
    public static function hash($payload)
    {
        $canonical = self::canonicalize($payload);

        if (is_wp_error($canonical)) {
            return $canonical;
        }

        return hash('sha256', $canonical);
    }

    /**
     * Verify a canonical payload against an expected hash.
     */
    public static function verify(string $canonical_json, string $expected_hash): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $expected_hash)) {
            return false;
        }

        return hash_equals(
            $expected_hash,
            hash('sha256', $canonical_json)
        );
    }
}
