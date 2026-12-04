<?php

namespace App\Http\Controllers\Registry;

use App\Enums\OrganisationType;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schools and the regions above them: province → district → cluster → school.
 */
class OrganisationController extends Controller
{
    public function index(Request $request): Response
    {
        $type = OrganisationType::tryFrom($request->string('type')->toString()) ?? OrganisationType::School;
        $search = $request->string('search')->trim()->toString();
        $parent = $request->integer('parent') ?: null;

        $organisations = Organisation::query()
            ->where('type', $type)
            ->with('parent:id,name,type')
            ->withCount(['athletes', 'children'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('short_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->when($parent, fn ($query) => $query->where('parent_id', $parent))
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (Organisation $organisation) => $this->present($organisation));

        $counts = Organisation::query()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return Inertia::render('registry/Organisations', [
            'organisations' => $organisations,
            'type' => $type->value,
            'filters' => ['search' => $search, 'parent' => $parent],
            'counts' => (object) $counts->all(),
            'types' => OrganisationType::options(),
            'parents' => $this->parentOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $organisation = new Organisation($data);
        $this->storeLogo($request, $organisation);
        $organisation->save();

        $this->toast(__(':name added.', ['name' => $organisation->name]));

        return back();
    }

    public function update(Request $request, Organisation $organisation): RedirectResponse
    {
        $data = $this->validated($request, $organisation);

        $organisation->fill($data);
        $this->storeLogo($request, $organisation);
        $organisation->save();

        $this->toast(__(':name saved.', ['name' => $organisation->name]));

        return back();
    }

    public function destroy(Organisation $organisation): RedirectResponse
    {
        if ($organisation->athletes()->exists()) {
            throw ValidationException::withMessages([
                'organisation' => __(':name still has athletes. Move or delete them first.', ['name' => $organisation->name]),
            ]);
        }

        if ($organisation->children()->exists()) {
            throw ValidationException::withMessages([
                'organisation' => __(':name still has schools or regions under it.', ['name' => $organisation->name]),
            ]);
        }

        $organisation->delete();

        $this->toast(__(':name was deleted.', ['name' => $organisation->name]));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Organisation $organisation): array
    {
        return [
            'id' => $organisation->id,
            'type' => $organisation->type->value,
            'name' => $organisation->name,
            'short_name' => $organisation->short_name,
            'code' => $organisation->code,
            'parent_id' => $organisation->parent_id,
            'parent_name' => $organisation->parent?->name,
            'primary_colour' => $organisation->primary_colour,
            'secondary_colour' => $organisation->secondary_colour,
            'logo_url' => $organisation->logoUrl(),
            'contact_name' => $organisation->contact_name,
            'contact_phone' => $organisation->contact_phone,
            'contact_email' => $organisation->contact_email,
            'athletes_count' => $organisation->athletes_count ?? 0,
            'children_count' => $organisation->children_count ?? 0,
        ];
    }

    /**
     * Every possible parent, grouped by type, for the parent picker.
     *
     * @return list<array{value: string, label: string, type: string}>
     */
    private function parentOptions(): array
    {
        $options = [];

        $parents = Organisation::query()
            ->whereIn('type', [OrganisationType::Province, OrganisationType::District, OrganisationType::Cluster])
            ->orderBy('name')
            ->get(['id', 'name', 'type']);

        foreach ($parents as $parent) {
            $options[] = ['value' => (string) $parent->id, 'label' => $parent->name, 'type' => $parent->type->value];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Organisation $ignore = null): array
    {
        $type = OrganisationType::tryFrom($request->string('type')->toString());
        $allowedParents = $type ? array_map(fn (OrganisationType $t) => $t->value, $type->allowedParents()) : [];

        $data = $request->validate([
            'type' => ['required', Rule::enum(OrganisationType::class)],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:32'],
            'code' => ['nullable', 'string', 'max:16', 'alpha_dash', Rule::unique('organisations')->ignore($ignore?->id)],
            'parent_id' => [
                $allowedParents === [] ? 'prohibited' : 'required',
                'nullable',
                'integer',
                Rule::exists('organisations', 'id')->whereIn('type', $allowedParents)->whereNull('deleted_at'),
                Rule::notIn(array_filter([$ignore?->id])),
            ],
            'primary_colour' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_colour' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'parent_id.required' => __('Choose where this :type belongs.', ['type' => $type?->label() ?? 'organisation']),
            'parent_id.exists' => __('That is not a valid parent for this type.'),
            'parent_id.prohibited' => __('A province has no parent.'),
        ]);

        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }

        unset($data['logo'], $data['remove_logo']);

        return $data;
    }

    private function storeLogo(Request $request, Organisation $organisation): void
    {
        $file = $request->file('logo');

        if ($file instanceof UploadedFile || $request->boolean('remove_logo')) {
            if ($organisation->logo_path) {
                Storage::disk('public')->delete($organisation->logo_path);
            }

            $organisation->logo_path = $file instanceof UploadedFile
                ? $file->store('logos', 'public') ?: null
                : null;
        }
    }
}
