<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('acronym', 16)->unique();
            $table->string('color', 9)->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->string('ideology', 120)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
