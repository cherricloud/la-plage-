<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceSeries;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(private TaxService $tax) {}

    /** Indian financial year label for a date, e.g. 2026-11-30 => "26-27". */
    public static function financialYear(CarbonImmutable $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return sprintf('%02d-%02d', $start % 100, ($start + 1) % 100);
    }

    /**
     * Next number for this GSTIN's series, e.g. "LPA/26-27/00042" (16 characters at most, never reused).
     * The series row is locked, so two front desks can't get the same number.
     */
    public function nextNumber(string $gstin, string $prefix, string $docType, CarbonImmutable $date): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $prefix), 0, 4));
        $fy = self::financialYear($date);
        if ($docType === 'credit') {
            $prefix = substr($prefix, 0, 3).'C';
        }

        InvoiceSeries::query()->insertOrIgnore([
            'gstin' => $gstin, 'prefix' => $prefix, 'doc_type' => $docType, 'financial_year' => $fy,
            'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $series = InvoiceSeries::where(['gstin' => $gstin, 'doc_type' => $docType, 'financial_year' => $fy])->lockForUpdate()->first();
        $series->increment('last_number');

        return sprintf('%s/%s/%05d', $series->prefix, $fy, $series->last_number);
    }

    /** Invoice every charge on the folio that isn't invoiced yet. */
    public function issue(Reservation $r, ?string $prefix = null): Invoice
    {
        return DB::transaction(function () use ($r, $prefix) {
            $charges = $r->charges()->whereNull('invoice_id')->lockForUpdate()->get();
            if ($charges->isEmpty()) {
                throw ValidationException::withMessages(['charges' => 'Nothing left to invoice on this reservation.']);
            }
            $property = $r->property;
            $guest = $r->guest;
            $today = CarbonImmutable::now('Asia/Kolkata');

            $invoice = Invoice::create([
                'property_id' => $property->id,
                'reservation_id' => $r->id,
                'doc_type' => 'invoice',
                'number' => $this->nextNumber($property->gstin ?? 'UNREGISTERED', $prefix ?? $this->defaultPrefix($property->slug), 'invoice', $today),
                'issue_date' => $today->toDateString(),
                'supplier_gstin' => $property->gstin,
                'supplier_state_code' => $property->state_code,
                'buyer_name' => $guest->company_name ?: $guest->fullName(),
                'buyer_gstin' => $guest->gstin,
                'place_of_supply' => $property->state_code,
                'taxable_total' => 0, 'grand_total' => 0,
            ]);

            $tot = ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            foreach ($charges as $c) {
                $split = $this->tax->split((float) $c->tax_amount);
                $invoice->lines()->create([
                    'description' => $c->description.($c->type === 'room' ? ' · '.$c->service_date->format('d M Y') : ''),
                    'sac_code' => $c->sac_code ?? '996311',
                    'quantity' => $c->quantity,
                    'unit_price' => $c->unit_price,
                    'taxable_value' => $c->amount,
                    'gst_rate' => $c->gst_rate,
                    'cgst' => $split['cgst'], 'sgst' => $split['sgst'], 'igst' => $split['igst'],
                    'total' => round((float) $c->amount + (float) $c->tax_amount, 2),
                ]);
                $tot['taxable'] += (float) $c->amount;
                foreach (['cgst', 'sgst', 'igst'] as $k) {
                    $tot[$k] += $split[$k];
                }
                $c->update(['invoice_id' => $invoice->id]);
            }

            $invoice->update([
                'taxable_total' => round($tot['taxable'], 2),
                'cgst_total' => round($tot['cgst'], 2),
                'sgst_total' => round($tot['sgst'], 2),
                'igst_total' => round($tot['igst'], 2),
                'grand_total' => round($tot['taxable'] + $tot['cgst'] + $tot['sgst'] + $tot['igst'], 2),
            ]);
            AuditLog::record('invoice.issued', $r, null, ['number' => $invoice->number]);

            return $invoice->load('lines');
        });
    }

    /** Cancel an invoice the GST way: a credit note for the full amount, and the charges become invoiceable again. */
    public function creditNote(Invoice $original): Invoice
    {
        return DB::transaction(function () use ($original) {
            $today = CarbonImmutable::now('Asia/Kolkata');
            $prefix = strtok($original->number, '/');
            $credit = $original->replicate(['number', 'issue_date', 'doc_type']);
            $credit->fill([
                'doc_type' => 'credit',
                'number' => $this->nextNumber($original->supplier_gstin ?? 'UNREGISTERED', $prefix, 'credit', $today),
                'issue_date' => $today->toDateString(),
                'original_invoice_id' => $original->id,
            ])->save();
            foreach ($original->lines as $line) {
                $credit->lines()->create($line->only(['description', 'sac_code', 'quantity', 'unit_price', 'taxable_value', 'gst_rate', 'cgst', 'sgst', 'igst', 'total']));
            }
            $original->reservation->charges()->where('invoice_id', $original->id)->update(['invoice_id' => null]);
            AuditLog::record('invoice.credit_note', $original->reservation, null, ['original' => $original->number, 'credit' => $credit->number]);

            return $credit->load('lines');
        });
    }

    private function defaultPrefix(string $slug): string
    {
        $parts = preg_split('/[-_ ]+/', $slug);

        return strtoupper(substr(implode('', array_map(fn ($p) => $p[0] ?? '', $parts)), 0, 4)) ?: 'INV';
    }
}
