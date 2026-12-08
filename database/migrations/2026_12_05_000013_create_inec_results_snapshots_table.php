<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inec_results_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->foreignId('polling_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('inec_votes')->default(0);
            $table->timestamp('inec_retrieved_at')->nullable();
            $table->string('inec_source_url', 500)->nullable();
            $table->timestamps();

            $table->unique(['election_id', 'polling_unit_id', 'party_id']);
            $table->index(['election_id', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inec_results_snapshots');
    }
};
