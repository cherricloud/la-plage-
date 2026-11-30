<?php

namespace App\Services;

use App\Models\TaxRule;

class TaxService
{
    /**
     * GST % for one unit for one night at this price, on that date.
     * Slabs live in tax_rules so a rate change is a data change. Confirm slabs with your CA.
     */
    public function accommodationRate(float $pricePerNight, string $date): float
    {
        $rule = TaxRule::where('category', 'accommodation')
            ->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
            ->where('min_amount', '<=', $pricePerNight)
            ->where(fn ($q) => $q->whereNull('max_amount')->orWhere('max_amount', '>=', $pricePerNight))
            ->orderByDesc('effective_from')
            ->first();

        return $rule ? (float) $rule->rate : 0.0;
    }

    public function tax(float $amount, float $rate): float
    {
        return round($amount * $rate / 100, 2);
    }

    /**
     * Accommodation is supplied where the property is, so it is always CGST + SGST of that state.
     *
     * @return array{cgst: float, sgst: float, igst: float}
     */
    public function split(float $tax): array
    {
        $half = round($tax / 2, 2);

        return ['cgst' => $half, 'sgst' => round($tax - $half, 2), 'igst' => 0.0];
    }
}
