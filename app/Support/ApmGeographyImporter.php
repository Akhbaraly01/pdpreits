<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ApmGeographyImporter
{
    private const CHUNK = 500;

    private const SOURCE_KEY = 'apm-geography-capture';

    public function __construct(private readonly string $path) {}

    /**
     * @return array{states:int,lgas:int,wards:int,polling_units:int,boxes:int,truncated:bool}
     */
    public function import(bool $fresh = false, bool $dryRun = false, ?callable $progress = null): array
    {
        $progress ??= static fn (string $message) => null;

        $sourceId = $this->sourceId($dryRun);
        $stateMap = $this->readJson('state-map.json');
        $lgas = $this->readJson('lgas.json');
        $wards = $this->readJson('wards.json');
        $pusPath = $this->path.DIRECTORY_SEPARATOR.'polling-units.ndjson';

        if (! is_file($pusPath)) {
            throw new RuntimeException("Missing polling unit dataset: {$pusPath}");
        }

        $dbStates = DB::table('states')->get(['id', 'name', 'code']);
        $stateIdBySource = $this->mapStates($stateMap, $dbStates);

        $lgaIds = [];
        $lgaRows = [];
        $now = now()->toDateTimeString();

        foreach ($lgas as $lga) {
            $sourceStateId = (int) $lga['state_id'];
            if (! isset($stateIdBySource[$sourceStateId])) {
                throw new RuntimeException("Unmapped APM REITS state id {$sourceStateId} for LGA {$lga['lga_id']}");
            }
            $lgaId = (int) $lga['lga_id'];
            if (isset($lgaIds[$lgaId])) {
                throw new RuntimeException("Duplicate APM REITS LGA id {$lgaId}");
            }
            $lgaIds[$lgaId] = true;
            $lgaRows[] = [
                'id' => $lgaId,
                'state_id' => $stateIdBySource[$sourceStateId],
                'name' => $lga['lga_name'],
                'code' => 'LGA-'.$lgaId,
                'data_source_id' => $sourceId,
                'source_record_id' => 'lga:'.$lgaId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $wardIds = [];
        $wardRows = [];
        $wardsByLga = [];

        foreach ($wards as $ward) {
            $lgaId = (int) $ward['lga_id'];
            if (! isset($lgaIds[$lgaId])) {
                throw new RuntimeException("Ward {$ward['ward_id']} references unknown LGA {$lgaId}");
            }
            $wardId = (int) $ward['ward_id'];
            if (isset($wardIds[$wardId])) {
                throw new RuntimeException("Duplicate APM REITS ward id {$wardId}");
            }
            $wardIds[$wardId] = true;
            $wardsByLga[$lgaId] = ($wardsByLga[$lgaId] ?? 0) + 1;
            $wardRows[$wardId] = [
                'id' => $wardId,
                'lga_id' => $lgaId,
                'name' => $ward['ward_name'],
                'code' => $this->urlSafeCode($ward['ward_code']),
                'registered_voters' => 0,
                'data_source_id' => $sourceId,
                'source_record_id' => 'ward:'.$wardId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $votersByWard = [];
        $puCount = 0;
        $handle = fopen($pusPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to read polling unit dataset: {$pusPath}");
        }
        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $pu = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $wardId = (int) $pu['ward_id'];
                if (! isset($wardIds[$wardId])) {
                    throw new RuntimeException("Polling unit {$pu['pu_id']} references unknown ward {$wardId}");
                }
                $votersByWard[$wardId] = ($votersByWard[$wardId] ?? 0) + (int) ($pu['registered_voters'] ?? 0);
                $puCount++;
            }
        } finally {
            fclose($handle);
        }

        foreach ($votersByWard as $wardId => $voters) {
            if (isset($wardRows[$wardId])) {
                $wardRows[$wardId]['registered_voters'] = $voters;
            }
        }

        $wardRows = array_values($wardRows);

        $result = [
            'states' => count($stateIdBySource),
            'lgas' => count($lgaRows),
            'wards' => count($wardRows),
            'polling_units' => $puCount,
            'boxes' => $puCount,
            'truncated' => false,
        ];

        if ($dryRun) {
            return $result;
        }

        $existingWardCount = (int) DB::table('wards')->count();
        $hasImportedWards = (bool) DB::table('wards')->where('code', 'like', '__-__-__')->exists();

        if (! $fresh && $existingWardCount > 0 && ! $hasImportedWards) {
            throw new RuntimeException(
                'Existing geography is not from the APM REITS import. Re-run with --fresh to replace it.'
            );
        }

        DB::transaction(function () use ($fresh, $lgaRows, $wardRows, $pusPath, $sourceId, $progress, &$result): void {
            if ($fresh) {
                $progress('Truncating existing geography and dependent result data...');
                DB::statement('TRUNCATE TABLE polling_units, wards, lgas RESTART IDENTITY CASCADE');
                $result['truncated'] = true;
            }

            $this->upsertChunks('lgas', $lgaRows, $progress, 'LGAs');

            $wardChunks = array_chunk($wardRows, self::CHUNK);
            foreach ($wardChunks as $index => $chunk) {
                DB::table('wards')->upsert($chunk, ['id'], ['lga_id', 'name', 'code', 'registered_voters', 'data_source_id', 'source_record_id', 'updated_at']);
                $progress(sprintf('Wards %d/%d', min(($index + 1) * self::CHUNK, count($wardRows)), count($wardRows)));
            }

            $handle = fopen($pusPath, 'rb');
            if ($handle === false) {
                throw new RuntimeException("Unable to read polling unit dataset: {$pusPath}");
            }
            try {
                $pus = [];
                $boxes = [];
                $done = 0;
                $flush = function () use (&$pus, &$boxes, &$done, $sourceId, $progress, &$result): void {
                    DB::table('polling_units')->upsert(
                        $pus,
                        ['id'],
                        ['ward_id', 'name', 'code', 'registered_voters', 'status', 'data_source_id', 'source_record_id', 'updated_at'],
                    );
                    DB::table('polling_unit_boxes')->upsert(
                        $boxes,
                        ['polling_unit_id', 'box_number'],
                        ['name', 'registered_voters', 'data_source_id', 'source_record_id', 'updated_at'],
                    );
                    $done += count($pus);
                    $pus = [];
                    $boxes = [];
                    $progress(sprintf('Polling units %d/%d', $done, $result['polling_units']));
                };

                while (($line = fgets($handle)) !== false) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $pu = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    $puId = (int) $pu['pu_id'];
                    $voters = $pu['registered_voters'] !== null ? (int) $pu['registered_voters'] : null;
                    $now = now()->toDateTimeString();
                    $pus[] = [
                        'id' => $puId,
                        'ward_id' => (int) $pu['ward_id'],
                        'name' => $pu['pu_name'],
                        'code' => $this->urlSafeCode($pu['pu_code']),
                        'registered_voters' => $voters,
                        'status' => 'active',
                        'data_source_id' => $sourceId,
                        'source_record_id' => 'pu:'.$puId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $boxes[] = [
                        'polling_unit_id' => $puId,
                        'box_number' => '01',
                        'name' => 'Main ballot box',
                        'registered_voters' => $voters,
                        'data_source_id' => $sourceId,
                        'source_record_id' => 'pu:'.$puId.':box:01',
                        'is_demo' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if (count($pus) >= self::CHUNK) {
                        $flush();
                    }
                }
                if ($pus !== []) {
                    $flush();
                }
            } finally {
                fclose($handle);
            }

            $this->resetSequence('lgas');
            $this->resetSequence('wards');
            $this->resetSequence('polling_units');
            $this->resetSequence('polling_unit_boxes');
        });

        return $result;
    }

    /**
     * @param  array<int, array{apm_state_id:int,state_name:string,state_code:string}>  $stateMap
     * @param  \Illuminate\Support\Collection<int, object{id:int,name:string,code:string}>  $dbStates
     * @return array<int, int>
     */
    private function mapStates(array $stateMap, $dbStates): array
    {
        $byName = [];
        $byCode = [];
        foreach ($dbStates as $state) {
            $byName[$this->normalize($state->name)] = (int) $state->id;
            $byCode[strtoupper($state->code)] = (int) $state->id;
        }

        $map = [];
        foreach ($stateMap as $state) {
            $sourceId = (int) $state['apm_state_id'];
            $normalized = $this->normalize($state['state_name']);

            if ($normalized === 'fctabuja' || $normalized === 'fct') {
                $normalized = 'federalcapitalterritory';
            }

            $dbId = $byName[$normalized] ?? $byCode[strtoupper($state['state_code'])] ?? null;
            if ($dbId === null) {
                throw new RuntimeException("Unable to map APM REITS state {$state['state_name']} ({$state['state_code']})");
            }
            $map[$sourceId] = $dbId;
        }

        if (count($map) !== count($dbStates)) {
            throw new RuntimeException(sprintf(
                'State map covers %d APM REITS states but the database has %d states.',
                count($map),
                count($dbStates),
            ));
        }

        return $map;
    }

    private function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($value)) ?? '';
    }

    /**
     * INEC-style codes use "/" separators, which cannot survive a route segment.
     * The structure is preserved with "-" instead (AB/01/01 -> AB-01-01).
     */
    private function urlSafeCode(string $code): string
    {
        return str_replace('/', '-', $code);
    }

    private function sourceId(bool $dryRun): ?int
    {
        $existing = DB::table('data_sources')->where('key', self::SOURCE_KEY)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        if ($dryRun) {
            return null;
        }

        $now = now();

        return (int) DB::table('data_sources')->insertGetId([
            'key' => self::SOURCE_KEY,
            'name' => 'APM Ward and Polling Unit Geography Capture',
            'publisher' => 'APM Realtime Election Intelligence Tracking System',
            'url' => null,
            'published_at' => null,
            'retrieved_at' => $now,
            'checksum' => null,
            'reliability' => 'unverified',
            'notes' => 'Ward and polling-unit geography captured from the public APM REITS dataset. The polling-unit count matches the official INEC 2023 IReV inventory (176,846), but APM REITS is independent of INEC and these rows are not an official 2027 voter register.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array<int, mixed>
     */
    private function readJson(string $file): array
    {
        $path = $this->path.DIRECTORY_SEPARATOR.$file;
        if (! is_file($path)) {
            throw new RuntimeException("Missing dataset file: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException("Dataset file is not a JSON array: {$path}");
        }

        return $decoded;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function upsertChunks(string $table, array $rows, callable $progress, string $label): void
    {
        $chunks = array_chunk($rows, self::CHUNK);
        foreach ($chunks as $index => $chunk) {
            DB::table($table)->upsert($chunk, ['id'], array_values(array_diff(array_keys($chunk[0]), ['id', 'created_at'])));
            $progress(sprintf('%s %d/%d', $label, min(($index + 1) * self::CHUNK, count($rows)), count($rows)));
        }
    }

    private function resetSequence(string $table): void
    {
        DB::statement(sprintf(
            "SELECT setval(pg_get_serial_sequence('%s', 'id'), COALESCE((SELECT MAX(id) FROM %s), 1))",
            $table,
            $table,
        ));
    }
}
