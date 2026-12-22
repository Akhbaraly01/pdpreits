<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the election race/district columns from their former vendor
 * prefix to the APM REITS prefix. Data-preserving renames only; the
 * 2026_12_07_000022 migration (add_neis_race_columns) already ran in
 * existing databases and is left untouched.
 */
return new class extends Migration
{
    private array $renames = [
        'neis_race_id' => 'apm_race_id',
        'neis_senatorial_district_id' => 'apm_senatorial_district_id',
        'neis_federal_constituency_id' => 'apm_federal_constituency_id',
        'neis_state_constituency_id' => 'apm_state_constituency_id',
    ];

    public function up(): void
    {
        Schema::table('elections', function (Blueprint $table): void {
            foreach ($this->renames as $from => $to) {
                if (Schema::hasColumn('elections', $from) && ! Schema::hasColumn('elections', $to)) {
                    $table->renameColumn($from, $to);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('elections', function (Blueprint $table): void {
            foreach ($this->renames as $from => $to) {
                if (Schema::hasColumn('elections', $to) && ! Schema::hasColumn('elections', $from)) {
                    $table->renameColumn($to, $from);
                }
            }
        });
    }
};
