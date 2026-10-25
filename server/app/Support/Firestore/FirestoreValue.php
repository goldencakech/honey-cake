<?php

namespace App\Support\Firestore;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use stdClass;

/**
 * Konversi nilai PHP <-> format Value pada Firestore REST API.
 *
 * - array list      -> arrayValue
 * - array asosiatif -> mapValue (gunakan stdClass / (object) [] untuk map kosong)
 * - DateTime        -> timestampValue (disimpan UTC)
 * - DocumentRef     -> referenceValue
 */
class FirestoreValue
{
    public static function encode(mixed $value): array
    {
        return match (true) {
            $value === null => ['nullValue' => null],
            is_bool($value) => ['booleanValue' => $value],
            is_int($value) => ['integerValue' => (string) $value],
            is_float($value) => ['doubleValue' => $value],
            is_string($value) => ['stringValue' => $value],
            $value instanceof DateTimeInterface => ['timestampValue' => self::formatTimestamp($value)],
            $value instanceof DocumentRef => ['referenceValue' => $value->name],
            $value instanceof stdClass => ['mapValue' => ['fields' => self::encodeFields((array) $value)]],
            is_array($value) && array_is_list($value) => [
                'arrayValue' => $value === [] ? new stdClass : ['values' => array_map(self::encode(...), $value)],
            ],
            is_array($value) => ['mapValue' => ['fields' => self::encodeFields($value)]],
            default => throw new InvalidArgumentException('Tipe nilai tidak didukung Firestore: '.get_debug_type($value)),
        };
    }

    /** @return array<string, array>|stdClass */
    public static function encodeFields(array $data): array|stdClass
    {
        if ($data === []) {
            return new stdClass;
        }

        $fields = [];
        foreach ($data as $key => $value) {
            $fields[(string) $key] = self::encode($value);
        }

        return $fields;
    }

    public static function decode(array $value): mixed
    {
        $type = array_key_first($value);
        $raw = $value[$type];

        return match ($type) {
            'nullValue' => null,
            'booleanValue' => (bool) $raw,
            'integerValue' => (int) $raw,
            'doubleValue' => (float) $raw,
            'stringValue' => (string) $raw,
            'timestampValue' => CarbonImmutable::parse($raw)->setTimezone(config('app.timezone')),
            'referenceValue' => $raw,
            'arrayValue' => array_map(self::decode(...), $raw['values'] ?? []),
            'mapValue' => self::decodeFields($raw['fields'] ?? []),
            'bytesValue' => base64_decode($raw),
            'geoPointValue' => $raw,
            default => throw new InvalidArgumentException("Tipe Firestore tidak dikenal: {$type}"),
        };
    }

    public static function decodeFields(array $fields): array
    {
        $data = [];
        foreach ($fields as $key => $value) {
            $data[$key] = self::decode($value);
        }

        return $data;
    }

    public static function formatTimestamp(DateTimeInterface $value): string
    {
        return CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    /** Field path aman, misal itemCounts.`9abc` untuk segmen yang bukan identifier sederhana. */
    public static function fieldPath(string ...$segments): string
    {
        return implode('.', array_map(function (string $segment) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/', $segment)) {
                return $segment;
            }

            return '`'.str_replace(['\\', '`'], ['\\\\', '\\`'], $segment).'`';
        }, $segments));
    }
}
