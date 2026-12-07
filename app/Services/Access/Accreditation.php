<?php

namespace App\Services\Access;

use App\Enums\AccreditationCategory;
use App\Enums\CredentialHolder;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\AccessZone;
use App\Models\Athlete;
use App\Models\Credential;
use App\Models\Entry;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Issues and withdraws accreditation tags (blueprint 06 §1).
 *
 * One live tag per athlete or staff account per event: a lost tag is
 * revoked and a new one issued, so the old QR stops opening gates.
 */
class Accreditation
{
    /**
     * The event's zone matrix, made from the defaults the first time.
     *
     * @return Collection<int, AccessZone>
     */
    public function zones(Event $event): Collection
    {
        $zones = AccessZone::query()->where('event_id', $event->id)->orderBy('number')->get();
        if ($zones->isNotEmpty()) {
            return $zones;
        }

        DB::transaction(function () use ($event) {
            foreach (AccessZone::defaults() as $zone) {
                AccessZone::query()->firstOrCreate(
                    ['event_id' => $event->id, 'number' => $zone['number']],
                    ['name' => $zone['name'], 'categories' => $zone['categories']],
                );
            }
        });

        return AccessZone::query()->where('event_id', $event->id)->orderBy('number')->get();
    }

    /**
     * Zone numbers a category gets by default at this event.
     *
     * @return list<int>
     */
    public function zonesFor(Event $event, AccreditationCategory $category): array
    {
        $numbers = $this->zones($event)
            ->filter(fn (AccessZone $zone) => in_array($category->value, $zone->categories ?? [], true))
            ->map(fn (AccessZone $zone) => $zone->number)
            ->values()
            ->all();

        return array_values($numbers);
    }

    /**
     * Issue one tag.
     *
     * @param  array{holder_type: CredentialHolder, holder_id?: int|null, name: string, organisation?: string|null, role_title?: string|null, category: AccreditationCategory, zones?: list<int>|null, valid_from?: string|null, valid_to?: string|null}  $data
     */
    public function issue(Event $event, array $data, User $by): Credential
    {
        $holderId = $data['holder_type'] === CredentialHolder::Guest ? null : ($data['holder_id'] ?? null);

        if ($holderId !== null && $this->liveFor($event, $data['holder_type'], $holderId) !== null) {
            throw ValidationException::withMessages(['holder_id' => __('This person already has a live tag for this event. Revoke it first to issue a replacement.')]);
        }

        $zones = $data['zones'] ?? null;

        return Credential::query()->create([
            'uuid' => (string) Str::uuid(),
            'event_id' => $event->id,
            'holder_type' => $data['holder_type'],
            'holder_id' => $holderId,
            'name' => trim($data['name']),
            'organisation' => isset($data['organisation']) ? trim($data['organisation']) : null,
            'role_title' => isset($data['role_title']) ? trim($data['role_title']) : null,
            'category' => $data['category'],
            'zones' => $this->cleanZones($event, $zones ?? $this->zonesFor($event, $data['category'])),
            'valid_from' => $data['valid_from'] ?? $event->starts_on->format('Y-m-d'),
            'valid_to' => $data['valid_to'] ?? $event->ends_on->format('Y-m-d'),
            'issued_by' => $by->id,
        ]);
    }

