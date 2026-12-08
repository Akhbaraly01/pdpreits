<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Geographic placement — drives every scoped query in the console.
            $table->foreignId('state_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
            $table->foreignId('lga_id')->nullable()->after('state_id')->constrained()->nullOnDelete();
            $table->foreignId('ward_id')->nullable()->after('lga_id')->constrained()->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->after('ward_id')->constrained()->nullOnDelete();

            // Supervisor chain (who reports to whom).
            $table->foreignId('supervisor_id')->nullable()->after('polling_unit_id')->constrained('users')->nullOnDelete();

            // Enrollment profile.
            $table->string('first_name', 80)->nullable()->after('name');
            $table->string('middle_name', 80)->nullable()->after('first_name');
            $table->string('surname', 80)->nullable()->after('middle_name');
            $table->string('gender', 16)->nullable()->after('surname');
            $table->date('date_of_birth')->nullable()->after('gender');
            $table->string('alternate_phone', 32)->nullable()->after('phone');
            $table->string('whatsapp_phone', 32)->nullable()->after('alternate_phone');
            $table->string('nin', 20)->nullable()->after('whatsapp_phone');
            $table->string('pvc_number', 32)->nullable()->after('nin');
            $table->string('staff_id', 32)->nullable()->unique()->after('pvc_number');
            $table->string('designation', 80)->nullable()->after('staff_id');

            // Residential address.
            $table->string('address_line', 255)->nullable()->after('designation');
            $table->string('city', 96)->nullable()->after('address_line');
            $table->string('address_state', 64)->nullable()->after('city');
            $table->string('postal_code', 16)->nullable()->after('address_state');

            // Emergency contact.
            $table->string('emergency_contact_name', 120)->nullable()->after('postal_code');
            $table->string('emergency_contact_phone', 32)->nullable()->after('emergency_contact_name');
            $table->string('emergency_contact_relationship', 48)->nullable()->after('emergency_contact_phone');

            // Enrollment workflow + credential delivery.
            $table->string('enrollment_status', 24)->default('active')->index()->after('status');
            $table->string('credential_channel', 16)->default('email')->after('enrollment_status');
            $table->string('avatar_path', 255)->nullable()->after('credential_channel');
            $table->foreignId('enrolled_by')->nullable()->after('avatar_path')->constrained('users')->nullOnDelete();
            $table->timestamp('enrolled_at')->nullable()->after('enrolled_by');
            $table->timestamp('invited_at')->nullable()->after('enrolled_at');
            $table->text('notes')->nullable()->after('invited_at');

            $table->index(['state_id', 'lga_id', 'ward_id'], 'users_geo_scope_index');
            $table->index(['role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_geo_scope_index');
            $table->dropIndex(['role', 'status']);

            foreach ([
                'state_id', 'lga_id', 'ward_id', 'polling_unit_id', 'supervisor_id',
                'enrolled_by',
            ] as $column) {
                $table->dropConstrainedForeignId($column);
            }

            $table->dropColumn([
                'first_name', 'middle_name', 'surname', 'gender', 'date_of_birth',
                'alternate_phone', 'whatsapp_phone', 'nin', 'pvc_number', 'staff_id',
                'designation', 'address_line', 'city', 'address_state', 'postal_code',
                'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
                'enrollment_status', 'credential_channel', 'avatar_path', 'enrolled_at',
                'invited_at', 'notes',
            ]);
        });
    }
};
