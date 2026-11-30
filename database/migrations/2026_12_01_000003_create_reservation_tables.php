<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 20)->nullable()->index();
            $table->string('nationality', 2)->default('IN');
            $table->string('company_name')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('billing_state_code', 2)->nullable();
            $table->string('id_type', 20)->nullable();      // aadhaar, passport, driving_licence, voter_id
            $table->text('id_number')->nullable();          // encrypted cast
            $table->text('passport_details')->nullable();   // encrypted JSON for Form C
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();           // LP-XXXXXX shown to guests
            $table->string('source', 20);                   // website, front_desk, phone, whatsapp, airbnb, booking_com, agoda, mmt, goibibo, expedia
            $table->string('external_id', 64)->nullable();  // OTA booking id
            $table->string('status', 20);                   // hold, confirmed, checked_in, checked_out, cancelled, no_show
            $table->date('arrival');
            $table->date('departure');
            $table->unsignedSmallInteger('adults')->default(2);
            $table->unsignedSmallInteger('children')->default(0);
            $table->decimal('room_total', 12, 2)->default(0);  // before tax
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->string('payment_mode', 20)->default('pay_at_property'); // prepaid, part_paid, pay_at_property, ota_collect
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->text('special_requests')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'external_id']);
            $table->index(['property_id', 'arrival']);
            $table->index(['property_id', 'status']);
        });

        Schema::create('reservation_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('rate_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('adults')->default(2);
            $table->unsignedSmallInteger('children')->default(0);
            $table->json('nightly_prices'); // {"2026-12-24": 8500.00, ...} before tax
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('folio_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);           // room, extra_bed, food, laundry, transport, other, discount
            $table->string('description');
            $table->date('service_date');
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);     // taxable value
            $table->string('sac_code', 10)->nullable();
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->foreignId('invoice_id')->nullable(); // set when invoiced
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);          // razorpay, upi, cash, card, bank_transfer, ota
            $table->string('status', 20);          // created, captured, failed, refunded, partially_refunded
            $table->decimal('amount', 12, 2);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('gateway_order_id', 64)->nullable()->index();
            $table->string('gateway_payment_id', 64)->nullable()->unique();
            $table->string('reference')->nullable();
            $table->json('gateway_payload')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payments', 'folio_charges', 'reservation_rooms', 'reservations', 'guests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
