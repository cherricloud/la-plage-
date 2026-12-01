<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\PricingService;
use App\Services\CashfreeService;
use App\Services\RazorpayService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Server-rendered booking pages for laplage.in. Google sees full HTML, and they run on cPanel PHP hosting.
 */
class BookingPageController extends Controller
{
    public function __construct(
        private InventoryService $inventory,
        private PricingService $pricing,
        private BookingService $bookings,
        private RazorpayService $razorpay,
    ) {}

    private function stay(Request $request): array
    {
        $arrival = $request->date('arrival') ?? CarbonImmutable::now('Asia/Kolkata')->addDay();
        $departure = $request->date('departure') ?? CarbonImmutable::parse($arrival)->addDays(2);
        if ($departure <= $arrival) {
            $departure = CarbonImmutable::parse($arrival)->addDay();
        }

        return [
            'arrival' => CarbonImmutable::parse($arrival)->toDateString(),
            'departure' => CarbonImmutable::parse($departure)->toDateString(),
            'adults' => max(1, min(20, (int) $request->input('adults', 2))),
            'children' => max(0, min(20, (int) $request->input('children', 0))),
        ];
    }

    /** /book: every stay that is free for the dates, cheapest offer first. */
    public function search(Request $request)
    {
        $s = $this->stay($request);
        $tooEarly = $s['arrival'] < CarbonImmutable::now('Asia/Kolkata')->toDateString();
        $results = [];

        if (! $tooEarly) {
            $types = RoomType::where('is_active', true)->whereHas('property', fn ($q) => $q->where('is_active', true))
                ->with(['property', 'ratePlans' => fn ($q) => $q->where('is_active', true)])->orderBy('sort_order')->get();
            foreach ($types as $t) {
                if ($this->inventory->available($t, $s['arrival'], $s['departure']) < 1) {
                    continue;
                }
                $offers = $this->offers($t, $s);
                if ($offers) {
                    $results[] = ['type' => $t, 'offers' => $offers, 'from' => min(array_column($offers, 'total'))];
                }
            }
            usort($results, fn ($a, $b) => $a['from'] <=> $b['from']);
        }

        return view('book.search', ['s' => $s, 'results' => $results, 'tooEarly' => $tooEarly, 'nights' => CarbonImmutable::parse($s['arrival'])->diffInDays($s['departure'])]);
    }

    /** /stays/{slug}: one stay with a date picker and live prices. */
    public function stayPage(Request $request, string $slug)
    {
        $type = RoomType::where('slug', $slug)->where('is_active', true)->with('property', 'ratePlans')->firstOrFail();
        $s = $this->stay($request);
        $free = $this->inventory->available($type, $s['arrival'], $s['departure']) > 0;

        return view('book.stay', ['type' => $type, 's' => $s, 'offers' => $free ? $this->offers($type, $s) : [], 'free' => $free]);
    }

    /** Old /roomdetails?id=… links keep working with a permanent redirect. */
    public function legacyRoom(Request $request)
    {
        $type = RoomType::where('legacy_id', (string) $request->query('id'))->first();

        return $type ? redirect()->route('stay', $type->slug, 301) : redirect('/book', 301);
    }

    public function guestForm(Request $request, string $slug, int $plan)
    {
        $type = RoomType::where('slug', $slug)->with('property')->firstOrFail();
        $ratePlan = $type->ratePlans()->findOrFail($plan);
        $s = $this->stay($request);
        try {
            $quote = $this->pricing->quote($ratePlan, $s['arrival'], $s['departure'], $s['adults'], $s['children']);
        } catch (ValidationException $e) {
            return redirect()->route('stay', [$slug] + $s)->withErrors($e->errors());
        }

        return view('book.guest', ['type' => $type, 'plan' => $ratePlan, 's' => $s, 'quote' => $quote]);
    }

    public function hold(Request $request, string $slug, int $plan)
    {
        $type = RoomType::where('slug', $slug)->with('property')->firstOrFail();
        $data = $request->validate([
            'arrival' => 'required|date|after_or_equal:today',
            'departure' => 'required|date|after:arrival',
            'adults' => 'required|integer|min:1|max:20',
            'children' => 'nullable|integer|min:0|max:20',
            'first_name' => 'required|string|max:80',
            'last_name' => 'nullable|string|max:80',
            'email' => 'required|email',
            'phone' => ['required', 'regex:/^\+?[0-9 ]{10,15}$/'],
            'company_name' => 'nullable|string|max:120',
            'gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/i'],
            'special_requests' => 'nullable|string|max:1000',
        ]);

        $r = $this->bookings->create($type->property, [
            'room_type_id' => $type->id, 'rate_plan_id' => $plan,
            'arrival' => $data['arrival'], 'departure' => $data['departure'],
            'adults' => $data['adults'], 'children' => $data['children'] ?? 0,
            'guest' => collect($data)->only(['first_name', 'last_name', 'email', 'phone', 'company_name', 'gstin'])->all(),
            'special_requests' => $data['special_requests'] ?? null,
            'source' => 'website', 'status' => 'hold', 'payment_mode' => 'prepaid',
        ]);
        $request->session()->put('booking_'.$r->code, true);

        return redirect()->route('book.pay', $r->code);
    }

    public function pay(Request $request, string $code)
    {
        $r = $this->ownBooking($request, $code);
        if ($r->status !== 'hold') {
            return redirect()->route('book.done', $code);
        }
        $order = config('services.payments.gateway') === 'razorpay'
            ? $this->razorpay->createOrder($r)
            : app(CashfreeService::class)->createOrder($r);

        return view('book.pay', ['r' => $r->load('rooms.roomType.property', 'guest'), 'order' => $order]);
    }

    /** Cashfree sends the guest back here; we check with Cashfree before showing "confirmed". */
    public function returned(Request $request, string $code, CashfreeService $cashfree)
    {
        $r = $this->ownBooking($request, $code);
        $orderId = (string) $request->query('order_id');
        if ($orderId && $r->payments()->where('method', 'cashfree')->where('gateway_order_id', $orderId)->exists()) {
            try {
                $cashfree->sync($orderId);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if ($r->fresh()->status === 'hold') {
            return redirect()->route('book.pay', $code)->withErrors(['payment' => 'The payment did not complete. You can try again.']);
        }

        return redirect()->route('book.done', $code);
    }

    public function done(Request $request, string $code)
    {
        return view('book.done', ['r' => $this->ownBooking($request, $code)->load('rooms.roomType.property', 'guest')]);
    }

    private function ownBooking(Request $request, string $code): Reservation
    {
        abort_unless($request->session()->has('booking_'.$code), 404);

        return Reservation::where('code', $code)->firstOrFail();
    }

    private function offers(RoomType $t, array $s): array
    {
        $out = [];
        foreach ($t->ratePlans->where('is_active', true) as $plan) {
            try {
                $q = $this->pricing->quote($plan, $s['arrival'], $s['departure'], $s['adults'], $s['children']);
                $out[] = ['plan' => $plan, 'total' => $q['total'], 'nightly' => $q['nightly']];
            } catch (ValidationException $e) {
                // ruled out by min stay, stop sell or occupancy
            }
        }

        return $out;
    }
}
