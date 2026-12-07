<?php

namespace App\Http\Controllers\Competition;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Entries\EntryImporter;
use App\Services\Entries\EntryRules;
use App\Support\ProgrammePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entries from Excel/CSV: upload → preview → import (blueprint 05 §3).
 */
class EntryImportController extends Controller
{
    public function __construct(
        private readonly EntryImporter $importer,
        private readonly EntryRules $rules,
    ) {}

    public function show(Request $request, Event $event): Response
    {
        $this->guard($request, $event);

        $token = $request->string('token')->toString();
        $preview = $token !== '' ? Cache::get($this->cacheKey($request, $event, $token)) : null;

        return Inertia::render('events/EntryImport', [
            'event' => ProgrammePresenter::event($event),
            'preview' => $preview ? [
                'token' => $token,
                'file_name' => $preview['file_name'],
                'rows' => $preview['rows'],
                'counts' => $preview['counts'],
            ] : null,
            'maxRows' => EntryImporter::MAX_ROWS,
            'itemCount' => $event->programmeItems()->count(),
        ]);
    }

    public function preview(Request $request, Event $event): RedirectResponse
    {
        $scope = $this->guard($request, $event);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ], [
            'file.mimes' => __('Upload an Excel (.xlsx) or CSV file.'),
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx';

        try {
            $result = $this->importer->preview($file->getRealPath(), $extension, $event, $scope);
        } catch (\Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['file' => __('That file could not be read. Save it as .xlsx or .csv and try again.')]);
        }

        if ($result['missing_headers'] !== []) {
            throw ValidationException::withMessages([
                'file' => __('Missing columns: :columns. Download the template to see the layout.', [
                    'columns' => implode(', ', $result['missing_headers']),
                ]),
            ]);
        }

        if ($result['rows'] === []) {
            throw ValidationException::withMessages(['file' => __('The file has no entry rows.')]);
        }

        $token = (string) Str::uuid();
        Cache::put($this->cacheKey($request, $event, $token), [
            'file_name' => $file->getClientOriginalName(),
            'rows' => $result['rows'],
            'counts' => $result['counts'],
        ], now()->addMinutes(30));

        return to_route('events.entries.import', ['event' => $event, 'token' => $token]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        $this->guard($request, $event);

        $token = $request->string('token')->toString();
        $preview = Cache::pull($this->cacheKey($request, $event, $token));

        if (! $preview) {
            $this->toast(__('That preview has expired. Upload the file again.'), 'error');

            return to_route('events.entries.import', $event);
        }

        $result = $this->importer->commit($event, $preview['rows'], $request->user()->id, $event->entriesLocked());

        activity('entries')
            ->performedOn($event)
            ->causedBy($request->user())
            ->withProperties(['file' => $preview['file_name']] + $result)
            ->event('imported')
            ->log('Imported entries');

        $this->toast(__('Imported :created entries. :skipped rows skipped.', $result));

        return to_route('events.entries', $event);
    }

    public function template(Request $request, Event $event): BinaryFileResponse
    {
        $this->guard($request, $event);

        return response()
            ->download($this->importer->template($event), 'arena-entries-'.Str::slug($event->name).'.xlsx')
            ->deleteFileAfterSend();
    }

    /**
     * Athletics only; Team Managers are held to their school and to the
     * deadline. Returns the school scope (null = every school).
     */
    private function guard(Request $request, Event $event): ?int
    {
        abort_unless($event->kind->isAthletics(), 404);

        $scope = $this->rules->schoolScope($request->user());

        if ($scope !== null && $event->entriesLocked() && $request->isMethod('post')) {
            throw ValidationException::withMessages([
                'file' => __('Entries are closed. Ask the Technical Delegate for a late change.'),
            ]);
        }

        return $scope;
    }

    private function cacheKey(Request $request, Event $event, string $token): string
    {
        return 'entry-import:'.$request->user()?->id.':'.$event->id.':'.$token;
    }
}
