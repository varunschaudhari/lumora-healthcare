<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use App\Models\Concerns\HasEncryptedDateOfBirth;
use Carbon\CarbonImmutable;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A patient of one practice. Never merged with another patient automatically:
 * when a new verification looks like an existing patient, staff choose.
 *
 * @property string $id
 * @property string $client_id
 * @property string|null $practice_patient_id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $dob Date of birth (Y-m-d), stored encrypted.
 * @property string|null $dob_enc
 * @property string|null $dob_bidx
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read string $full_name
 */
#[Fillable(['client_id', 'practice_patient_id', 'first_name', 'last_name', 'dob', 'created_by'])]
#[Hidden(['dob_enc', 'dob_bidx'])]
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use BelongsToClient, HasEncryptedDateOfBirth, HasFactory, HasUlids;

    /**
     * @return HasMany<VerificationRecord, $this>
     */
    public function verifications(): HasMany
    {
        return $this->hasMany(VerificationRecord::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
