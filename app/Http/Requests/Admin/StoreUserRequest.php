<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrganisationType;
use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UsersManage->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(self::assignableRoleValues($this))],
            'organisation_id' => self::schoolRules($this),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['organisation_id.required' => __('A Team Manager must be linked to their school.')];
    }

    /**
     * The school a Team Manager enters athletes for (blueprint 05 §3).
     *
     * @return list<mixed>
     */
    public static function schoolRules(FormRequest $request): array
    {
        return [
            Rule::requiredIf(fn () => in_array(Role::TeamManager->value, (array) $request->input('roles'), true)),
            'nullable',
            'integer',
            Rule::exists('organisations', 'id')->where('type', OrganisationType::School->value)->whereNull('deleted_at'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function assignableRoleValues(FormRequest $request): array
    {
        $isSuperAdmin = $request->user()?->isSuperAdmin() ?? false;

        $values = [];

        foreach (Role::cases() as $role) {
            if ($role === Role::SuperAdmin && ! $isSuperAdmin) {
                continue;
            }

            $values[] = $role->value;
        }

        return $values;
    }
}
