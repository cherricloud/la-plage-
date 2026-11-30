<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clears tables left behind if an earlier run of this migration stopped half way (MySQL DDL is not transactional)
        $this->down();

        // A property's link to a channel manager (Channex or Aiosell)
        Schema::create('channel_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);                 // channex, aiosell
            $table->string('external_property_id', 64)->nullable();
            $table->text('credentials')->nullable();        // encrypted
            $table->string('status', 20)->default('draft'); // draft, testing, live, paused
            $table->timestamp('last_full_sync_at')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'provider']);
        });

        // Our room type / rate plan  <->  the provider's ids
        Schema::create('channel_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->string('local_type', 20);  // room_type, rate_plan
            $table->unsignedBigInteger('local_id');
            $table->string('external_id', 64);
            $table->timestamps();
            $table->unique(['channel_connection_id', 'local_type', 'local_id'], 'channel_mappings_local_unique'); // default name is over MySQL's 64-char limit
        });

        // Outbox: every rate / availability / restriction change waits here until the provider accepts it
        Schema::create('channel_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);        // availability, rates, restrictions, full_sync
            $table->unsignedBigInteger('room_type_id')->nullable();
            $table->unsignedBigInteger('rate_plan_id')->nullable();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('status', 20)->default('pending'); // pending, sent, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->useCurrent();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
        });

        // Push / pull log shown on the channel screen
        Schema::create('channel_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 4);   // push, pull
            $table->string('kind', 20);
            $table->boolean('ok');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['channel_logs', 'channel_outbox', 'channel_mappings', 'channel_connections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
