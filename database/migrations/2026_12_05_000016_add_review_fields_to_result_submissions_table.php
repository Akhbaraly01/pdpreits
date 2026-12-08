<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('result_submissions', function (Blueprint $table) {
            $table->string('rejection_reason')->nullable()->after('notes');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete()->after('submitted_by');
            $table->timestamp('reviewed_at')->nullable()->after('reported_at');
            $table->string('review_notes')->nullable()->after('reviewed_at');
            $table->index(['submitted_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('result_submissions', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'reviewed_by', 'reviewed_at', 'review_notes']);
            $table->dropIndex(['submitted_by', 'status']);
        });
    }
};
