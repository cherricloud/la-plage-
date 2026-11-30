<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\BookingService;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    /** List by date window, status or search text. Used by the front-desk list and the tape chart. */
    public function index(Request $request, Property $property)
    {
        $q = $property->reservations()->with(['guest:id,first_name,last_name,phone,email', 'rooms.room:id,number', 'rooms.roomType:id,name']);
        if ($request->filled('from')) {
            $q->where('departure', '>', $request->date('from')->toDateString());
        }
        if ($request->filled('to')) {
            $q->where('arrival', '<', $request->date('to')->toDateString());
        }
        if ($request->filled('status')) {
            $q->whereIn('status', explode(',', $request->string('status')));
        }
        if ($request->filled('search')) {
            $s = '%'.$request->string('search').'%';
            $q->where(fn ($w) => $w->where('code', 'like', $s)->orWhere('external_id', 'like', $s)
                ->orWhereHas('guest', fn ($g) => $g->where('first_name', 'like', $s)->orWhere('last_name', 'like', $s)->orWhere('phone', 'like', $s)));
        }

        return $q->orderBy('arrival')->paginate(100);
    }

    /** Today board: arrivals, departures, in-house. */
    public function today(Request $request, Property $property)
    {
        $today = $request->date('date')?->toDateString() ?? now('Asia/Kolkata')->toDateString();
        $base = fn () => $property->reservations()->with(['guest:id,first_name,last_name,phone', 'rooms.room:id,number', 'rooms.roomType:id,name']);

        return [
            'date' => $today,
            'arrivals' => $base()->where('arrival', $today)->whereIn('status', ['confirmed', 'checked_in'])->get(),
            'departures' => $base()->where('departure', $today)->whereIn('status', ['checked_in', 'checked_out'])->get(),
            'in_house' => $base()->where('status', 'checked_in')->get(),
        ];
    }

    public function show(Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);

        return $reservation->load(['guest', 'rooms.room', 'rooms.roomType', 'rooms.ratePlan', 'charges', 'payments', 'invoices']);
    }

    /** Walk-in, phone or WhatsApp booking made at the front desk. */
    public function store(Request $request, Property $property)
    {
        $data = $request->validate([
            'room_type_id' => 'required|integer',
            'rate_plan_id' => 'required|integer',
            'arrival' => 'required|date',
            'departure' => 'required|date|after:arrival',
            'adults' => 'required|integer|min:1|max:20',
            'children' => 'nullable|integer|min:0|max:20',
            'source' => 'required|in:front_desk,phone,whatsapp',
            'guest.first_name' => 'required|string|max:80',
            'guest.last_name' => 'nullable|string|max:80',
            'guest.phone' => 'required|string|max:20',
            'guest.email' => 'nullable|email',
            'guest.nationality' => 'nullable|string|size:2',
            'guest.company_name' => 'nullable|string|max:120',
            'guest.gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/i'],
            'nightly_prices' => 'nullable|array',
            'special_requests' => 'nullable|string|max:1000',
        ]);
        if (isset($data['nightly_prices']) && ! $request->user()->canAt('rates', $property->id)) {
            abort(403, 'Only managers can override prices.');
        }

        return response()->json($this->bookings->create($property, $data), 201);
    }

    public function cancel(Request $request, Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);
        $data = $request->validate(['reason' => 'nullable|string|max:200', 'no_show' => 'boolean']);

        return $this->bookings->cancel($reservation, $data['reason'] ?? null, ($data['no_show'] ?? false) ? 'no_show' : 'cancelled');
    }

    public function checkIn(Request $request, Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);
        $data = $request->validate([
            'room_id' => 'required|integer',
            'id_type' => 'nullable|in:aadhaar,passport,driving_licence,voter_id',
            'id_number' => 'nullable|string|max:40',
            'nationality' => 'nullable|string|size:2',
            'passport_details' => 'nullable|array',
            'passport_details.passport_number' => 'required_with:passport_details|string',
            'passport_details.visa_number' => 'nullable|string',
            'passport_details.arrived_in_india' => 'nullable|date',
        ]);

        return $this->bookings->checkIn($reservation, $data['room_id'], collect($data)->except('room_id')->filter()->all());
    }

    public function checkOut(Request $request, Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);
        $allow = $request->boolean('allow_balance') && $request->user()->canAt('refunds', $property->id);

        return $this->bookings->checkOut($reservation, $allow);
    }

    public function addCharge(Request $request, Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);
        $data = $request->validate([
            'type' => 'required|in:extra_bed,food,laundry,transport,other',
            'description' => 'required|string|max:120',
            'quantity' => 'required|numeric|min:0.01',
            'unit_price' => 'required|numeric|min:0',
            'gst_rate' => 'nullable|numeric|in:0,5,12,18,28',
            'sac_code' => 'nullable|string|max:10',
            'service_date' => 'nullable|date',
        ]);

        return response()->json($this->bookings->addCharge($reservation, $data), 201);
    }

    public function addPayment(Request $request, Property $property, Reservation $reservation)
    {
        abort_unless($reservation->property_id == $property->id, 404);
        $data = $request->validate([
            'method' => 'required|in:cash,upi,card,bank_transfer,ota',
            'amount' => 'required|numeric|min:1',
            'reference' => 'nullable|string|max:80',
        ]);

        return response()->json($this->bookings->recordPayment($reservation, $data), 201);
    }
}
