<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->foreignId('polling_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->decimal('gps_latitude', 10, 7)->nullable();
            $table->decimal('gps_longitude', 10, 7)->nullable();
            $table->string('device_id', 120)->nullable();
            $table->unsignedInteger('accredited_voters')->nullable();
            $table->unsignedInteger('total_valid_votes')->nullable();
            $table->unsignedInteger('rejected_votes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->index(['election_id', 'status']);
            $table->index(['polling_unit_id', 'election_id']);
        });

        Schema::create('polling_unit_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->foreignId('polling_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained('result_submissions')->nullOnDelete();
            $table->unsignedInteger('votes')->default(0);
            $table->string('verification_status', 24)->default('pending')->index();
            $table->timestamp('reported_at')->nullable();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->unique(['election_id', 'polling_unit_id', 'party_id']);
            $table->index(['election_id', 'party_id']);
        });

        Schema::create('evidence_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->nullable()->constrained('result_submissions')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64)->index();
            $table->decimal('gps_latitude', 10, 7)->nullable();
            $table->decimal('gps_longitude', 10, 7)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });

        Schema::create('verification_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('result_submissions')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 24)->index();
            $table->json('checks')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['submission_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_reviews');
        Schema::dropIfExists('evidence_files');
        Schema::dropIfExists('polling_unit_results');
        Schema::dropIfExists('result_submissions');
    }
};
