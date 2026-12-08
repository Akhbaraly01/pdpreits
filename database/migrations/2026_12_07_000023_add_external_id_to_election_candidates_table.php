<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('election_candidates', function (Blueprint $table) {
            $table->string('external_id', 64)->nullable()->after('election_id');
            $table->index(['election_id', 'party_id'], 'election_candidates_election_party_index');
        });

        Schema::table('election_candidates', function (Blueprint $table) {
            $table->dropUnique(['election_id', 'party_id', 'state_id']);
            $table->unique(['election_id', 'external_id'], 'election_candidates_election_external_unique');
        });
    }

    public function down(): void
    {
        Schema::table('election_candidates', function (Blueprint $table) {
            $table->dropUnique('election_candidates_election_external_unique');
            $table->unique(['election_id', 'party_id', 'state_id']);
            $table->dropIndex('election_candidates_election_party_index');
            $table->dropColumn('external_id');
        });
    }
};
