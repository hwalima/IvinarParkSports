<?php

namespace App\Http\Controllers\Events;

use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Models\AgeGroup;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AgeGroupController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->kind->usesAgeGroups(), 404);

        $event->ageGroups()->create($this->validated($request, $event));

        $this->toast(__('Age group added.'));

        return back();
    }

    public function update(Request $request, Event $event, AgeGroup $ageGroup): RedirectResponse
    {
        $ageGroup->update($this->validated($request, $event, $ageGroup));

        $this->toast(__('Age group saved.'));

        return back();
    }

    public function destroy(Event $event, AgeGroup $ageGroup): RedirectResponse
    {
        $ageGroup->delete();

        $this->toast(__('Age group removed.'));

        return back();
    }

    /**
     * Quick start: U14, U17 and U20 for girls and boys, reckoned on age at
     * 31 December of the event year. Existing groups are left untouched.
     * These are a starting point only — confirm them against NASH's rules.
     */
    public function standard(Event $event): RedirectResponse
    {
        abort_unless($event->kind->usesAgeGroups(), 404);

        $year = $event->competitionYear();

        // code => [oldest age, youngest age] on 31 December
        $bands = ['U14' => [13, 10], 'U17' => [16, 14], 'U20' => [19, 17]];
        $created = 0;

        foreach (array_keys($bands) as $sort => $code) {
            [$oldest, $youngest] = $bands[$code];

            foreach (Gender::cases() as $gender) {
                $group = $event->ageGroups()->firstOrCreate(
                    ['code' => $code, 'gender' => $gender],
                    [
                        'dob_from' => Carbon::create($year - $oldest, 1, 1),
                        'dob_to' => Carbon::create($year - $youngest, 12, 31),
                        'sort' => $sort * 10,
                    ],
                );

                $created += $group->wasRecentlyCreated ? 1 : 0;
            }
        }

        $this->toast($created > 0
            ? __('Added :count standard age groups. Check the dates against NASH\'s rules.', ['count' => $created])
            : __('The standard age groups were already there.'), $created > 0 ? 'success' : 'info');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Event $event, ?AgeGroup $ignore = null): array
    {
        $validator = validator($request->all(), [
            'code' => [
                'required', 'string', 'max:16',
                Rule::unique('age_groups')
                    ->where(fn ($query) => $query->where('event_id', $event->id)->where('gender', $request->input('gender')))
                    ->ignore($ignore?->id),
            ],
            'gender' => ['required', Rule::enum(Gender::class)],
            'dob_from' => ['required', 'date'],
            'dob_to' => ['required', 'date', 'after_or_equal:dob_from'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'code.unique' => __('This event already has that age group for that gender.'),
        ]);

        // Two groups of the same gender must not share a birth date.
        $validator->after(function (Validator $validator) use ($request, $event, $ignore): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $overlap = $event->ageGroups()
                ->where('gender', $request->input('gender'))
                ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
                ->whereDate('dob_from', '<=', $request->input('dob_to'))
                ->whereDate('dob_to', '>=', $request->input('dob_from'))
                ->first();

            if ($overlap) {
                $validator->errors()->add('dob_from', __('These dates overlap :group.', ['group' => $overlap->label()]));
            }
        });

        $data = $validator->validate();
        $data['code'] = strtoupper($data['code']);
        $data['sort'] ??= 0;

        return $data;
    }
}
