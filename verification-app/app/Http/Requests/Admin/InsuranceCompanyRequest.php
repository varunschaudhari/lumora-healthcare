<?php

namespace App\Http\Requests\Admin;

use App\Models\InsuranceCompany;
use App\Models\InsuranceCompanyAlias;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/**
 * Creating or editing an insurance company and its other names (aliases).
 */
class InsuranceCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Aliases come from a text box, one per line.
        $aliases = Collection::make(preg_split('/\R/', (string) $this->input('aliases_text', '')) ?: [])
            ->map(fn (string $alias) => trim($alias))
            ->filter()
            ->unique(fn (string $alias) => InsuranceCompany::normalize($alias))
            ->values()
            ->all();

        $this->merge(['aliases' => $aliases]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var InsuranceCompany|null $company */
        $company = $this->route('insuranceCompany');

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($company): void {
                $normalized = InsuranceCompany::normalize((string) $value);

                $nameTaken = InsuranceCompany::query()
                    ->where('normalized_name', $normalized)
                    ->when($company, fn ($q) => $q->whereKeyNot($company->id))
                    ->exists();
                $aliasTaken = InsuranceCompanyAlias::query()
                    ->where('normalized_alias', $normalized)
                    ->when($company, fn ($q) => $q->where('insurance_company_id', '!=', $company->id))
                    ->exists();

                if ($nameTaken || $aliasTaken) {
                    $fail(__('An insurance company with this name (or alias) already exists.'));
                }
            }],
            'default_payer_id' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'url:https', 'max:190'],
            'claims_address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'aliases' => ['array', 'max:50'],
            'aliases.*' => ['string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($company): void {
                $normalized = InsuranceCompany::normalize((string) $value);

                if ($normalized === InsuranceCompany::normalize((string) $this->input('name'))) {
                    return;
                }

                $clash = InsuranceCompanyAlias::query()
                    ->where('normalized_alias', $normalized)
                    ->when($company, fn ($q) => $q->where('insurance_company_id', '!=', $company->id))
                    ->exists()
                    || InsuranceCompany::query()
                        ->where('normalized_name', $normalized)
                        ->when($company, fn ($q) => $q->whereKeyNot($company->id))
                        ->exists();

                if ($clash) {
                    $fail(__('“:alias” is already used by another insurance company.', ['alias' => $value]));
                }
            }],
        ];
    }
}
