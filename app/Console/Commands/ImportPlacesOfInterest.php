<?php

namespace App\Console\Commands;

use App\Models\PlaceOfInterest;
use App\Models\Region;
use App\Models\Religion;
use App\Support\XlsxReader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportPlacesOfInterest extends Command
{
    protected $signature = 'places:import {path=storage/NASACRE shared POI & SS info from RE Hubs.xlsx}';

    /** @var array<string, int>|null */
    private ?array $regionIds = null;

    protected $description = 'Import places of interest and school speakers from the RE Hubs spreadsheet (.xlsx or .csv). Rows with DO NOT LIST blank or "add" go live; PAUSE, DNL and anything else are imported as drafts.';

    public function handle(): int
    {
        $path = base_path($this->argument('path'));

        try {
            $rows = $this->readRows($path);
            $headers = array_shift($rows);
            if (! $headers) {
                throw new RuntimeException('The spreadsheet is empty.');
            }

            $indexes = array_flip(array_map(fn ($header) => trim((string) $header), $headers));
            $required = [
                'Religion & Belief system',
                'Name',
                'POI or SS',
                'Hub',
                'Place of Interest Address, if applicable',
            ];

            foreach ($required as $header) {
                if (! array_key_exists($header, $indexes)) {
                    throw new RuntimeException("Missing required column: {$header}");
                }
            }

            $imported = 0;
            $live = 0;
            $sourceKeys = [];
            foreach ($rows as $row) {
                $types = strtoupper($this->value($row, $indexes, 'POI or SS'));
                $isPlaceOfInterest = str_contains($types, 'POI');
                $isSchoolSpeaker = str_contains($types, 'SS');

                if (! $isPlaceOfInterest && ! $isSchoolSpeaker) {
                    continue;
                }

                DB::transaction(function () use ($row, $indexes, $isPlaceOfInterest, $isSchoolSpeaker, &$imported, &$live, &$sourceKeys) {
                    $name = $this->value($row, $indexes, 'Place of Interest Address, if applicable')
                        ?: $this->value($row, $indexes, 'Name');
                    $religion = $this->value($row, $indexes, 'Religion & Belief system');
                    $religionRecord = $religion !== ''
                        ? Religion::withTrashed()->firstOrCreate(['name' => $religion])
                        : null;

                    if ($religionRecord?->trashed()) {
                        $religionRecord->restore();
                    }

                    $religionId = $religionRecord?->id;
                    $organisationEmail = $this->value($row, $indexes, 'Organisation Email');
                    $personalEmail = $this->value($row, $indexes, 'Personal Email');
                    $sourceKey = hash('sha256', strtolower(implode('|', [
                        $name,
                        $religion,
                        $organisationEmail,
                        $personalEmail,
                    ])));
                    $sourceKeys[] = $sourceKey;
                    $listingStatus = $this->value($row, $indexes, 'DO NOT LIST');
                    $isLive = in_array(strtolower($listingStatus), ['', 'add'], true);

                    $place = PlaceOfInterest::withTrashed()->updateOrCreate(
                        ['source_key' => $sourceKey],
                        [
                            'name' => $name,
                            'is_place_of_interest' => $isPlaceOfInterest,
                            'is_school_speaker' => $isSchoolSpeaker,
                            'religion_id' => $religionId,
                            'contact_name' => $this->value($row, $indexes, 'Name') ?: null,
                            'organisation_email' => $organisationEmail ?: null,
                            'personal_email' => $personalEmail ?: null,
                            'phone' => $this->phone($this->value($row, $indexes, 'Phone number')),
                            'website' => $this->value($row, $indexes, 'Place of Interest website if applicable') ?: null,
                            'last_training' => $this->trainingDate($this->value($row, $indexes, 'Date of most recent training')),
                            'charge_to_speak' => $this->value($row, $indexes, 'Charge to speak') ?: null,
                            'notes' => $this->value($row, $indexes, 'Notes') ?: null,
                            'do_not_list' => ! $isLive,
                            'spreadsheet_status' => $listingStatus !== '' ? $listingStatus : null,
                            'deleted_at' => null,
                        ]
                    );

                    if ($place->trashed()) {
                        $place->restore();
                    }

                    $regionIds = collect(explode(',', $this->value($row, $indexes, 'Hub')))
                        ->map(fn ($region) => trim($region))
                        ->filter()
                        ->unique()
                        ->map(fn ($region) => $this->regionId($region))
                        ->unique();

                    $place->regions()->sync($regionIds);
                    $imported++;
                    $live += $isLive ? 1 : 0;
                });
            }

            PlaceOfInterest::query()
                ->whereNotNull('source_key')
                ->whereNotIn('source_key', $sourceKeys)
                ->delete();

            $this->info("Imported {$imported} RE Hub entries.");
            $this->line("{$live} live, " . ($imported - $live) . ' saved as drafts.');
            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }

    /**
     * Find a region by name, treating "&" and "and", case and spacing as the
     * same, so "Yorkshire & Humber" uses the existing "Yorkshire and Humber".
     */
    private function regionId(string $title): int
    {
        $key = $this->regionKey($title);
        $this->regionIds ??= Region::query()->get(['id', 'title'])
            ->mapWithKeys(fn (Region $region) => [$this->regionKey($region->title) => $region->id])
            ->all();

        return $this->regionIds[$key] ??= Region::create(['title' => $title])->id;
    }

    private function regionKey(string $title): string
    {
        $title = strtolower(str_replace('&', ' and ', $title));

        return trim(preg_replace('/\s+/', ' ', $title));
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readRows(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Unable to open {$path}");
        }

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx') {
            return (new XlsxReader())->rows($path);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException("Unable to open {$path}");
        }

        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function value(array $row, array $indexes, string $header): string
    {
        return trim((string) ($row[$indexes[$header] ?? -1] ?? ''));
    }

    /**
     * Excel stores some phone numbers as numbers, dropping the leading zero
     * (07957687902 becomes 7.957687902E9). Restore them as UK numbers.
     */
    private function phone(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $digits = sprintf('%.0f', (float) $value);

            return strlen($digits) === 10 ? '0' . $digits : $digits;
        }

        return $value;
    }

    /**
     * Excel date cells arrive as serial day numbers; show them as "Mar 26"
     * like the hand-typed values. Text such as "Not trained" is kept.
     */
    private function trainingDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->format('M y');
        }

        return $value;
    }
}
