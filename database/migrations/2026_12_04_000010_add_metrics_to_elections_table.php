<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->unsignedBigInteger('registered_voters')->nullable();
            $table->unsignedBigInteger('accredited_voters')->nullable();
            $table->unsignedBigInteger('total_votes_cast')->nullable();
            $table->unsignedBigInteger('valid_votes')->nullable();
            $table->unsignedBigInteger('rejected_votes')->nullable();
            $table->unsignedInteger('total_units')->nullable();
            $table->unsignedInteger('reporting_units')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->dropColumn([
                'registered_voters', 'accredited_voters', 'total_votes_cast',
                'valid_votes', 'rejected_votes', 'total_units', 'reporting_units',
            ]);
        });
    }
};
