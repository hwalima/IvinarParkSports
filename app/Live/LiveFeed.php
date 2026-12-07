<?php

namespace App\Live;

use App\Enums\DisplayLayout;
use App\Enums\EventStatus;
use App\Enums\UnitStatus;
use App\Models\Display;
use App\Models\Event;
use App\Models\ProgrammeItem;
use App\Models\Unit;
use App\Results\TrackSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Picks what the screens and the public portal show: the meet that is on,
 * the heat that is running, the latest results and what comes next.
 */
final class LiveFeed
{
    /** A result stays on an auto screen this long after it changed. */
    public const RESULT_MINUTES = 15;

    public const LIVE = [UnitStatus::InProgress, UnitStatus::AwaitingPhotoFinish];

    public const DONE = [UnitStatus::Provisional, UnitStatus::Official, UnitStatus::UnderProtest, UnitStatus::Final, UnitStatus::Published];

    public function __construct(private readonly PublicUnit $units) {}

    /**
     * Whether pages should open a socket. Without a Reverb key (shared
     * hosting) they poll instead.
     */
    public static function reverb(): bool
    {
        return config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
    }

    /**
     * Events the public can follow: not drafts or cancelled ones.
     *
     * @return Builder<Event>
     */
    public static function publicEvents(): Builder
    {
        return Event::query()
            ->whereNotIn('status', [EventStatus::Draft, EventStatus::Cancelled])
            ->whereHas('programmeItems');
    }

    /**
     * The meet that is on now: one marked Live, otherwise one running today.
     */
    public static function currentEvent(): ?Event
    {
        return self::publicEvents()->where('status', EventStatus::Live)->orderByDesc('starts_on')->first()
            ?? self::publicEvents()->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->orderByDesc('starts_on')->first();
    }

    /**
     * Changes whenever anything a screen of this event shows could change,
     * so a polling screen can skip the full state when nothing moved.
     */
    public static function stamp(?Event $event): string
    {
        if ($event === null) {
            return '0';
        }

        $row = Unit::query()
            ->whereHas('round.programmeItem', fn ($query) => $query->where('event_id', $event->id))
            ->selectRaw('count(*) as units, coalesce(sum(seq), 0) as seqs, max(state_changed_at) as changed, max(updated_at) as touched')
            ->toBase()
            ->first();

        return md5(implode('|', [$event->id, $event->updated_at, $row->units ?? 0, $row->seqs ?? 0, $row->changed ?? '', $row->touched ?? '']));
    }

    /**
     * A screen's stamp also turns over every minute, so time-based choices
     * (how long a result stays up, what is next) move on by themselves.
     */
    public static function screenStamp(Display $display, ?Event $event): string
    {
        return self::stamp($event).'.'.$display->version.'.'.now()->format('YmdHi');
    }

