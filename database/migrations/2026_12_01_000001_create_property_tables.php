<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            // Owners see every property; everyone else only the properties in property_user.
            $table->boolean('is_owner')->default(false)->after('password');
            $table->boolean('is_active')->default(true)->after('is_owner');
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address_line')->nullable();
            $table->string('city')->default('Puducherry');
            $table->string('state')->default('Puducherry');
            $table->string('state_code', 2)->default('34'); // GST state code
            $table->string('pincode', 10)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('legal_name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('timezone')->default('Asia/Kolkata');
            $table->time('check_in_time')->default('13:00');
            $table->time('check_out_time')->default('11:00');
            $table->string('currency', 3)->default('INR');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('property_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // manager, front_desk, housekeeping, accountant
            $table->timestamps();
            $table->unique(['property_id', 'user_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('property_user');
        Schema::dropIfExists('properties');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['phone', 'is_owner', 'is_active']));
    }
};
