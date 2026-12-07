<?php

namespace App\Enums;

/**
 * What sort of event this is (blueprint 01 §2). The shared platform (dates,
 * spaces, gates, screens, audit) works for every kind; modules switch on by
 * kind, e.g. athletics meets get age groups, entries and results.
 */
enum EventKind: string
{
    use HasOptions;

    case AthleticsMeet = 'athletics_meet';
    case FootballTournament = 'football_tournament';
    case VenueHire = 'venue_hire';
    case TicketedShow = 'ticketed_show';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::AthleticsMeet => 'Athletics meet',
            self::FootballTournament => 'Football tournament',
            self::VenueHire => 'Venue hire',
            self::TicketedShow => 'Ticketed show',
            self::General => 'General event',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::AthleticsMeet => 'Track and field: age groups, entries, heats, results and records.',
            self::FootballTournament => 'Teams, fixtures, match centre and standings.',
            self::VenueHire => 'A client hires spaces for their own function.',
            self::TicketedShow => 'Concerts, shows and gala days with ticket sales at the gate.',
            self::General => 'Meetings, prize-givings and anything else.',
        };
    }

    public function isAthletics(): bool
    {
        return $this === self::AthleticsMeet;
    }

    /**
     * Competitions with eligibility by date of birth.
     */
    public function usesAgeGroups(): bool
    {
        return in_array($this, [self::AthleticsMeet, self::FootballTournament], true);
    }

    /**
     * Competitions that take entries from schools or clubs before a deadline.
     */
    public function usesEntries(): bool
    {
        return $this->usesAgeGroups();
    }

    /**
     * @return list<EventStatus>
     */
    public function statuses(): array
    {
        return $this->usesEntries()
            ? [EventStatus::Draft, EventStatus::EntriesOpen, EventStatus::EntriesClosed, EventStatus::Live, EventStatus::Completed, EventStatus::Cancelled]
            : [EventStatus::Draft, EventStatus::Confirmed, EventStatus::Live, EventStatus::Completed, EventStatus::Cancelled];
    }

    /**
     * Everything the front end needs to adapt its forms to each kind.
     *
     * @return list<array{value: string, label: string, description: string, uses_age_groups: bool, uses_entries: bool, is_athletics: bool, statuses: list<string>}>
     */
    public static function details(): array
    {
        $details = [];

        foreach (self::cases() as $kind) {
            $details[] = [
                'value' => $kind->value,
                'label' => $kind->label(),
                'description' => $kind->description(),
                'uses_age_groups' => $kind->usesAgeGroups(),
                'uses_entries' => $kind->usesEntries(),
                'is_athletics' => $kind->isAthletics(),
                'statuses' => array_map(fn (EventStatus $status) => $status->value, $kind->statuses()),
            ];
        }

        return $details;
    }
}
