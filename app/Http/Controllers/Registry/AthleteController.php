<?php

namespace App\Http\Controllers\Registry;

use App\Enums\Gender;
use App\Enums\OrganisationType;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Event;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

class AthleteController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $school = $request->integer('school') ?: null;
        $gender = Gender::tryFrom($request->string('gender')->toString());
        // Ages are reckoned for the next meet's season (on 31 December).
        $year = Event::query()->athletics()
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->orderBy('starts_on')
            ->first()?->competitionYear() ?? (int) now()->format('Y');

        $athletes = Athlete::query()
            ->with('school:id,name,short_name,primary_colour,logo_path')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('athlete_number', 'like', "%{$search}%");
            }))
            ->when($school, fn ($query) => $query->where('organisation_id', $school))
            ->when($gender, fn ($query) => $query->where('gender', $gender))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Athlete $athlete) => [
                'id' => $athlete->id,
                'athlete_number' => $athlete->athlete_number,
                'first_name' => $athlete->first_name,
                'last_name' => $athlete->last_name,
                'gender' => $athlete->gender->value,
                'gender_label' => $athlete->gender->label(),
                'dob' => $athlete->dob->toDateString(),
                'age' => $athlete->ageAtEndOf($year),
                'organisation_id' => $athlete->organisation_id,
                'school_name' => $athlete->school->short_name ?: $athlete->school->name,
                'school_colour' => $athlete->school->primary_colour,
                'has_id_number' => $athlete->getRawOriginal('id_number') !== null,
                'photo_url' => $athlete->photoUrl(),
            ]);

        return Inertia::render('registry/athletes/Index', [
            'athletes' => $athletes,
            'filters' => ['search' => $search, 'school' => $school, 'gender' => $gender?->value],
            'schools' => self::schoolOptions(),
            'genders' => Gender::options(),
            'ageYear' => $year,
            'totals' => [
                'all' => Athlete::query()->count(),
                'female' => Athlete::query()->where('gender', Gender::Female)->count(),
                'male' => Athlete::query()->where('gender', Gender::Male)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $athlete = new Athlete($this->validated($request));
        $this->storePhoto($request, $athlete);
        $athlete->save();

        $this->toast(__(':name registered as :number.', ['name' => $athlete->fullName(), 'number' => $athlete->athlete_number]));

        return back();
    }

    public function update(Request $request, Athlete $athlete): RedirectResponse
    {
        $athlete->fill($this->validated($request, $athlete));
        $this->storePhoto($request, $athlete);
        $athlete->save();

        $this->toast(__(':name saved.', ['name' => $athlete->fullName()]));

        return back();
    }

    public function destroy(Athlete $athlete): RedirectResponse
    {
        $athlete->delete();

        $this->toast(__(':name was removed.', ['name' => $athlete->fullName()]));

        return back();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function schoolOptions(): array
    {
        $options = [];

        foreach (Organisation::query()->where('type', OrganisationType::School)->orderBy('name')->get(['id', 'name', 'code']) as $school) {
            $options[] = ['value' => (string) $school->id, 'label' => $school->name.($school->code ? " ({$school->code})" : '')];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Athlete $ignore = null): array
    {
        $validator = validator($request->all(), [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'dob' => ['required', 'date', 'before:today', 'after:'.now()->subYears(30)->toDateString()],
            'organisation_id' => ['required', 'integer', Rule::exists('organisations', 'id')->where('type', OrganisationType::School->value)->whereNull('deleted_at')],
            'id_number' => ['nullable', 'string', 'max:32'],
            'photo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'organisation_id.required' => __('Choose the athlete\'s school.'),
            'dob.after' => __('Check the date of birth: this athlete would be over 30.'),
        ]);

        $validator->after(function (Validator $validator) use ($request, $ignore): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $duplicate = Athlete::findDuplicate(
                $request->string('first_name')->toString(),
                $request->string('last_name')->toString(),
                $request->string('dob')->toString(),
                $request->integer('organisation_id'),
                $ignore?->id,
            );

            if ($duplicate) {
                $validator->errors()->add('first_name', __('Already registered as :number (same name, date of birth and school).', ['number' => $duplicate->athlete_number]));
            }
        });

        $data = $validator->validate();

        // Keep the stored ID number when the form leaves it blank on edit.
        if ($ignore && blank($data['id_number'] ?? null)) {
            unset($data['id_number']);
        }

        unset($data['photo'], $data['remove_photo']);

        return $data;
    }

    private function storePhoto(Request $request, Athlete $athlete): void
    {
        $file = $request->file('photo');

        if ($file instanceof UploadedFile || $request->boolean('remove_photo')) {
            if ($athlete->photo_path) {
                Storage::disk('public')->delete($athlete->photo_path);
            }

            $athlete->photo_path = $file instanceof UploadedFile
                ? $file->store('athletes', 'public') ?: null
                : null;
        }
    }
}
