<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collation_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_id')->constrained()->cascadeOnDelete();
            $table->string('level', 16);
            $table->string('ec8_type', 8);
            $table->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lga_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope_name', 160)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('file_path', 255);
            $table->string('original_name', 160);
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64);
            $table->text('notes')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['election_id', 'level']);
            $table->index('sha256');
            $table->index(['state_id', 'lga_id', 'ward_id', 'polling_unit_id'], 'collation_forms_scope_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collation_forms');
    }
};
