<?php

namespace App\Services;

use App\Models\DailyRate;
use App\Models\RatePlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Validation\ValidationException;

class PricingService
{
    /**
     * Base price for one night on a rate plan, before extra-guest charges and tax.
     * Order: the night's own price, else the parent plan's price adjusted, else the room type's base price.
     */
    public function nightlyBase(RatePlan $plan, string $date, int $depth = 0): float
    {
        $own = DailyRate::where('rate_plan_id', $plan->id)->whereDate('date', $date)->value('price');
        if ($own !== null) {
            return (float) $own;
        }

        if ($plan->parent_rate_plan_id && $depth < 3) {
            $parent = $plan->parent()->first();
            $base = $this->nightlyBase($parent, $date, $depth + 1);

            return round(match ($plan->derive_type) {
                'percent' => $base * (1 + (float) $plan->derive_value / 100),
                'amount' => $base + (float) $plan->derive_value,
                default => $base,
            }, 2);
        }

        return (float) $plan->roomType->base_price;
    }

    /**
     * Price a stay and check the plan's restrictions. Returns nightly prices keyed by date.
     *
     * @return array{nightly: array<string,float>, total: float}
     */
    public function quote(RatePlan $plan, string $arrival, string $departure, int $adults, int $children, bool $enforceRestrictions = true): array
    {
        $type = $plan->roomType;
        $in = CarbonImmutable::parse($arrival);
        $out = CarbonImmutable::parse($departure);
        $nights = (int) $in->diffInDays($out);

        if ($nights < 1) {
            throw ValidationException::withMessages(['departure' => 'Departure must be after arrival.']);
        }
        if ($adults + $children > $type->max_occupancy || $adults > $type->max_adults) {
            throw ValidationException::withMessages(['adults' => "{$type->name} sleeps at most {$type->max_occupancy} guests."]);
        }

        if ($enforceRestrictions) {
            $this->checkRestrictions($plan, $in, $out, $nights);
        }

        $extraAdults = max(0, $adults - $type->base_occupancy);
        $extraChildren = max(0, $children - max(0, $type->base_occupancy - $adults));
        $extras = $extraAdults * (float) $type->extra_adult_price + $extraChildren * (float) $type->extra_child_price;

        $nightly = [];
        foreach (CarbonPeriod::create($in, $out->subDay()) as $day) {
            $d = $day->toDateString();
            $nightly[$d] = round($this->nightlyBase($plan, $d) + $extras, 2);
        }

        return ['nightly' => $nightly, 'total' => round(array_sum($nightly), 2)];
    }

    private function checkRestrictions(RatePlan $plan, CarbonImmutable $in, CarbonImmutable $out, int $nights): void
    {
        $rows = DailyRate::where('rate_plan_id', $plan->id)
            ->whereBetween('date', [$in->toDateString(), $out->toDateString()])
            ->get()->keyBy(fn ($r) => $r->date->toDateString());

        $first = $rows->get($in->toDateString());
        if ($first?->closed_to_arrival) {
            throw ValidationException::withMessages(['arrival' => 'Arrivals are closed on '.$in->toFormattedDateString().'.']);
        }
        if ($first && $nights < $first->min_stay) {
            throw ValidationException::withMessages(['departure' => "Minimum stay from this date is {$first->min_stay} nights."]);
        }
        if ($first && $first->max_stay && $nights > $first->max_stay) {
            throw ValidationException::withMessages(['departure' => "Maximum stay from this date is {$first->max_stay} nights."]);
        }
        if ($rows->get($out->toDateString())?->closed_to_departure) {
            throw ValidationException::withMessages(['departure' => 'Departures are closed on '.$out->toFormattedDateString().'.']);
        }
        foreach ($rows as $date => $r) {
            if ($r->stop_sell && $date < $out->toDateString()) {
                throw ValidationException::withMessages(['arrival' => 'This rate is not on sale for '.$date.'.']);
            }
        }
    }
}
