<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('base_occupancy')->default(2);
            $table->unsignedSmallInteger('max_adults')->default(2);
            $table->unsignedSmallInteger('max_children')->default(0);
            $table->unsignedSmallInteger('max_occupancy')->default(2);
            $table->decimal('base_price', 10, 2)->default(0);
            $table->decimal('extra_adult_price', 10, 2)->default(0);
            $table->decimal('extra_child_price', 10, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('legacy_id', 32)->nullable()->index(); // id in the current laplage.in backend
            $table->timestamps();
            $table->unique(['property_id', 'slug']);
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('floor', 20)->nullable();
            $table->string('housekeeping_status', 20)->default('clean'); // clean, dirty, inspected, out_of_order
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['property_id', 'number']);
        });

        Schema::create('rate_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 20); // EP, CP, MAP, NRF
            $table->string('meal_plan', 10)->default('EP');
            $table->boolean('is_refundable')->default(true);
            $table->unsignedSmallInteger('free_cancel_days')->default(2);
            // Derived plans follow a parent: price = parent + amount, or parent * (1 + percent/100)
            $table->foreignId('parent_rate_plan_id')->nullable()->constrained('rate_plans')->nullOnDelete();
            $table->string('derive_type', 10)->nullable(); // amount, percent
            $table->decimal('derive_value', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['room_type_id', 'code']);
        });

        // Price and restrictions per rate plan per night
        Schema::create('daily_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_plan_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('price', 10, 2)->nullable(); // null = fall back to base/derived
            $table->unsignedSmallInteger('min_stay')->default(1);
            $table->unsignedSmallInteger('max_stay')->nullable();
            $table->boolean('closed_to_arrival')->default(false);
            $table->boolean('closed_to_departure')->default(false);
            $table->boolean('stop_sell')->default(false);
            $table->timestamps();
            $table->unique(['rate_plan_id', 'date']);
        });

        // One row per room type per night. Locked during every booking.
        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('total');
            $table->unsignedSmallInteger('sold')->default(0);
            $table->unsignedSmallInteger('blocked')->default(0);
            $table->timestamps();
            $table->unique(['room_type_id', 'date']);
        });

        // GST slabs, dated so a rate change is data, not code
        Schema::create('tax_rules', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20)->default('accommodation');
            $table->string('sac_code', 10)->default('996311');
            $table->decimal('min_amount', 10, 2)->default(0); // per unit per night, inclusive
            $table->decimal('max_amount', 10, 2)->nullable();  // inclusive, null = no upper bound
            $table->decimal('rate', 5, 2);                     // total GST %, split CGST/SGST or IGST
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['tax_rules', 'inventory', 'daily_rates', 'rate_plans', 'rooms', 'room_types'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
