<?php

namespace App\Http\Requests\Setup;

use App\Enums\MeetLevel;
use App\Enums\MeetStatus;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::MeetsManage->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'venue_id' => ['required', 'integer', Rule::exists('venues', 'id')],
            'level' => ['required', Rule::enum(MeetLevel::class)],
            'status' => ['required', Rule::enum(MeetStatus::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'entry_deadline' => ['nullable', 'date', 'before_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
            'entry_deadline.before_or_equal' => __('Entries must close before the meet starts.'),
        ];
    }
}
