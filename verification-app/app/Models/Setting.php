<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An app-wide setting an admin can change, such as the working days used by
 * reports. Read and written through App\Services\Settings\AppSettings.
 *
 * @property string $key
 * @property mixed $value
 * @property string|null $updated_by
 * @property CarbonImmutable|null $updated_at
 */
class Setting extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = ['key', 'value', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
