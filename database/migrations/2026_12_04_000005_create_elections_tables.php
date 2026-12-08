<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elections', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 120)->unique();
            $table->string('type', 40)->index();
            $table->date('election_date')->nullable();
            $table->string('status', 24)->default('upcoming')->index();
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->index(['status', 'election_date']);
        });

        Schema::create('election_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('slug', 160);
            $table->string('running_mate', 160)->nullable();
            $table->string('photo_path')->nullable();
            $table->text('bio')->nullable();
            $table->unsignedBigInteger('declared_votes')->nullable();
            $table->foreignId('results_source_id')->nullable()->constrained('data_sources')->nullOnDelete();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->unique(['election_id', 'party_id', 'state_id']);
            $table->index(['election_id', 'state_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('election_candidates');
        Schema::dropIfExists('elections');
    }
};