    /**
     * Everything a display needs to draw itself.
     *
     * @return array<string, mixed>
     */
    public function screen(Display $display): array
    {
        $display->loadMissing('event');
        $event = $display->event ?? self::currentEvent();

        return [
            'display' => [
                'name' => $display->name,
                'layout' => $display->layout->value,
                'width' => $display->width,
                'height' => $display->height,
                'settings' => $display->settings(),
                'version' => $display->version,
            ],
            'event' => $event ? ['id' => $event->id, 'name' => $event->name] : null,
            'stamp' => self::screenStamp($display, $event),
            'view' => $this->view($display, $event),
            'now' => (int) floor(microtime(true) * 1000),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function view(Display $display, ?Event $event): array
    {
        $settings = $display->settings();

        return match ($display->layout) {
            DisplayLayout::Message => ['type' => 'message', 'text' => $settings['message']],
            DisplayLayout::Idle => ['type' => 'idle'],
            DisplayLayout::Unit => $display->unit_id && ($unit = Unit::query()->find($display->unit_id))
                ? ['type' => 'unit', 'unit' => $this->units->present($unit)]
                : ['type' => 'idle'],
            DisplayLayout::Results => $event ? $this->resultsView($event) : ['type' => 'idle'],
            DisplayLayout::Schedule => $event ? $this->scheduleView($event) : ['type' => 'idle'],
            DisplayLayout::Auto => $event ? $this->autoView($event) : ['type' => 'idle'],
        };
    }

    /**
     * Running now → its live board. Otherwise the latest result for a few
     * minutes, then what comes next.
     *
     * @return array<string, mixed>
     */
    private function autoView(Event $event): array
    {
        $live = $this->units($event)->whereIn('status', self::LIVE)->orderByDesc('state_changed_at')->orderByDesc('id')->first();
        if ($live !== null) {
            return ['type' => 'unit', 'unit' => $this->units->present($live)];
        }

        $recent = $this->units($event)
            ->whereIn('status', self::DONE)
            ->where('state_changed_at', '>=', now()->subMinutes(self::RESULT_MINUTES))
            ->orderByDesc('state_changed_at')->orderByDesc('id')
            ->first();
        if ($recent !== null) {
            return ['type' => 'unit', 'unit' => $this->units->present($recent)];
        }

        return $this->scheduleView($event);
    }

    /**
     * @return array<string, mixed>
     */
    private function resultsView(Event $event): array
    {
        $units = $this->units($event)
            ->whereIn('status', [UnitStatus::Official, UnitStatus::UnderProtest, UnitStatus::Final, UnitStatus::Published])
            ->orderByDesc('state_changed_at')->orderByDesc('id')
            ->limit(6)
            ->get();

        return $units->isEmpty()
            ? $this->scheduleView($event)
            : ['type' => 'results', 'units' => $units->map(fn (Unit $unit) => $this->units->present($unit))->values()->all()];
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduleView(Event $event): array
    {
        return ['type' => 'schedule', 'items' => collect($this->programme($event))->reject(fn (array $item) => $item['stage'] === 'final')->take(8)->values()->all()];
    }

    /**
     * The meet's programme in time order, each item with how far it has got.
     *
     * @return array<int, array<string, mixed>>
     */
    public function programme(Event $event): array
    {
        return ProgrammeItem::query()
            ->where('event_id', $event->id)
            ->with('discipline', 'ageGroup', 'space', 'rounds.units')
            ->orderByRaw('scheduled_at is null')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(function (ProgrammeItem $item) {
                $field = ! TrackSettings::isTrack($item->discipline->type);
                $units = $item->rounds->flatMap(fn ($round) => $round->units->each(fn (Unit $unit) => $unit->setRelation('round', $round)))
                    ->sortBy('number')
                    ->values();

                return [
                    'id' => $item->id,
                    'title' => $item->title(),
                    'discipline' => $item->discipline->code,
                    'gender' => $item->ageGroup->gender->value,
                    'space' => $item->space?->name,
                    'scheduled_at' => $item->scheduled_at?->format('Y-m-d\TH:i'),
                    'stage' => self::itemStage($units),
                    'units' => $units->map(fn (Unit $unit) => [
                        'id' => $unit->id,
                        'number' => $unit->number,
                        'label' => $unit->round->type->unitLabel($field, $unit->number),
                        'stage' => PublicUnit::stage($unit->status),
                        'status_label' => $unit->status->label(),
                    ])->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Unit>  $units
     */
    public static function itemStage(Collection $units): string
    {
        if ($units->isEmpty()) {
            return 'upcoming';
        }

        $stages = $units->map(fn (Unit $unit) => PublicUnit::stage($unit->status))->unique();

        return match (true) {
            $stages->contains('live') => 'live',
            $stages->every(fn (string $stage) => $stage === 'final') => 'final',
            $stages->every(fn (string $stage) => in_array($stage, ['official', 'final'], true)) => 'official',
            $stages->every(fn (string $stage) => $stage === 'upcoming') => 'upcoming',
            // Some heats run, others still to come.
            $stages->contains('upcoming') => 'started',
            default => 'provisional',
        };
    }

    /**
     * @return Builder<Unit>
     */
    private function units(Event $event): Builder
    {
        return Unit::query()->whereHas('round.programmeItem', fn ($query) => $query->where('event_id', $event->id));
    }
}
