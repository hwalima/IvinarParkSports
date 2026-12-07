<?php

namespace App\Services\Entries;

use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\ProgrammeItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Who may change entries, and which entries are allowed (blueprint 05 §3):
 * age eligibility, entries per school per item, events per athlete.
 */
class EntryRules
{
    public function managesAll(User $user): bool
    {
        return $user->can('entries.manage');
    }

    /**
     * The school this user is limited to, or null for "every school".
     */
    public function schoolScope(User $user): ?int
    {
        if ($this->managesAll($user)) {
            return null;
        }

        if ($user->organisation_id === null) {
            throw new AuthorizationException(__('Your account is not linked to a school yet. Ask the Meet Director to link it.'));
        }

        return $user->organisation_id;
    }

    /**
     * Checks the user may change entries for this school right now and says
     * whether the change counts as late.
     */
    public function authorise(User $user, Event $event, int $schoolId): bool
    {
        $scope = $this->schoolScope($user);

        if ($scope !== null && $scope !== $schoolId) {
            throw new AuthorizationException(__('You can only enter athletes from your own school.'));
        }

        if (! $event->entriesLocked()) {
            return false;
        }

        if ($scope !== null) {
            throw ValidationException::withMessages([
                'entries' => __('Entries are closed. Ask the Technical Delegate for a late change.'),
            ]);
        }

        return true;
    }

    /**
     * Why this athlete cannot enter this item, or null when they can.
     */
    public function problem(ProgrammeItem $item, Athlete $athlete, ?Entry $ignore = null, bool $checkAthleteLimit = true): ?string
    {
        $item->loadMissing('ageGroup', 'discipline', 'event');
        $group = $item->ageGroup;
        $name = $athlete->fullName();

        if ($item->isRelay()) {
            return __('Relays take school teams, not single athletes.');
        }

        if ($athlete->gender !== $group->gender) {
            return __(':name is not in :group.', ['name' => $name, 'group' => $group->gender->label()]);
        }

        if ($athlete->dob->lt($group->dob_from) || $athlete->dob->gt($group->dob_to)) {
            return __(':name (born :dob) is not eligible for :group.', [
                'name' => $name, 'dob' => $athlete->dob->format('j M Y'), 'group' => $group->label(),
            ]);
        }

        $already = $item->entries()->where('athlete_id', $athlete->id)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->exists();

        if ($already) {
            return __(':name is already entered.', ['name' => $name]);
        }

        $limit = $item->entryLimit();
        $schoolCount = $item->entries()->active()
            ->where('organisation_id', $athlete->organisation_id)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->count();

        if ($schoolCount >= $limit) {
            return trans_choice('{1} :school already has :count entry here (limit :limit).|[2,*] :school already has :count entries here (limit :limit).', $schoolCount, [
                'school' => $athlete->school->short_name ?? $athlete->school->name, 'limit' => $limit,
            ]);
        }

        if (! $checkAthleteLimit) {
            return null;
        }

        $maxItems = $item->event->entryRules()['items_per_athlete'];
        $athleteCount = Entry::query()->active()
            ->where('athlete_id', $athlete->id)
            ->whereHas('programmeItem', fn ($query) => $query->where('event_id', $item->event_id))
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->count();

        if ($athleteCount >= $maxItems) {
            return __(':name is already in :count events (limit :limit).', ['name' => $name, 'count' => $athleteCount, 'limit' => $maxItems]);
        }

        return null;
    }

    /**
     * Relay teams: one school may enter up to the item's limit of teams, and
     * members must be eligible athletes from that school.
     *
     * @param  list<int>  $memberIds
     */
    public function relayProblem(ProgrammeItem $item, int $schoolId, array $memberIds, ?Entry $ignore = null): ?string
    {
        $item->loadMissing('ageGroup', 'discipline', 'event');

        $teams = $item->entries()->active()->where('organisation_id', $schoolId)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->count();

        if ($teams >= $item->entryLimit()) {
            return __('This school already has :count team(s) here (limit :limit).', ['count' => $teams, 'limit' => $item->entryLimit()]);
        }

        $maxMembers = ($item->discipline->relay_legs ?? 4) + $item->event->entryRules()['relay_reserves'];

        if (count($memberIds) > $maxMembers) {
            return __('A squad can have at most :max athletes.', ['max' => $maxMembers]);
        }

        $group = $item->ageGroup;
        $members = Athlete::query()->whereKey($memberIds)->get();

        foreach ($members as $athlete) {
            if ($athlete->organisation_id !== $schoolId) {
                return __(':name is not from this school.', ['name' => $athlete->fullName()]);
            }

            if ($athlete->gender !== $group->gender || $athlete->dob->lt($group->dob_from) || $athlete->dob->gt($group->dob_to)) {
                return __(':name is not eligible for :group.', ['name' => $athlete->fullName(), 'group' => $group->label()]);
            }
        }

        return null;
    }
}
