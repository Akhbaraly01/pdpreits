<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            $table->unsignedInteger('total_units')->nullable()->after('polling_unit_id');
            $table->unsignedInteger('units_reported')->nullable()->after('total_units');
        });
    }

    public function down(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            $table->dropColumn(['total_units', 'units_reported']);
        });
    }
};
