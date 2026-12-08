<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discrepancy_reports', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->foreignId('state_id')->nullable()->constrained('states')->nullOnDelete();
            $table->foreignId('lga_id')->nullable()->constrained('lgas')->nullOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained('result_submissions')->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reported_by_name', 160)->nullable();
            $table->string('reported_by_email', 160)->nullable();
            $table->text('description');
            $table->json('agent_reported_votes')->nullable();
            $table->json('inec_reported_votes')->nullable();
            $table->json('evidence_files')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('resolution', 24)->nullable()->comment('confirmed, dismissed, partially_confirmed');
            $table->timestamps();

            $table->index(['status', 'resolution']);
            $table->index(['election_id', 'polling_unit_id']);
            $table->index(['reported_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discrepancy_reports');
    }
};
