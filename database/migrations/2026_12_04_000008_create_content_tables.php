<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_citations', function (Blueprint $table) {
            $table->id();
            $table->string('outlet', 120);
            $table->string('title');
            $table->text('url');
            $table->date('published_at')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 64)->default('general')->index();
            $table->string('question');
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('candidate_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('election_candidate_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('credit', 200)->nullable();
            $table->string('license', 120)->nullable();
            $table->text('source_url')->nullable();
            $table->boolean('is_approved')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_photos');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('media_citations');
    }
};
