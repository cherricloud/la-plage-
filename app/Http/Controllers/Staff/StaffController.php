<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Api\Admin\CalendarController;
use App\Http\Controllers\Api\Admin\HousekeepingController;
use App\Http\Controllers\Api\Admin\InvoiceController;
use App\Http\Controllers\Api\Admin\ReservationController;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\RazorpayService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Server-rendered staff screens. Every action goes through the same API controllers
 * (same validation, same services, same audit log), then redirects back with a message.
 */
class StaffController extends Controller
{
    public function __construct(
        private ReservationController $reservations,
        private CalendarController $calendar,
        private HousekeepingController $housekeeping,
        private InvoiceController $invoices,
    ) {}

    /** After login: go to the first property this user can see. */
    public function home(Request $request)
    {
        $ids = $request->user()->propertyIds();
        abort_if(empty($ids), 403, 'Your login has no property yet. Ask the owner to add you to one.');
        $property = Property::whereIn('id', $ids)->orderBy('name')->first();

        return redirect()->route('staff.today', $property);
    }

    public function today(Request $request, Property $property)
    {
        $board = $this->reservations->today($request, $property);
        $types = $property->roomTypes()->where('is_active', true)->get();
        $from = $board['date'];
        $to = CarbonImmutable::parse($from)->addDay()->toDateString();
        $inventory = app(\App\Services\InventoryService::class);
        $free = $types->mapWithKeys(fn ($t) => [$t->name => $inventory->available($t, $from, $to)]);

        return view('staff.today', ['property' => $property, 'board' => $board, 'free' => $free]);
    }

    public function reservations(Request $request, Property $property)
    {
        $list = $this->reservations->index($request, $property);

        return view('staff.reservations', ['property' => $property, 'list' => $list]);
    }

    public function newReservation(Property $property)
    {
        $types = $property->roomTypes()->where('is_active', true)->with('ratePlans')->orderBy('sort_order')->get();

        return view('staff.new', ['property' => $property, 'types' => $types]);
    }

    public function storeReservation(Request $request, Property $property)
    {
        // The form sends one "plan" field: the rate plan id; the room type comes from it.
        $plan = \App\Models\RatePlan::where('property_id', $property->id)->find($request->integer('rate_plan_id'));
        $request->merge(['room_type_id' => $plan?->room_type_id]);
        $r = $this->reservations->store($request, $property)->getData();

        return redirect()->route('staff.reservation', [$property, $r->id])->with('ok', "Booking {$r->code} created.");
    }

    public function showReservation(Property $property, Reservation $reservation)
    {
        $r = $this->reservations->show($property, $reservation);
        $rooms = $property->rooms()->where('is_active', true)->orderBy('number')->get();

        return view('staff.reservation', ['property' => $property, 'r' => $r, 'rooms' => $rooms]);
    }

    /** check-in, check-out, cancel, charge, payment, invoice: same rules as the API. */
    public function act(Request $request, Property $property, Reservation $reservation, string $action)
    {
        $abilities = ['check-in' => 'front_desk', 'check-out' => 'front_desk', 'charge' => 'front_desk', 'cancel' => 'reservations', 'payment' => 'payments', 'invoice' => 'invoices'];
        abort_unless(isset($abilities[$action]), 404);
        abort_unless($request->user()->canAt($abilities[$action], $property->id), 403, 'Your role cannot do this.');

        match ($action) {
            'check-in' => $this->reservations->checkIn($request, $property, $reservation),
            'check-out' => $this->reservations->checkOut($request, $property, $reservation),
            'cancel' => $this->reservations->cancel($request, $property, $reservation),
            'charge' => $this->reservations->addCharge($request, $property, $reservation),
            'payment' => $this->reservations->addPayment($request, $property, $reservation),
            'invoice' => $this->invoices->store($property, $reservation),
        };
        $done = ['check-in' => 'Checked in.', 'check-out' => 'Checked out.', 'cancel' => 'Booking cancelled.', 'charge' => 'Charge added.', 'payment' => 'Payment recorded.', 'invoice' => 'GST invoice issued.'];

        return back()->with('ok', $done[$action]);
    }

    public function refund(Request $request, Property $property, Payment $payment, RazorpayService $rzp)
    {
        abort_unless($payment->reservation->property_id == $property->id, 404);
        $amount = (float) $request->validate(['amount' => 'required|numeric|min:1'])['amount'];
        $rzp->refund($payment, $amount);

        return back()->with('ok', 'Refund sent to Razorpay.');
    }

    public function invoice(Property $property, Invoice $invoice)
    {
        return view('staff.invoice', ['inv' => $this->invoices->show($property, $invoice)]);
    }

    public function creditNote(Property $property, Invoice $invoice)
    {
        $note = $this->invoices->credit($property, $invoice)->getData();

        return back()->with('ok', "Credit note {$note->number} issued.");
    }

    public function calendar(Request $request, Property $property)
    {
        $from = $request->date('from')?->toDateString() ?? now('Asia/Kolkata')->toDateString();
        $request->merge(['from' => $from, 'to' => CarbonImmutable::parse($from)->addDays(14)->toDateString()]);
        $grid = $this->calendar->show($request, $property);

        return view('staff.calendar', ['property' => $property, 'grid' => $grid, 'from' => $from]);
    }

    public function updateCalendar(Request $request, Property $property)
    {
        // Empty form fields mean "leave as is"
        $request->replace(collect($request->all())->reject(fn ($v) => $v === null || $v === '')->all());
        foreach (['closed_to_arrival', 'closed_to_departure', 'stop_sell'] as $flag) {
            if ($request->has($flag)) {
                $request->merge([$flag => $request->input($flag) === '1']);
            }
        }
        $n = $this->calendar->update($request, $property)['updated_nights'];

        return back()->with('ok', "Updated {$n} nights. OTAs will get the change on the next sync.");
    }

    public function housekeeping(Property $property)
    {
        return view('staff.housekeeping', ['property' => $property, 'rooms' => $this->housekeeping->index($property)]);
    }

    public function updateRoom(Request $request, Property $property, Room $room)
    {
        $this->housekeeping->update($request, $property, $room);

        return back()->with('ok', "Room {$room->number} updated.");
    }

    public function registerCsv(Request $request, Property $property)
    {
        $rows = $this->invoices->register($request, $property);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Type', 'Number', 'Date', 'Buyer', 'Buyer GSTIN', 'Place of supply', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total']);
        foreach ($rows as $i) {
            fputcsv($out, [$i->doc_type, $i->number, $i->issue_date, $i->buyer_name, $i->buyer_gstin, $i->place_of_supply, $i->taxable_total, $i->cgst_total, $i->sgst_total, $i->igst_total, $i->grand_total]);
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="gst-register-'.$property->slug.'-'.$request->input('month').'.csv"',
        ]);
    }
}
