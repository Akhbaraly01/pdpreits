<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact snapshots recorded at submission/upload time: the submitting
 * agent's name/phone and the presiding officer's phone, alongside the
 * existing presiding_officer_name. (The former per-party polling-agent
 * names are superseded by these first-class fields.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('collation_forms', 'agent_name')) {
                $table->string('agent_name', 160)->nullable();
            }
            if (! Schema::hasColumn('collation_forms', 'agent_phone')) {
                $table->string('agent_phone', 32)->nullable();
            }
            if (! Schema::hasColumn('collation_forms', 'presiding_officer_phone')) {
                $table->string('presiding_officer_phone', 32)->nullable();
            }
        });

        Schema::table('result_submissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('result_submissions', 'agent_phone')) {
                $table->string('agent_phone', 32)->nullable();
            }
            if (! Schema::hasColumn('result_submissions', 'presiding_officer_phone')) {
                $table->string('presiding_officer_phone', 32)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('collation_forms', function (Blueprint $table): void {
            $table->dropColumn(['agent_name', 'agent_phone', 'presiding_officer_phone']);
        });

        Schema::table('result_submissions', function (Blueprint $table): void {
            $table->dropColumn(['agent_phone', 'presiding_officer_phone']);
        });
    }
};
