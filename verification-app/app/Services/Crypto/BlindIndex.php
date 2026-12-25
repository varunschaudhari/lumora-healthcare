<?php

namespace App\Services\Crypto;

use RuntimeException;

/**
 * Keyed hashes for encrypted fields that must be searchable by exact value
 * (date of birth, member ID). The stored hash can't be reversed without
 * BLIND_INDEX_KEY, which is kept apart from APP_KEY.
 */
final class BlindIndex
{
    /**
     * @param  'dob'|'member_id'|'import_patient'  $field
     */
    public static function hash(string $field, ?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash_hmac('sha256', $field.'|'.self::normalize($field, $value), self::key());
    }

    /**
     * "demo-1234 5678" and "DEMO12345678" are the same member ID.
     */
    public static function normalize(string $field, string $value): string
    {
        return match ($field) {
            'member_id' => strtoupper((string) preg_replace('/[\s\-]+/', '', $value)),
            default => trim($value),
        };
    }

    private static function key(): string
    {
        $key = (string) config('lumora.blind_index_key');

        if (strlen($key) < 32) {
            throw new RuntimeException('BLIND_INDEX_KEY is missing or too short. See .env.example.');
        }

        return $key;
    }
}
