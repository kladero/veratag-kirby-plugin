<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

use JsonException;

final readonly class JsonBoundary
{
    /** Boundary: native JSON decoding returns untyped input. */
    public static function decode(string $input): mixed
    {
        try {
            return json_decode($input, false, 128, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $error) {
            throw new PluginFailure('veratag_invalid_json', 'Invalid JSON: ' . $error->getMessage());
        }
    }

    /** Boundary: accepts raw decoded JSON and guarantees an object. */
    public static function object(mixed $value, string $context): \stdClass
    {
        if (!$value instanceof \stdClass) {
            throw new PluginFailure('veratag_invalid_object', "$context must be a JSON object.");
        }
        return $value;
    }

    /** Boundary: reads an untyped JSON property and guarantees a nonempty string. */
    public static function string(\stdClass $value, string $key): string
    {
        if (!property_exists($value, $key) || !is_string($value->{$key}) || trim($value->{$key}) === '') {
            throw new PluginFailure('veratag_invalid_string', "The $key field must be a nonempty string.");
        }
        return $value->{$key};
    }

    /** Boundary: validates an optional untyped JSON property. */
    public static function optionalString(\stdClass $value, string $key): ?string
    {
        if (!property_exists($value, $key) || $value->{$key} === null) {
            return null;
        }
        if (!is_string($value->{$key})) {
            throw new PluginFailure('veratag_invalid_string', "The $key field must be a string or null.");
        }
        return $value->{$key};
    }

    /** Boundary: validates native arrays obtained from json_decode. */
    public static function list(\stdClass $value, string $key): array
    {
        if (!property_exists($value, $key) || !is_array($value->{$key})) {
            throw new PluginFailure('veratag_invalid_array', "The $key field must be an array.");
        }
        return $value->{$key};
    }

    /** Boundary: native untyped JSON value must be encodable without substitution. */
    public static function encode(mixed $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $error) {
            throw new PluginFailure('veratag_json_encoding_failed', 'JSON encoding failed: ' . $error->getMessage(), 500);
        }
    }
}
