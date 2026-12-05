<?php

namespace App\Enums;

enum EventStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case EntriesOpen = 'entries_open';
    case EntriesClosed = 'entries_closed';
    case Live = 'live';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Confirmed => 'Confirmed',
            self::EntriesOpen => 'Entries open',
            self::EntriesClosed => 'Entries closed',
            self::Live => 'Live',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
