<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One running number per GSTIN, per document type, per financial year
        Schema::create('invoice_series', function (Blueprint $table) {
            $table->id();
            $table->string('gstin', 15);
            $table->string('prefix', 8);          // e.g. LPA, at most 8 so the full number fits 16 chars
            $table->string('doc_type', 10);       // invoice, credit
            $table->string('financial_year', 5);  // 26-27
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['gstin', 'doc_type', 'financial_year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->string('doc_type', 10)->default('invoice');
            $table->string('number', 16)->unique();
            $table->date('issue_date');
            $table->string('supplier_gstin', 15)->nullable();
            $table->string('supplier_state_code', 2);
            $table->string('buyer_name');
            $table->string('buyer_gstin', 15)->nullable();
            $table->string('place_of_supply', 2);
            $table->decimal('taxable_total', 12, 2);
            $table->decimal('cgst_total', 12, 2)->default(0);
            $table->decimal('sgst_total', 12, 2)->default(0);
            $table->decimal('igst_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);
            $table->foreignId('original_invoice_id')->nullable()->constrained('invoices')->nullOnDelete(); // for credit notes
            $table->timestamps();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->string('sac_code', 10);
            $table->decimal('quantity', 8, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('taxable_value', 12, 2);
            $table->decimal('gst_rate', 5, 2);
            $table->decimal('cgst', 12, 2)->default(0);
            $table->decimal('sgst', 12, 2)->default(0);
            $table->decimal('igst', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_series');
    }
};