    /**
     * A tag for every athlete entered at the event who has none yet,
     * relay runners included. Optionally for one school only.
     */
    public function issueAthletes(Event $event, User $by, ?int $organisationId = null): int
    {
        $entries = Entry::query()
            ->whereIn('programme_item_id', $event->programmeItems()->select('id'))
            ->where('status', EntryStatus::Entered)
            ->when($organisationId !== null, fn ($q) => $q->where('organisation_id', $organisationId))
            ->get(['athlete_id', 'members']);

        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->athlete_id !== null) {
                $ids[$entry->athlete_id] = true;
            }
            foreach ($entry->members ?? [] as $member) {
                $ids[(int) $member] = true;
            }
        }

        $have = $this->liveHolderIds($event, CredentialHolder::Athlete);
        $missing = array_diff(array_keys($ids), $have);
        if ($missing === []) {
            return 0;
        }

        $zones = $this->zonesFor($event, AccreditationCategory::Athlete);
        $count = 0;

        DB::transaction(function () use ($event, $by, $missing, $zones, &$count) {
            Athlete::query()->with('school:id,name,short_name')->whereIn('id', $missing)
                ->orderBy('last_name')->orderBy('first_name')
                ->each(function (Athlete $athlete) use ($event, $by, $zones, &$count) {
                    $this->issue($event, [
                        'holder_type' => CredentialHolder::Athlete,
                        'holder_id' => $athlete->id,
                        'name' => $athlete->fullName(),
                        'organisation' => $athlete->school->name,
                        'role_title' => null,
                        'category' => AccreditationCategory::Athlete,
                        'zones' => $zones,
                    ], $by);
                    $count++;
                });
        });

        return $count;
    }

    /**
     * A tag for every active staff account that has none yet. Team managers
     * only when their school has athletes entered.
     */
    public function issueStaff(Event $event, User $by): int
    {
        $schools = Entry::query()
            ->whereIn('programme_item_id', $event->programmeItems()->select('id'))
            ->where('status', EntryStatus::Entered)
            ->distinct()
            ->pluck('organisation_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $have = $this->liveHolderIds($event, CredentialHolder::User);
        $count = 0;

        DB::transaction(function () use ($event, $by, $schools, $have, &$count) {
            User::query()->with('roles:id,name', 'organisation:id,name')
                ->where('is_active', true)
                ->whereNotIn('id', $have)
                ->orderBy('name')
                ->each(function (User $user) use ($event, $by, $schools, &$count) {
                    $pick = $this->categoryForUser($user);
                    if ($pick === null) {
                        return;
                    }
                    [$category, $role] = $pick;
                    if ($category === AccreditationCategory::TeamOfficial && ! in_array((int) $user->organisation_id, $schools, true)) {
                        return;
                    }

                    $this->issue($event, [
                        'holder_type' => CredentialHolder::User,
                        'holder_id' => $user->id,
                        'name' => $user->name,
                        'organisation' => $user->organisation?->name,
                        'role_title' => $role->label(),
                        'category' => $category,
                    ], $by);
                    $count++;
                });
        });

        return $count;
    }

    /**
     * The tag category for a set of staff roles, and the role that decided
     * it (printed as the title). Technical beats team beats staff beats VIP.
     *
     * @param  list<Role>  $roles
     * @return array{0: AccreditationCategory, 1: Role}|null
     */
    public function categoryForRoles(array $roles): ?array
    {
        $best = null;
        $rank = fn (AccreditationCategory $c): int => match ($c) {
            AccreditationCategory::TechnicalOfficial => 4,
            AccreditationCategory::TeamOfficial => 3,
            AccreditationCategory::Staff => 2,
            default => 1,
        };

        foreach ($roles as $role) {
            $category = self::categoryForRole($role);
            if ($category !== null && ($best === null || $rank($category) > $rank($best[0]))) {
                $best = [$category, $role];
            }
        }

        return $best;
    }

    /**
     * @return array{0: AccreditationCategory, 1: Role}|null
     */
    public function categoryForUser(User $user): ?array
    {
        $roles = [];
        foreach ($user->getRoleNames() as $name) {
            $role = Role::tryFrom((string) $name);
            if ($role !== null) {
                $roles[] = $role;
            }
        }

        return $this->categoryForRoles($roles);
    }

    public static function categoryForRole(Role $role): ?AccreditationCategory
    {
        return match ($role) {
            Role::SuperAdmin => null,
            Role::TeamManager => AccreditationCategory::TeamOfficial,
            Role::TechnicalDelegate, Role::TrackReferee, Role::FieldReferee, Role::FieldJudge, Role::Starter,
            Role::Timekeeper, Role::PhotoFinishJudge, Role::CallRoomSteward, Role::JuryOfAppeal => AccreditationCategory::TechnicalOfficial,
            Role::MeetDirector, Role::VenueManager, Role::Announcer, Role::CameraOperator, Role::ProductionOperator,
            Role::ReplayOperator, Role::GateSteward => AccreditationCategory::Staff,
            Role::Sponsor => AccreditationCategory::Vip,
        };
    }

    public function revoke(Credential $credential, User $by, ?string $reason): void
    {
        $credential->forceFill([
            'revoked_at' => now(),
            'revoked_by' => $by->id,
            'revoked_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
        ])->save();
    }

    public function restore(Credential $credential): void
    {
        if ($credential->holder_id !== null) {
            $live = $this->liveFor($credential->event, $credential->holder_type, $credential->holder_id);
            if ($live !== null && $live->id !== $credential->id) {
                throw ValidationException::withMessages(['status' => __('A replacement tag was issued since. Revoke that one first.')]);
            }
        }

        $credential->forceFill(['revoked_at' => null, 'revoked_by' => null, 'revoked_reason' => null])->save();
    }

    /**
     * Keep only zone numbers that exist at this event, sorted.
     *
     * @param  array<int, int|string>  $zones
     * @return list<int>
     */
    public function cleanZones(Event $event, array $zones): array
    {
        $known = $this->zones($event)->pluck('number')->map(fn ($n) => (int) $n)->all();
        $clean = array_values(array_unique(array_filter(array_map('intval', $zones), fn (int $n) => in_array($n, $known, true))));
        sort($clean);

        return $clean;
    }

    public function liveFor(Event $event, CredentialHolder $type, int $holderId): ?Credential
    {
        return Credential::query()
            ->where('event_id', $event->id)
            ->where('holder_type', $type)
            ->where('holder_id', $holderId)
            ->whereNull('revoked_at')
            ->first();
    }

    /**
     * @return list<int>
     */
    private function liveHolderIds(Event $event, CredentialHolder $type): array
    {
        return array_values(Credential::query()
            ->where('event_id', $event->id)
            ->where('holder_type', $type)
            ->whereNull('revoked_at')
            ->whereNotNull('holder_id')
            ->pluck('holder_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }
}
