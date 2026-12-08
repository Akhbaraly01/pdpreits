<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_scopes', function (Blueprint $table) {
            $table->id();
            $table->enum('holder_type', ['role', 'user'])->index();
            $table->string('holder_id', 60)->index();
            $table->string('permission', 120)->index();
            $table->enum('scope', ['global', 'own', 'vendor', 'state', 'lga', 'ward', 'polling_unit', 'domain'])->default('global');
            $table->string('scope_value', 255)->nullable()->index();
            $table->timestamps();

            $table->unique(['holder_type', 'holder_id', 'permission']);
        });

        // Add metadata column to audit_logs if not exists (ip_address already exists)
        if (! Schema::hasColumn('audit_logs', 'metadata')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->json('metadata')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_scopes');
        if (Schema::hasColumn('audit_logs', 'metadata')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropColumn('metadata');
            });
        }
    }
};
