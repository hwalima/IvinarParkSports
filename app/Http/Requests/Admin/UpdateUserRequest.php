<?php

namespace App\Http\Requests\Admin;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        if ($actor === null || ! $actor->can(Permission::UsersManage->value)) {
            return false;
        }

        // Only a Super Admin may edit a Super Admin.
        return ! ($target instanceof User && $target->isSuperAdmin() && ! $actor->isSuperAdmin());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', Password::defaults(), 'confirmed'],
            'is_active' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(StoreUserRequest::assignableRoleValues($this))],
            'organisation_id' => StoreUserRequest::schoolRules($this),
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
     * Admins cannot lock themselves out by switching off their own account
     * or removing their own Super Admin role.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User $target */
                $target = $this->route('user');

                if ($target->isNot($this->user())) {
                    return;
                }

                if (! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', __('You cannot switch off your own account.'));
                }

                if ($target->isSuperAdmin() && ! in_array(Role::SuperAdmin->value, (array) $this->input('roles'), true)) {
                    $validator->errors()->add('roles', __('You cannot remove your own Super Admin role.'));
                }
            },
        ];
    }
}
