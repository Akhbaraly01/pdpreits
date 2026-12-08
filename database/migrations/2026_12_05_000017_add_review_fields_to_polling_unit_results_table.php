<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete()->after('submission_id');
            $table->timestamp('reviewed_at')->nullable()->after('reported_at');
            $table->text('review_notes')->nullable()->after('reviewed_at');
            $table->index(['submission_id', 'verification_status']);
        });
    }

    public function down(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->dropColumn(['reviewed_by', 'reviewed_at', 'review_notes']);
            $table->dropIndex(['submission_id', 'verification_status']);
        });
    }
};
