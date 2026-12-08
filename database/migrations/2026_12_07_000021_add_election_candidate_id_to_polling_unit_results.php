<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->foreignId('election_candidate_id')
                ->nullable()
                ->after('party_id')
                ->constrained('election_candidates')
                ->nullOnDelete();

            $table->index(['election_id', 'election_candidate_id'], 'pur_election_candidate_index');
        });
    }

    public function down(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->dropIndex('pur_election_candidate_index');
            $table->dropConstrainedForeignId('election_candidate_id');
        });
    }
};
