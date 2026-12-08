<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('states', function (Blueprint $table) {
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_record_id', 64)->nullable()->index();
        });

        Schema::table('lgas', function (Blueprint $table) {
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_record_id', 64)->nullable()->index();
        });

        Schema::table('wards', function (Blueprint $table) {
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_record_id', 64)->nullable()->index();
        });

        Schema::table('polling_units', function (Blueprint $table) {
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_record_id', 64)->nullable()->index();
        });

        Schema::create('polling_unit_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polling_unit_id')->constrained()->cascadeOnDelete();
            $table->string('box_number', 8);
            $table->string('name', 160)->nullable();
            $table->unsignedInteger('registered_voters')->nullable();
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_record_id', 64)->nullable()->index();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();

            $table->unique(['polling_unit_id', 'box_number']);
        });

        Schema::table('result_submissions', function (Blueprint $table) {
            $table->string('box_number', 8)->default('01')->after('polling_unit_id');
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['polling_unit_id', 'box_number']);
        });

        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->string('box_number', 8)->default('01')->after('polling_unit_id');
            $table->foreignId('data_source_id')->nullable()->constrained()->nullOnDelete();
            $table->dropUnique(['election_id', 'polling_unit_id', 'party_id']);
            $table->unique(['election_id', 'polling_unit_id', 'box_number', 'party_id']);
            $table->index(['election_id', 'polling_unit_id', 'box_number']);
        });
    }

    public function down(): void
    {
        Schema::table('polling_unit_results', function (Blueprint $table) {
            $table->dropUnique(['election_id', 'polling_unit_id', 'box_number', 'party_id']);
            $table->dropIndex(['election_id', 'polling_unit_id', 'box_number']);
            $table->dropConstrainedForeignId('data_source_id');
            $table->dropColumn('box_number');
            $table->unique(['election_id', 'polling_unit_id', 'party_id']);
        });

        Schema::table('result_submissions', function (Blueprint $table) {
            $table->dropIndex(['polling_unit_id', 'box_number']);
            $table->dropConstrainedForeignId('data_source_id');
            $table->dropColumn('box_number');
        });

        Schema::dropIfExists('polling_unit_boxes');

        foreach (['states', 'lgas', 'wards', 'polling_units'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('data_source_id');
                $table->dropColumn('source_record_id');
            });
        }
    }
};
