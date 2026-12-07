<?php

namespace App\Http\Controllers\Setup;

use App\Enums\DisciplineType;
use App\Enums\SpaceType;
use App\Http\Controllers\Controller;
use App\Models\Discipline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catalogue of athletics disciplines a meet can offer (blueprint 05 §1).
 */
class DisciplineController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('setup/Disciplines', [
            'disciplines' => Discipline::query()->orderBy('sort')->orderBy('code')->get()
                ->map(fn (Discipline $discipline) => [
                    'id' => $discipline->id,
                    'code' => $discipline->code,
                    'name' => $discipline->name,
                    'type' => $discipline->type->value,
                    'type_label' => $discipline->type->label(),
                    'unit' => $discipline->type->unit(),
                    'space_type' => $discipline->space_type?->value,
                    'space_label' => $discipline->space_type?->label(),
                    'wind_required' => $discipline->wind_required,
                    'relay_legs' => $discipline->relay_legs,
                    'sort' => $discipline->sort,
                    'is_active' => $discipline->is_active,
                ]),
            'types' => DisciplineType::options(),
            'spaceTypes' => collect(SpaceType::cases())
                ->filter(fn (SpaceType $type) => $type->isAthletics())
                ->map(fn (SpaceType $type) => ['value' => $type->value, 'label' => $type->label()])
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Discipline::query()->create($this->validated($request));

        $this->toast(__('Discipline added to the catalogue.'));

        return back();
    }

    public function update(Request $request, Discipline $discipline): RedirectResponse
    {
        $discipline->update($this->validated($request, $discipline));

        $this->toast(__('Discipline saved.'));

        return back();
    }

    public function destroy(Discipline $discipline): RedirectResponse
    {
        $discipline->delete();

        $this->toast(__(':code removed from the catalogue.', ['code' => $discipline->code]));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Discipline $ignore = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16', 'regex:/^[A-Za-z0-9x.]+$/', Rule::unique('disciplines')->ignore($ignore?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(DisciplineType::class)],
            'space_type' => ['nullable', Rule::enum(SpaceType::class)],
            'wind_required' => ['required', 'boolean'],
            'relay_legs' => ['nullable', 'required_if:type,relay', 'integer', 'between:2,8'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ], [
            'code.regex' => __('Use letters, numbers, "x" and "." only (for example 4x100m).'),
        ]);

        if ($data['type'] !== DisciplineType::Relay->value) {
            $data['relay_legs'] = null;
        }

        $data['sort'] ??= 0;

        return $data;
    }
}
