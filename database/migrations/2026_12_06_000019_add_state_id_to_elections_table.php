<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->foreignId('state_id')
                ->nullable()
                ->after('type')
                ->constrained('states')
                ->nullOnDelete();
        });

        DB::table('elections')
            ->whereIn('type', ['governorship', 'state_assembly'])
            ->orderBy('id')
            ->eachById(function (object $election): void {
                $stateIds = DB::table('election_candidates')
                    ->where('election_id', $election->id)
                    ->whereNotNull('state_id')
                    ->distinct()
                    ->pluck('state_id');

                if ($stateIds->count() === 1) {
                    DB::table('elections')
                        ->where('id', $election->id)
                        ->update(['state_id' => $stateIds->first()]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('state_id');
        });
    }
};
