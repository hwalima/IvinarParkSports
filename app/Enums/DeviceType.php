<?php

namespace App\Enums;

/**
 * What a device was last used for (blueprint 03 Part B). A phone can serve
 * several pads; this is the one it opened most recently.
 */
enum DeviceType: string
{
    use HasOptions;

    case Judge = 'judge';
    case Starter = 'starter';
    case Timekeeper = 'timekeeper';
    case Desk = 'desk';
    case CallRoom = 'call_room';
    case Gate = 'gate';
    case Display = 'display';
    case Announcer = 'announcer';
    case Camera = 'camera';

    public function label(): string
    {
        return match ($this) {
            self::Judge => 'Field judge pad',
            self::Starter => 'Starter pad',
            self::Timekeeper => 'Timekeeper pad',
            self::Desk => 'Timing desk',
            self::CallRoom => 'Call room',
            self::Gate => 'Gate scanner',
            self::Display => 'Screen',
            self::Announcer => 'Announcer',
            self::Camera => 'Camera',
        };
    }
}
