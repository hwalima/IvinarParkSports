<?php

namespace App\Http\Requests\Events;

use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\MeetLevel;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One form for every kind of event. Athletics-only fields (level) and
 * competition-only fields (entry deadline) are required or cleared by kind.
 */
class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::EventsManage->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $kind = $this->kind();

        return [
            'kind' => ['required', Rule::enum(EventKind::class)],
            'name' => ['required', 'string', 'max:255'],
            'organiser' => ['nullable', 'string', 'max:255'],
            'expected_attendance' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'venue_id' => ['required', 'integer', Rule::exists('venues', 'id')],
            'level' => [$kind?->isAthletics() ? 'required' : 'nullable', Rule::enum(MeetLevel::class)],
            'status' => [
                'required',
                Rule::enum(EventStatus::class)->only($kind?->statuses() ?? EventStatus::cases()),
            ],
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
            'level.required' => __('Choose the level of the meet.'),
            'status.enum' => __('That status does not apply to this kind of event.'),
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
            'entry_deadline.before_or_equal' => __('Entries must close before the event starts.'),
        ];
    }

    /**
     * Validated data with fields that do not apply to the kind cleared.
     *
     * @return array<string, mixed>
     */
    public function eventData(): array
    {
        $data = $this->validated();
        $kind = EventKind::from($data['kind']);

        if (! $kind->isAthletics()) {
            $data['level'] = null;
        }

        if (! $kind->usesEntries()) {
            $data['entry_deadline'] = null;
        }

        return $data;
    }

    private function kind(): ?EventKind
    {
        return EventKind::tryFrom((string) $this->input('kind'));
    }
}
