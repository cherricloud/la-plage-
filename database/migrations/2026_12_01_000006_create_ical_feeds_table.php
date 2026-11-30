<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Free calendar sync with an OTA listing: we read their calendar link, they read ours
        Schema::create('ical_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);              // airbnb, booking_com, agoda, other
            $table->text('import_url')->nullable();     // encrypted: the link holds a secret token
            $table->string('export_token', 48)->unique();
            $table->timestamp('last_synced_at')->nullable();
            $table->unsignedSmallInteger('last_event_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['room_type_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ical_feeds');
    }
};
