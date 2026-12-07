<?php

namespace App\Http\Controllers\Access;

use App\Enums\AccreditationCategory;
use App\Enums\CredentialHolder;
use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Models\AccessZone;
use App\Models\Athlete;
use App\Models\Credential;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Access\Accreditation;
use App\Services\Access\CredentialSigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accreditation for one event (blueprint 06 §1–2): issue tags one by one or
 * in bulk, set the zone matrix, revoke a lost tag, and print signed tags.
 */
class AccreditationController extends Controller
{
    public function index(Event $event, Accreditation $accreditation, CredentialSigner $signer): Response
    {
        $zones = $accreditation->zones($event);

        $credentials = Credential::query()
            ->with('revoker:id,name')
            ->where('event_id', $event->id)
            ->orderByRaw('revoked_at is not null')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $athleteIds = $this->enteredAthleteIds($event);
        $athletes = Athlete::query()->with('school:id,name')->whereIn('id', $athleteIds)
            ->orderBy('last_name')->orderBy('first_name')->get()
            ->map(fn (Athlete $athlete) => [
                'id' => $athlete->id,
                'name' => $athlete->fullName(),
                'organisation' => $athlete->school->name,
            ])->values();

        $schools = Organisation::query()->whereIn('id', Entry::query()
            ->whereIn('programme_item_id', $event->programmeItems()->select('id'))
            ->where('status', EntryStatus::Entered)
            ->select('organisation_id'))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Organisation $o) => ['id' => $o->id, 'name' => $o->name])->values();

        $users = User::query()->with('roles:id,name', 'organisation:id,name')->where('is_active', true)->orderBy('name')->get()
            ->map(function (User $user) use ($accreditation) {
                $pick = $accreditation->categoryForUser($user);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'organisation' => $user->organisation?->name,
                    'category' => $pick[0]->value ?? AccreditationCategory::Staff->value,
                    'role_title' => $pick !== null ? $pick[1]->label() : null,
                ];
            })->values();

        return Inertia::render('accreditation/Index', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'starts_on' => $event->starts_on->format('Y-m-d'),
                'ends_on' => $event->ends_on->format('Y-m-d'),
            ],
            'categories' => AccreditationCategory::palette(),
            'zones' => $zones->map(fn (AccessZone $zone) => [
                'id' => $zone->id,
                'number' => $zone->number,
                'name' => $zone->name,
                'categories' => $zone->categories ?? [],
            ])->values(),
            'credentials' => $credentials->map(fn (Credential $c) => [
                'id' => $c->id,
                'uuid' => $c->uuid,
                'holder_type' => $c->holder_type->value,
                'holder_id' => $c->holder_id,
                'name' => $c->name,
                'organisation' => $c->organisation,
                'role_title' => $c->role_title,
                'category' => $c->category->value,
                'zones' => $c->zones,
                'valid_from' => $c->valid_from->format('Y-m-d'),
                'valid_to' => $c->valid_to->format('Y-m-d'),
                'printed_at' => $c->printed_at?->toIso8601String(),
                'print_count' => $c->print_count,
                'revoked_at' => $c->revoked_at?->toIso8601String(),
                'revoked_by' => $c->revoker?->name,
                'revoked_reason' => $c->revoked_reason,
            ])->values(),
            'athletes' => $athletes,
            'users' => $users,
            'schools' => $schools,
            'signing' => ['key_id' => $signer->keyId(), 'fallback' => $signer->usingFallback()],
        ]);
    }

    public function store(Request $request, Event $event, Accreditation $accreditation): RedirectResponse
    {
        $data = $this->validated($request, $event, true);
        /** @var User $user */
        $user = $request->user();

        $holder = CredentialHolder::from($data['holder_type']);
        $holderId = $holder === CredentialHolder::Guest ? null : (int) $data['holder_id'];

        if ($holder === CredentialHolder::Athlete && ! in_array($holderId, $this->enteredAthleteIds($event), true)) {
            throw ValidationException::withMessages(['holder_id' => __('This athlete is not entered at this event.')]);
        }

        $credential = $accreditation->issue($event, [
            'holder_type' => $holder,
            'holder_id' => $holderId,
            'name' => $data['name'],
            'organisation' => $data['organisation'] ?? null,
            'role_title' => $data['role_title'] ?? null,
            'category' => AccreditationCategory::from($data['category']),
            'zones' => $data['zones'] ?? [],
            'valid_from' => $data['valid_from'],
            'valid_to' => $data['valid_to'],
        ], $user);

        $this->toast(__('Tag issued to :name.', ['name' => $credential->name]));

        return back();
    }

    public function update(Request $request, Event $event, Credential $credential, Accreditation $accreditation): RedirectResponse
    {
        $this->belongs($event, $credential);
        $data = $this->validated($request, $event, false);

        $credential->fill([
            'name' => trim($data['name']),
            'organisation' => isset($data['organisation']) ? trim($data['organisation']) : null,
            'role_title' => isset($data['role_title']) ? trim($data['role_title']) : null,
            'category' => AccreditationCategory::from($data['category']),
            'zones' => $accreditation->cleanZones($event, $data['zones'] ?? []),
            'valid_from' => $data['valid_from'],
            'valid_to' => $data['valid_to'],
        ])->save();

        $this->toast($credential->printed_at !== null
            ? __('Tag updated. Print it again: the old printout still shows the old zones.')
            : __('Tag updated.'));

        return back();
    }

    public function revoke(Request $request, Event $event, Credential $credential, Accreditation $accreditation): RedirectResponse
    {
        $this->belongs($event, $credential);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:160']]);
        if ($credential->isRevoked()) {
            throw ValidationException::withMessages(['status' => __('This tag is already revoked.')]);
        }

        /** @var User $user */
        $user = $request->user();
        $accreditation->revoke($credential, $user, $data['reason'] ?? null);
        $this->toast(__(':name’s tag is revoked. Gates will refuse it.', ['name' => $credential->name]));

        return back();
    }

    public function restore(Event $event, Credential $credential, Accreditation $accreditation): RedirectResponse
    {
        $this->belongs($event, $credential);
        $accreditation->restore($credential);
        $this->toast(__(':name’s tag works again.', ['name' => $credential->name]));

        return back();
    }

    public function destroy(Event $event, Credential $credential): RedirectResponse
    {
        $this->belongs($event, $credential);
        if ($credential->printed_at !== null) {
            throw ValidationException::withMessages(['status' => __('This tag was printed, so it stays on record. Revoke it instead.')]);
        }

        $credential->delete();
        $this->toast(__('Tag deleted.'));

        return back();
    }

    /**
     * Issue tags to everyone of a kind who has none yet.
     */
    public function bulk(Request $request, Event $event, Accreditation $accreditation): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['athletes', 'staff'])],
            'organisation_id' => ['nullable', 'integer', 'exists:organisations,id'],
        ]);
        /** @var User $user */
        $user = $request->user();

        $count = $data['kind'] === 'athletes'
            ? $accreditation->issueAthletes($event, $user, isset($data['organisation_id']) ? (int) $data['organisation_id'] : null)
            : $accreditation->issueStaff($event, $user);

        $this->toast($count === 0
            ? __('Everyone already has a tag.')
            : trans_choice(':count tag issued.|:count tags issued.', $count), $count === 0 ? 'info' : 'success');

        return back();
    }

    /**
     * Save the zone matrix: names, which categories get each zone, new
     * zones and removed ones. A removed zone is taken off every tag.
     */
    public function zones(Request $request, Event $event, Accreditation $accreditation): RedirectResponse
    {
        $data = $request->validate([
            'zones' => ['required', 'array', 'min:1', 'max:9'],
            'zones.*.number' => ['required', 'integer', 'between:1,9', 'distinct'],
            'zones.*.name' => ['required', 'string', 'max:60'],
            'zones.*.categories' => ['nullable', 'array'],
            'zones.*.categories.*' => [Rule::enum(AccreditationCategory::class)],
        ]);

        $accreditation->zones($event);
        $keep = array_map(fn (array $z) => (int) $z['number'], $data['zones']);

        foreach ($data['zones'] as $zone) {
            AccessZone::query()->updateOrCreate(
                ['event_id' => $event->id, 'number' => (int) $zone['number']],
                ['name' => trim($zone['name']), 'categories' => array_values(array_unique($zone['categories'] ?? []))],
            );
        }
        AccessZone::query()->where('event_id', $event->id)->whereNotIn('number', $keep)->delete();

        Credential::query()->where('event_id', $event->id)->each(function (Credential $credential) use ($keep) {
            $zones = array_values(array_filter($credential->zones, fn ($n) => in_array((int) $n, $keep, true)));
            if ($zones !== $credential->zones) {
                $credential->forceFill(['zones' => $zones])->save();
            }
        });

        $this->toast(__('Zones saved. New tags follow the new matrix; tags already issued keep their zones.'));

        return back();
    }

    /**
     * Print sheet: the chosen tags (or every live unprinted one) with
     * their signed QR codes.
     */
    public function print(Request $request, Event $event, CredentialSigner $signer, Accreditation $accreditation): Response
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));

        $credentials = Credential::query()
            ->with('athlete:id,photo_path')
            ->where('event_id', $event->id)
            ->whereNull('revoked_at')
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->whereNull('printed_at'))
            ->orderBy('category')
            ->orderBy('organisation')
            ->orderBy('name')
            ->limit(400)
            ->get();

        $zones = $accreditation->zones($event)->mapWithKeys(fn (AccessZone $z) => [$z->number => $z->name]);

        return Inertia::render('accreditation/Print', [
            'event' => ['id' => $event->id, 'name' => $event->name],
            'venue' => config('arena.venue.name'),
            'categories' => AccreditationCategory::palette(),
            'zones' => $zones,
            'tags' => $credentials->map(fn (Credential $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'organisation' => $c->organisation,
                'role_title' => $c->role_title,
                'category' => $c->category->value,
                'zones' => $c->zones,
                'valid_from' => $c->valid_from->format('Y-m-d'),
                'valid_to' => $c->valid_to->format('Y-m-d'),
                'photo' => $c->holder_type === CredentialHolder::Athlete ? $c->athlete?->photoUrl() : null,
                'code' => $signer->sign($c),
                'short' => strtoupper(substr($c->uuid, 0, 8)),
                'printed_at' => $c->printed_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function printed(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);

        $count = 0;
        Credential::query()->where('event_id', $event->id)->whereIn('id', $data['ids'])->whereNull('revoked_at')
            ->each(function (Credential $credential) use (&$count) {
                $credential->forceFill(['printed_at' => now(), 'print_count' => $credential->print_count + 1])->save();
                $count++;
            });

        $this->toast(trans_choice(':count tag marked as printed.|:count tags marked as printed.', $count));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Event $event, bool $creating): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:120'],
            'role_title' => ['nullable', 'string', 'max:80'],
            'category' => ['required', Rule::enum(AccreditationCategory::class)],
            'zones' => ['nullable', 'array'],
            'zones.*' => ['integer', 'between:1,9'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
        ];
        if ($creating) {
            $rules['holder_type'] = ['required', Rule::enum(CredentialHolder::class)];
            $rules['holder_id'] = ['nullable', 'required_unless:holder_type,guest', 'integer'];
        }

        $data = $request->validate($rules);

        if ($creating && $data['holder_type'] === CredentialHolder::User->value && ! User::query()->whereKey($data['holder_id'])->exists()) {
            throw ValidationException::withMessages(['holder_id' => __('Choose a staff account.')]);
        }

        return $data;
    }

    private function belongs(Event $event, Credential $credential): void
    {
        abort_unless($credential->event_id === $event->id, 404);
    }

    /**
     * @return list<int>
     */
    private function enteredAthleteIds(Event $event): array
    {
        $ids = [];
        Entry::query()
            ->whereIn('programme_item_id', $event->programmeItems()->select('id'))
            ->where('status', EntryStatus::Entered)
            ->get(['athlete_id', 'members'])
            ->each(function (Entry $entry) use (&$ids) {
                if ($entry->athlete_id !== null) {
                    $ids[$entry->athlete_id] = true;
                }
                foreach ($entry->members ?? [] as $member) {
                    $ids[(int) $member] = true;
                }
            });

        return array_map('intval', array_keys($ids));
    }
}
