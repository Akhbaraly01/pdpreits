<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('result_submissions', function (Blueprint $table) {
            $table->unsignedInteger('registered_voters')->nullable()->after('device_id');
            $table->unsignedInteger('ballot_papers_issued')->nullable()->after('registered_voters');
            $table->unsignedInteger('unused_ballot_papers')->nullable()->after('ballot_papers_issued');
            $table->unsignedInteger('spoiled_ballot_papers')->nullable()->after('unused_ballot_papers');
            $table->unsignedInteger('total_used_ballot_papers')->nullable()->after('spoiled_ballot_papers');
            $table->string('presiding_officer_name', 160)->nullable()->after('total_used_ballot_papers');
            $table->timestamp('result_announced_at')->nullable()->after('presiding_officer_name');
        });

        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->string('agent_name', 160)->nullable()->after('votes');
        });
    }

    public function down(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->dropColumn('agent_name');
        });

        Schema::table('result_submissions', function (Blueprint $table) {
            $table->dropColumn([
                'registered_voters',
                'ballot_papers_issued',
                'unused_ballot_papers',
                'spoiled_ballot_papers',
                'total_used_ballot_papers',
                'presiding_officer_name',
                'result_announced_at',
            ]);
        });
    }
};
