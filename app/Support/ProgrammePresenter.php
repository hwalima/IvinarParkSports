<?php

namespace App\Support;

use App\Models\AgeGroup;
use App\Models\Event;
use App\Models\ProgrammeItem;

/**
 * The shapes the programme, entries and start-list pages share.
 */
final class ProgrammePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function event(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'kind' => $event->kind->value,
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'level_label' => $event->level?->label(),
            'starts_on' => $event->starts_on->toDateString(),
            'ends_on' => $event->ends_on->toDateString(),
            'competition_year' => $event->competitionYear(),
            'entry_deadline' => $event->entry_deadline?->format('Y-m-d\TH:i'),
            'entries_locked' => $event->entriesLocked(),
            'rules' => $event->entryRules(),
        ];
    }

    /**
     * Expects discipline, ageGroup, session and space loaded, plus
     * entries_count (active) when available.
     *
     * @return array<string, mixed>
     */
    public static function item(ProgrammeItem $item): array
    {
        $discipline = $item->discipline;

        return [
            'id' => $item->id,
            'title' => $item->title(),
            'discipline_id' => $item->discipline_id,
            'discipline_code' => $discipline->code,
            'discipline_name' => $discipline->name,
            'discipline_type' => $discipline->type->value,
            'discipline_type_label' => $discipline->type->label(),
            'unit' => $discipline->type->unit(),
            'is_relay' => $item->isRelay(),
            'relay_legs' => $discipline->relay_legs,
            'age_group' => self::ageGroup($item->ageGroup),
            'event_session_id' => $item->event_session_id,
            'session_name' => $item->session?->name,
            'space_id' => $item->space_id,
            'space_name' => $item->space?->name,
            'scheduled_at' => $item->scheduled_at?->format('Y-m-d\TH:i'),
            'entry_limit_per_school' => $item->entry_limit_per_school,
            'entry_limit' => $item->entryLimit(),
            'entries_count' => (int) ($item->getAttribute('entries_count') ?? 0),
            'units_count' => (int) ($item->getAttribute('units_count') ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ageGroup(AgeGroup $group): array
    {
        return [
            'id' => $group->id,
            'code' => $group->code,
            'gender' => $group->gender->value,
            'gender_label' => $group->gender->label(),
            'label' => $group->label(),
            'dob_from' => $group->dob_from->toDateString(),
            'dob_to' => $group->dob_to->toDateString(),
        ];
    }
}
