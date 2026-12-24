<?php

namespace App\Http\Requests\Admin;

use App\Models\Client;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Inviting a staff member (POST) or changing one (PUT).
 */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $inviting = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => $inviting
                ? ['required', 'string', 'email:strict', 'max:190', Rule::unique(User::class, 'email')]
                : ['prohibited'],
            'role' => ['required', Rule::in(['admin', 'employee'])],
            'practices' => ['array'],
            'practices.*.client_id' => ['required', 'string', 'distinct', Rule::exists(Client::class, 'id')],
            'practices.*.can_edit_completed' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('Someone with this email address already has an account.'),
            'email.prohibited' => __('Email addresses can’t be changed. Invite the person again with the new address.'),
        ];
    }
}
