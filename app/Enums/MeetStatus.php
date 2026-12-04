<?php

namespace App\Enums;

enum MeetStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case EntriesOpen = 'entries_open';
    case EntriesClosed = 'entries_closed';
    case Live = 'live';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::EntriesOpen => 'Entries open',
            self::EntriesClosed => 'Entries closed',
            self::Live => 'Live',
            self::Completed => 'Completed',
        };
    }
}
