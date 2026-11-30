<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the booking pages show: photos, amenities and the short facts line
        Schema::table('room_types', function (Blueprint $table) {
            $table->string('subtitle')->nullable()->after('name');
            $table->json('photos')->nullable()->after('description');
            $table->json('amenities')->nullable()->after('photos');
            $table->string('bed_info', 80)->nullable()->after('amenities');
            $table->string('size_label', 40)->nullable()->after('bed_info');
        });
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn(['subtitle', 'photos', 'amenities', 'bed_info', 'size_label']);
        });
    }
};
