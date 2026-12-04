<?php

namespace App\Http\Requests\Admin;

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
