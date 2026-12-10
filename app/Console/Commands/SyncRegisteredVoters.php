<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SyncRegisteredVoters extends Command
{
    protected $signature = 'inec:sync-registered-voters {path?} {--dry-run}';

    protected $description = 'Sync polling-unit registered-voter counts (and ward/box rollups) from an INEC-derived per-polling-unit CSV';

    /**
     * INEC numeric state code => the alphabetic prefix used in this
     * application's polling-unit codes (note KB/RV, not KE/RI).
     *
     * @var array<string, string>
     */
    private const STATE_PREFIX_BY_NUMERIC_CODE = [
        '01' => 'AB', '02' => 'AD', '03' => 'AK', '04' => 'AN', '05' => 'BA',
        '06' => 'BY', '07' => 'BE', '08' => 'BO', '09' => 'CR', '10' => 'DE',
        '11' => 'EB', '12' => 'ED', '13' => 'EK', '14' => 'EN', '15' => 'GO',
        '16' => 'IM', '17' => 'JI', '18' => 'KD', '19' => 'KN', '20' => 'KT',
        '21' => 'KB', '22' => 'KO', '23' => 'KW', '24' => 'LA', '25' => 'NA',
        '26' => 'NI', '27' => 'OG', '28' => 'ON', '29' => 'OS', '30' => 'OY',
        '31' => 'PL', '32' => 'RV', '33' => 'SO', '34' => 'TA', '35' => 'YO',
        '36' => 'ZA', '37' => 'FC',
    ];

    /**
     * INEC published 2023 registered-voter totals by numeric state code.
     *
     * @var array<string, int>
     */
    private const INEC_2023_TOTALS = [
        '01' => 2120808, '02' => 2196566, '03' => 2357418, '04' => 2656437, '05' => 2749268,
        '06' => 1056862, '07' => 2777727, '08' => 2513281, '09' => 1766466, '10' => 3221697,
        '11' => 1597646, '12' => 2501081, '13' => 987647, '14' => 2112793, '15' => 1575794,
        '16' => 2419922, '17' => 2351298, '18' => 4335208, '19' => 5921370, '20' => 3516719,
        '21' => 2032041, '22' => 1932654, '23' => 1695927, '24' => 7060195, '25' => 1899244,
        '26' => 2698344, '27' => 2688305, '28' => 1991344, '29' => 1954800, '30' => 3276675,
        '31' => 2789528, '32' => 3537190, '33' => 2172056, '34' => 2022374, '35' => 1485146,
        '36' => 1926870, '37' => 1570307,
    ];

    public function handle(): int
    {
        $path = $this->argument('path') ?: base_path('../data/inec-registered-voters/voter_info.csv');

        if (! is_file($path)) {
            throw new RuntimeException("Registered-voter CSV not found: {$path}");
        }

        $dryRun = (bool) $this->option('dry-run');
        $wanted = $this->readCsv($path);

        $units = DB::table('polling_units')->get(['id', 'ward_id', 'code', 'registered_voters']);
        $byNumericCode = [];
        $wardByUnitId = [];

        foreach ($units as $unit) {
            $numeric = $this->dbCodeToNumeric((string) $unit->code);
            if ($numeric === null) {
                continue;
            }
            $byNumericCode[$numeric] = $unit;
            $wardByUnitId[(int) $unit->id] = (int) $unit->ward_id;
        }

        $updates = [];
        $unchanged = 0;
        $missingInDb = 0;

        foreach ($wanted as $numericCode => $registered) {
            $unit = $byNumericCode[$numericCode] ?? null;
            if ($unit === null) {
                $missingInDb++;
                continue;
            }
            if ((int) $unit->registered_voters === $registered) {
                $unchanged++;
                continue;
            }
            $updates[(int) $unit->id] = $registered;
        }

        $this->info(sprintf(
            'CSV rows: %d | database polling units: %d | to update: %d | unchanged: %d | CSV codes missing in database: %d',
            count($wanted),
            $units->count(),
            count($updates),
            $unchanged,
            $missingInDb,
        ));

        if ($dryRun) {
            $this->info('Dry run: no changes written.');

            return self::SUCCESS;
        }

        if ($updates !== []) {
            $now = now()->toDateTimeString();
            DB::transaction(function () use ($updates, $now): void {
                $this->bulkUpdateRegistered('polling_units', 'id', $updates, $now);
                $this->bulkUpdateRegistered('polling_unit_boxes', 'polling_unit_id', $updates, $now, '"box_number" = \'01\'');
                $this->refreshWardTotals($now);
            });
            $this->info(sprintf('Updated %d polling units (and box-01 rows).', count($updates)));
        } else {
            $this->info('Registered-voter values already match the CSV; nothing updated.');
        }

        $this->reportStateTotals($wanted);

        return self::SUCCESS;
    }

    /**
     * @return array<string, int> numeric polling-unit code => registered voters
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open registered-voter CSV: {$path}");
        }

        try {
            $header = fgetcsv($handle);
            $codeIndex = array_search('polling_unit_code', $header ?: [], true);
            $registeredIndex = array_search('Registered_num', $header ?: [], true);

            if ($codeIndex === false || $registeredIndex === false) {
                throw new RuntimeException('CSV must contain polling_unit_code and Registered_num columns.');
            }

            $values = [];
            while (($row = fgetcsv($handle)) !== false) {
                $code = trim((string) ($row[$codeIndex] ?? ''));
                if ($code === '') {
                    continue;
                }
                $values[$code] = (int) round((float) ($row[$registeredIndex] ?? 0));
            }

            return $values;
        } finally {
            fclose($handle);
        }
    }

    private function dbCodeToNumeric(string $code): ?string
    {
        $parts = explode('-', $code);
        if (count($parts) !== 4) {
            return null;
        }

        $numericState = array_search(strtoupper($parts[0]), self::STATE_PREFIX_BY_NUMERIC_CODE, true);
        if ($numericState === false) {
            return null;
        }

        return sprintf('%s/%02d/%02d/%03d', $numericState, (int) $parts[1], (int) $parts[2], (int) $parts[3]);
    }

    /**
     * @param  array<int, int>  $updates  polling-unit id => registered voters
     */
    private function bulkUpdateRegistered(string $table, string $keyColumn, array $updates, string $now, ?string $extraWhere = null): void
    {
        foreach (array_chunk($updates, 500, true) as $chunk) {
            $ids = array_map('intval', array_keys($chunk));
            $cases = implode(' ', array_map(
                static fn (int $id, int $value): string => 'WHEN '.(int) $id.' THEN '.(int) $value,
                $ids,
                array_values($chunk),
            ));

            $where = $extraWhere !== null ? " AND {$extraWhere}" : '';
            $placeholders = implode(',', $ids);

            DB::statement(
                "UPDATE {$table} SET registered_voters = CASE {$keyColumn} {$cases} END, updated_at = ? WHERE {$keyColumn} IN ({$placeholders}){$where}",
                [$now],
            );
        }
    }

    private function refreshWardTotals(string $now): void
    {
        $sums = DB::table('polling_units')
            ->selectRaw('ward_id, COALESCE(SUM(registered_voters), 0) as total')
            ->groupBy('ward_id')
            ->pluck('total', 'ward_id');

        foreach (array_chunk($sums->all(), 500, true) as $chunk) {
            $ids = array_map('intval', array_keys($chunk));
            $cases = implode(' ', array_map(
                static fn (int $id, int $value): string => 'WHEN '.(int) $id.' THEN '.(int) $value,
                $ids,
                array_values($chunk),
            ));
            $placeholders = implode(',', $ids);

            DB::statement(
                "UPDATE wards SET registered_voters = CASE id {$cases} END, updated_at = ? WHERE id IN ({$placeholders})",
                [$now],
            );
        }
    }

    /**
     * @param  array<string, int>  $wanted
     */
    private function reportStateTotals(array $wanted): void
    {
        $csvTotals = [];
        foreach ($wanted as $code => $registered) {
            $state = substr($code, 0, 2);
            $csvTotals[$state] = ($csvTotals[$state] ?? 0) + $registered;
        }

        $this->line('');
        $this->line('State totals after sync (CSV total vs INEC 2023 published total):');
        foreach (self::INEC_2023_TOTALS as $state => $inecTotal) {
            $csvTotal = $csvTotals[$state] ?? 0;
            $difference = $csvTotal - $inecTotal;
            $suffix = $difference === 0 ? 'OK' : 'DIFFERS (source shortfall)';
            $this->line(sprintf('%s CSV=%d INEC2023=%d diff=%d %s', $state, $csvTotal, $inecTotal, $difference, $suffix));
        }
    }
}
