<?php

namespace App\Http\Controllers\Registry;

use App\Http\Controllers\Controller;
use App\Services\Registry\AthleteImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bulk athlete registration from Excel/CSV: upload → preview → import.
 */
class AthleteImportController extends Controller
{
    public function __construct(private readonly AthleteImporter $importer) {}

    public function show(Request $request): Response
    {
        $token = $request->string('token')->toString();
        $preview = $token !== '' ? Cache::get($this->cacheKey($request, $token)) : null;

        return Inertia::render('registry/athletes/Import', [
            'schools' => AthleteController::schoolOptions(),
            'preview' => $preview ? [
                'token' => $token,
                'file_name' => $preview['file_name'],
                'rows' => $preview['rows'],
                'counts' => $preview['counts'],
            ] : null,
            'maxRows' => AthleteImporter::MAX_ROWS,
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
            'default_school' => ['nullable', 'integer', 'exists:organisations,id'],
        ], [
            'file.mimes' => __('Upload an Excel (.xlsx) or CSV file.'),
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx';

        try {
            $result = $this->importer->preview($file->getRealPath(), $extension, $request->integer('default_school') ?: null);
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
            throw ValidationException::withMessages(['file' => __('The file has no athlete rows.')]);
        }

        $token = (string) Str::uuid();
        Cache::put($this->cacheKey($request, $token), [
            'file_name' => $file->getClientOriginalName(),
            'rows' => $result['rows'],
            'counts' => $result['counts'],
        ], now()->addMinutes(30));

        return to_route('registry.athletes.import', ['token' => $token]);
    }

    public function store(Request $request): RedirectResponse
    {
        $token = $request->string('token')->toString();
        $preview = Cache::pull($this->cacheKey($request, $token));

        if (! $preview) {
            $this->toast(__('That preview has expired. Upload the file again.'), 'error');

            return to_route('registry.athletes.import');
        }

        $result = $this->importer->commit($preview['rows']);

        activity('registry')
            ->causedBy($request->user())
            ->withProperties(['file' => $preview['file_name']] + $result)
            ->event('imported')
            ->log('Imported athletes');

        $this->toast(__('Imported :created athletes. :skipped rows skipped.', $result));

        return to_route('registry.athletes.index');
    }

    public function template(): BinaryFileResponse
    {
        return response()
            ->download($this->importer->template(), 'arena-athletes-template.xlsx')
            ->deleteFileAfterSend();
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'athlete-import:'.$request->user()?->id.':'.$token;
    }
}
