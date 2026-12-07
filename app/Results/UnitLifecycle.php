<?php

namespace App\Results;

use App\Enums\UnitStatus;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The state machine every heat and flight goes through after it starts
 * (blueprint 05 §5):
 *
 *   IN_PROGRESS ─finish→ PROVISIONAL ─sign→ OFFICIAL ─(window closes)→ FINAL ─publish→ PUBLISHED
 *        │  ↑                 │  ↑            │   │
 *        │  └──────reopen─────┘  └──unsign────┘   └─protest→ UNDER_PROTEST ─resolve→ FINAL
 *        └─photo→ AWAITING_PHOTO_FINISH ─finish→ PROVISIONAL                 └─reopen→ IN_PROGRESS
 *
 * Each action names who may take it. Every transition is written to the
 * activity log with the user, device and time.
 */
final class UnitLifecycle
{
    /**
     * action => [from states, to state, short past-tense label]
     *
     * @var array<string, array{0: list<UnitStatus>, 1: UnitStatus, 2: string}>
     */
    private const ACTIONS = [
        'finish' => [[UnitStatus::InProgress, UnitStatus::AwaitingPhotoFinish], UnitStatus::Provisional, 'Sent to the referee'],
        'photo' => [[UnitStatus::InProgress], UnitStatus::AwaitingPhotoFinish, 'Called for a photo finish'],
        'reopen' => [[UnitStatus::Provisional, UnitStatus::UnderProtest], UnitStatus::InProgress, 'Reopened for officials'],
        'sign' => [[UnitStatus::Provisional], UnitStatus::Official, 'Signed by the referee'],
        'unsign' => [[UnitStatus::Official], UnitStatus::Provisional, 'Signature withdrawn'],
        'protest' => [[UnitStatus::Official], UnitStatus::UnderProtest, 'Protest lodged'],
        'resolve' => [[UnitStatus::UnderProtest], UnitStatus::Final, 'Protest decided'],
        'finalise' => [[UnitStatus::Official], UnitStatus::Final, 'Protest window closed'],
        'publish' => [[UnitStatus::Final], UnitStatus::Published, 'Published'],
    ];

    /** Minutes for protests after the referee signs, unless the event says otherwise. */
    public const PROTEST_MINUTES = 30;

    /**
     * Track or field: decides which referee and officials act.
     */
    public static function kind(Unit $unit): string
    {
        $unit->loadMissing('round.programmeItem.discipline');

        return TrackSettings::isTrack($unit->round->programmeItem->discipline->type) ? 'track' : 'field';
    }

    /**
     * The permissions that allow an action on this unit (any one is enough).
     *
     * @return list<string>
     */
    public static function permissions(string $action, string $kind): array
    {
        $confirm = "results.confirm-{$kind}";

        return match ($action) {
            'finish' => [$kind === 'track' ? 'results.enter-track' : 'results.enter-field', $confirm],
            'photo' => ['results.photo-finish', $confirm],
            'reopen', 'sign', 'unsign', 'finalise' => [$confirm],
            'protest' => [$confirm, 'protests.rule'],
            'resolve' => ['protests.rule'],
            'publish' => ['results.publish'],
            default => [],
        };
    }

    public static function allows(User $user, Unit $unit, string $action): bool
    {
        if (! isset(self::ACTIONS[$action]) || ! in_array($unit->status, self::ACTIONS[$action][0], true)) {
            return false;
        }

        if ($action === 'photo' && self::kind($unit) !== 'track') {
            return false;
        }

        foreach (self::permissions($action, self::kind($unit)) as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The actions this user can take on the unit now.
     *
     * @return list<string>
     */
    public static function available(User $user, Unit $unit): array
    {
        return array_values(array_filter(array_keys(self::ACTIONS), fn (string $action) => self::allows($user, $unit, $action)));
    }

    public static function label(string $action): string
    {
        return self::ACTIONS[$action][2] ?? $action;
    }

    public static function protestMinutes(Unit $unit): int
    {
        $unit->loadMissing('round.programmeItem.event');
        $minutes = $unit->round->programmeItem->event->settings['protest_minutes'] ?? self::PROTEST_MINUTES;

        return max(0, min(240, (int) $minutes));
    }

    /**
     * Take an action. A null user means the system (the protest window
     * closing by itself).
     */
    public function apply(Unit $unit, string $action, ?User $user, ?string $note = null, ?string $device = null): Unit
    {
        if (! isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['status' => __('Unknown action.')]);
        }

        [$from, $to] = self::ACTIONS[$action];

        return DB::transaction(function () use ($unit, $action, $user, $note, $device, $from, $to) {
            /** @var Unit $unit */
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $was = $unit->status;

            if (! in_array($was, $from, true)) {
                throw ValidationException::withMessages(['status' => __('This is :status, so it cannot be :action.', [
                    'status' => strtolower($was->label()),
                    'action' => strtolower(self::label($action)),
                ])]);
            }

            if ($user !== null && ! self::allows($user, $unit, $action)) {
                abort(403);
            }

            $unit->status = $to;
            $unit->state_changed_at = now();
            $unit->seq++;

            match ($action) {
                'sign' => $unit->forceFill([
                    'signed_by' => $user?->id,
                    'signed_at' => now(),
                    'protest_until' => now()->addMinutes(self::protestMinutes($unit)),
                ]),
                'unsign', 'reopen' => $unit->forceFill(['signed_by' => null, 'signed_at' => null, 'protest_until' => null]),
                'finalise', 'resolve' => $unit->forceFill(['protest_until' => $unit->protest_until?->isFuture() ? now() : $unit->protest_until]),
                'publish' => $unit->forceFill(['published_at' => now()]),
                default => null,
            };

            $unit->save();

            $log = activity('results')->performedOn($unit)->event('transition')->withProperties(array_filter([
                'action' => $action,
                'from' => $was->value,
                'to' => $to->value,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'device' => $device,
            ], fn ($value) => $value !== null));
            if ($user !== null) {
                $log->causedBy($user);
            }
            $log->log(self::label($action));

            return $unit;
        });
    }

    /**
     * Close protest windows that have run out. Returns how many closed.
     */
    public function finaliseDue(): int
    {
        $closed = 0;

        Unit::query()
            ->where('status', UnitStatus::Official)
            ->whereNotNull('protest_until')
            ->where('protest_until', '<=', now())
            ->each(function (Unit $unit) use (&$closed) {
                try {
                    $this->apply($unit, 'finalise', null);
                    $closed++;
                } catch (ValidationException) {
                    // Changed by someone else in the meantime.
                }
            });

        return $closed;
    }
}
