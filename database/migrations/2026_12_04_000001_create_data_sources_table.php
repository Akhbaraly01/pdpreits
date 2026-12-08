<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('publisher');
            $table->text('url')->nullable();
            $table->date('published_at')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->string('reliability', 24)->default('unverified')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sources');
    }
};
