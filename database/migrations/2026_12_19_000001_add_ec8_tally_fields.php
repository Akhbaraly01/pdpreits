<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            $table->unsignedInteger('accredited_voters')->nullable()->after('units_reported');
            $table->unsignedInteger('ballot_papers_issued')->nullable()->after('accredited_voters');
            $table->unsignedInteger('unused_ballot_papers')->nullable()->after('ballot_papers_issued');
            $table->unsignedInteger('spoiled_ballot_papers')->nullable()->after('unused_ballot_papers');
            $table->unsignedInteger('rejected_votes')->nullable()->after('spoiled_ballot_papers');
            $table->unsignedInteger('total_valid_votes')->nullable()->after('rejected_votes');
            $table->json('candidate_votes')->nullable()->after('total_valid_votes');
            $table->json('candidate_agents')->nullable()->after('candidate_votes');
            $table->string('presiding_officer_name', 160)->nullable()->after('candidate_agents');
            $table->timestamp('result_announced_at')->nullable()->after('presiding_officer_name');
            $table->decimal('gps_latitude', 10, 7)->nullable()->after('result_announced_at');
            $table->decimal('gps_longitude', 10, 7)->nullable()->after('gps_latitude');
        });
    }

    public function down(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            $table->dropColumn([
                'accredited_voters',
                'ballot_papers_issued',
                'unused_ballot_papers',
                'spoiled_ballot_papers',
                'rejected_votes',
                'total_valid_votes',
                'candidate_votes',
                'candidate_agents',
                'presiding_officer_name',
                'result_announced_at',
                'gps_latitude',
                'gps_longitude',
            ]);
        });
    }
};
