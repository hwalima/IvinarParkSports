<?php

namespace App\Enums;

/**
 * The jobs an official is assigned to on a heat, flight, programme item or
 * whole meet (blueprint 04 §2: one writer per unit and data type).
 */
enum AssignmentRole: string
{
    use HasOptions;

    case Recorder = 'recorder';
    case Starter = 'starter';
    case Timekeeper = 'timekeeper';
    case ChiefTimekeeper = 'chief_timekeeper';
    case CallRoomSteward = 'call_room_steward';

    public function label(): string
    {
        return match ($this) {
            self::Recorder => 'Field recorder',
            self::Starter => 'Starter',
            self::Timekeeper => 'Timekeeper',
            self::ChiefTimekeeper => 'Chief Timekeeper (desk)',
            self::CallRoomSteward => 'Call room steward',
        };
    }

    /**
     * What the role writes, for the assignment screen.
     */
    public function writes(): string
    {
        return match ($this) {
            self::Recorder => 'Attempts and bar heights',
            self::Starter => 'START, recalls and false starts',
            self::Timekeeper => 'One watch on one lane or place',
            self::ChiefTimekeeper => 'Times, DNS/DNF, finishing order, wind, confirm times',
            self::CallRoomSteward => 'Check-in, open and close the call room',
        };
    }

    /**
     * The module permission the official must already hold.
     */
    public function permission(): Permission
    {
        return match ($this) {
            self::Recorder => Permission::ResultsEnterField,
            self::Starter => Permission::ResultsStart,
            self::Timekeeper, self::ChiefTimekeeper => Permission::ResultsEnterTrack,
            self::CallRoomSteward => Permission::CallRoomCheckIn,
        };
    }

    /**
     * Which units the role applies to: field flights, track heats or both.
     */
    public function appliesTo(): string
    {
        return match ($this) {
            self::Recorder => 'field',
            self::Starter, self::Timekeeper, self::ChiefTimekeeper => 'track',
            self::CallRoomSteward => 'any',
        };
    }

    /**
     * @return list<array{value: string, label: string, writes: string, applies_to: string, permission: string}>
     */
    public static function details(): array
    {
        return array_map(fn (self $role) => [
            'value' => $role->value,
            'label' => $role->label(),
            'writes' => $role->writes(),
            'applies_to' => $role->appliesTo(),
            'permission' => $role->permission()->value,
        ], self::cases());
    }
}
