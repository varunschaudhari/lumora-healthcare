<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use App\Models\Concerns\HasEncryptedDateOfBirth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * The policy holder for a verification. One subscriber can cover several
 * patients. Rows are reused only on an exact name and date-of-birth match,
 * and never edited in place: a change on the form points the verification
 * at another subscriber row.
 *
 * @property string $id
 * @property string $client_id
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
#[Fillable(['client_id', 'first_name', 'last_name', 'dob', 'created_by'])]
#[Hidden(['dob_enc', 'dob_bidx'])]
class Subscriber extends Model
{
    use BelongsToClient, HasEncryptedDateOfBirth, HasUlids;

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
