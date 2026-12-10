<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('role_expires_at')->nullable()->index();
        });

        Schema::table('user_permissions', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role_expires_at');
        });

        Schema::table('user_permissions', function (Blueprint $table): void {
            $table->dropColumn('expires_at');
        });
    }
};
