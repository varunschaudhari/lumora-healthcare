<?php

namespace App\Http\Requests\Admin;

use App\Models\Client;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creating or editing a dental practice (client).
 */
class PracticeRequest extends FormRequest
{
    /**
     * US timezones a practice can be in.
     */
    public const TIMEZONES = [
        'America/New_York', 'America/Chicago', 'America/Denver', 'America/Phoenix',
        'America/Los_Angeles', 'America/Anchorage', 'Pacific/Honolulu',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::upper(trim((string) $this->input('code'))),
            'state' => $this->filled('state') ? Str::upper(trim((string) $this->input('state'))) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Client|null $client */
        $client = $this->route('client');

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9]{1,9}$/', Rule::unique(Client::class, 'code')->ignore($client?->id)],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'email:strict', 'max:190'],
            'address_line1' => ['nullable', 'string', 'max:190'],
            'address_line2' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'zip' => ['nullable', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'timezone' => ['required', Rule::in(self::TIMEZONES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('Use 2–10 letters or digits, starting with a letter, e.g. NS.'),
            'code.unique' => __('Another practice already uses this code.'),
            'state.regex' => __('Use the two-letter state code, e.g. TX.'),
            'zip.regex' => __('Use a 5-digit ZIP code, or ZIP+4.'),
        ];
    }
}
