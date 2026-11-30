<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    public function store(Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);

        return response()->json($this->invoices->issue($reservation), 201);
    }

    public function show(Property $property, Invoice $invoice)
    {
        abort_unless($invoice->property_id == $property->id, 404);

        return $invoice->load(['lines', 'property', 'reservation.guest']);
    }

    public function credit(Property $property, Invoice $invoice)
    {
        abort_unless($invoice->property_id == $property->id && $invoice->doc_type === 'invoice', 404);

        return response()->json($this->invoices->creditNote($invoice), 201);
    }

    /** Monthly GST register for the CA: one row per invoice or credit note. */
    public function register(Request $request, Property $property)
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);

        return Invoice::where('property_id', $property->id)
            ->where('issue_date', 'like', $data['month'].'%')
            ->orderBy('issue_date')->orderBy('number')
            ->get(['doc_type', 'number', 'issue_date', 'buyer_name', 'buyer_gstin', 'place_of_supply', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'grand_total']);
    }
}
