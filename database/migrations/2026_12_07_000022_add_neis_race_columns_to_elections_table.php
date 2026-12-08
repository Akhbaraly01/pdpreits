<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->unsignedInteger('neis_race_id')->nullable()->unique()->after('state_id');
            $table->string('district_name', 160)->nullable()->after('neis_race_id');
            $table->unsignedInteger('neis_senatorial_district_id')->nullable()->after('district_name');
            $table->unsignedInteger('neis_federal_constituency_id')->nullable()->after('neis_senatorial_district_id');
            $table->unsignedInteger('neis_state_constituency_id')->nullable()->after('neis_federal_constituency_id');
        });
    }

    public function down(): void
    {
        Schema::table('elections', function (Blueprint $table) {
            $table->dropUnique(['neis_race_id']);
            $table->dropColumn([
                'neis_race_id',
                'district_name',
                'neis_senatorial_district_id',
                'neis_federal_constituency_id',
                'neis_state_constituency_id',
            ]);
        });
    }
};
