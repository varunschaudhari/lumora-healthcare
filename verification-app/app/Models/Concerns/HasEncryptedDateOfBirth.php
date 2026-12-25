<?php

namespace App\Models\Concerns;

use App\Services\Crypto\BlindIndex;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * A virtual `dob` attribute (Y-m-d string) stored encrypted in dob_enc, with
 * a keyed hash in dob_bidx so an exact date can be searched without
 * decrypting every row.
 *
 * @mixin Model
 */
trait HasEncryptedDateOfBirth
{
    /**
     * @return Attribute<string|null, string|null>
     */
    protected function dob(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): ?string => isset($attributes['dob_enc'])
                ? Crypt::decryptString($attributes['dob_enc'])
                : null,
            set: function (?string $value): array {
                $date = self::normalizeDate($value);

                return [
                    'dob_enc' => $date !== null ? Crypt::encryptString($date) : null,
                    'dob_bidx' => BlindIndex::hash('dob', $date),
                ];
            },
        );
    }

    /**
     * The blind index for a date of birth, for where('dob_bidx', ...).
     */
    public static function dobIndex(?string $date): ?string
    {
        return BlindIndex::hash('dob', self::normalizeDate($date));
    }

    private static function normalizeDate(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value)->format('Y-m-d');
    }
}
