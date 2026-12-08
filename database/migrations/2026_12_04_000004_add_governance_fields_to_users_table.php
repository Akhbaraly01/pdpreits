<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('viewer')->index();
            $table->string('status', 24)->default('active')->index();
            $table->string('phone', 32)->nullable();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('party_id');
            $table->dropColumn(['role', 'status', 'phone', 'last_login_at']);
        });
    }
};
