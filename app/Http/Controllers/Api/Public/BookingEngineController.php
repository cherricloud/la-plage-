<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** What laplage.in calls: search stays, then hold one while the guest pays. */
class BookingEngineController extends Controller
{
    public function __construct(private InventoryService $inventory, private PricingService $pricing, private BookingService $bookings) {}

    public function search(Request $request)
    {
        $data = $request->validate([
            'arrival' => 'required|date|after_or_equal:today',
            'departure' => 'required|date|after:arrival',
            'adults' => 'required|integer|min:1|max:20',
            'children' => 'nullable|integer|min:0|max:20',
            'property' => 'nullable|string', // slug; all properties if absent
        ]);
        $props = Property::where('is_active', true)->when($data['property'] ?? null, fn ($q, $s) => $q->where('slug', $s))
            ->with(['roomTypes' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'), 'roomTypes.ratePlans' => fn ($q) => $q->where('is_active', true)])->get();

        $results = [];
        foreach ($props as $p) {
            foreach ($p->roomTypes as $t) {
                if ($this->inventory->available($t, $data['arrival'], $data['departure']) < 1) {
                    continue;
                }
                $offers = [];
                foreach ($t->ratePlans as $plan) {
                    try {
                        $q = $this->pricing->quote($plan, $data['arrival'], $data['departure'], (int) $data['adults'], (int) ($data['children'] ?? 0));
                        $offers[] = ['rate_plan_id' => $plan->id, 'name' => $plan->name, 'refundable' => $plan->is_refundable, 'total' => $q['total'], 'nightly' => $q['nightly']];
                    } catch (ValidationException) {
                        // Restriction or occupancy rules out this plan
                    }
                }
                if ($offers) {
                    $results[] = ['property' => $p->only(['name', 'slug']), 'room_type' => $t->only(['id', 'name', 'slug', 'max_occupancy']), 'offers' => $offers];
                }
            }
        }

        return ['arrival' => $data['arrival'], 'departure' => $data['departure'], 'results' => $results];
    }

    /** Holds the stay for 15 minutes. Razorpay payment confirms it (next phase). */
    public function hold(Request $request, string $slug)
    {
        $property = Property::where('slug', $slug)->where('is_active', true)->firstOrFail();
        $data = $request->validate([
            'room_type_id' => 'required|integer',
            'rate_plan_id' => 'required|integer',
            'arrival' => 'required|date|after_or_equal:today',
            'departure' => 'required|date|after:arrival',
            'adults' => 'required|integer|min:1|max:20',
            'children' => 'nullable|integer|min:0|max:20',
            'guest.first_name' => 'required|string|max:80',
            'guest.last_name' => 'nullable|string|max:80',
            'guest.email' => 'required|email',
            'guest.phone' => 'required|string|max:20',
            'guest.company_name' => 'nullable|string|max:120',
            'guest.gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/i'],
            'special_requests' => 'nullable|string|max:1000',
        ]);
        $r = $this->bookings->create($property, $data + ['source' => 'website', 'status' => 'hold', 'payment_mode' => 'prepaid']);

        return response()->json([
            'code' => $r->code,
            'status' => $r->status,
            'hold_expires_at' => $r->hold_expires_at,
            'room_total' => $r->room_total,
            'tax_total' => $r->tax_total,
            'grand_total' => $r->grand_total,
        ], 201);
    }
}
