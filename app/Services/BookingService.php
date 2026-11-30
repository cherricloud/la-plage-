<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FolioCharge;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public const HOLD_MINUTES = 15;

    public function __construct(
        private InventoryService $inventory,
        private PricingService $pricing,
        private TaxService $tax,
    ) {}

    /**
     * Create a reservation from any source: website, front desk, or an OTA through the channel manager.
     *
     * $data: room_type_id, rate_plan_id, arrival, departure, adults, children, guest{...}, source,
     *        external_id?, status? (hold|confirmed), nightly_prices? (OTA sends its own), special_requests?
     */
    public function create(Property $property, array $data): Reservation
    {
        // An OTA can send the same booking twice; the second time we return what we already have.
        if (! empty($data['external_id'])) {
            $existing = Reservation::where('source', $data['source'])->where('external_id', $data['external_id'])->first();
            if ($existing) {
                return $existing;
            }
        }

        $type = RoomType::where('property_id', $property->id)->findOrFail($data['room_type_id']);
        $plan = RatePlan::where('room_type_id', $type->id)->findOrFail($data['rate_plan_id']);
        $adults = (int) ($data['adults'] ?? 2);
        $children = (int) ($data['children'] ?? 0);
        $fromOta = ! in_array($data['source'], ['website', 'front_desk', 'phone', 'whatsapp'], true);

        // OTAs have already sold the room at their price; we record it rather than re-quote it.
        $nightly = $data['nightly_prices']
            ?? $this->pricing->quote($plan, $data['arrival'], $data['departure'], $adults, $children, ! $fromOta)['nightly'];

        return DB::transaction(function () use ($property, $type, $plan, $data, $adults, $children, $nightly) {
            $this->inventory->reserve($type, $data['arrival'], $data['departure']);

            $guest = $this->upsertGuest($data['guest']);
            $status = $data['status'] ?? 'confirmed';

            $reservation = Reservation::create([
                'property_id' => $property->id,
                'guest_id' => $guest->id,
                'code' => $this->newCode(),
                'source' => $data['source'],
                'external_id' => $data['external_id'] ?? null,
                'status' => $status,
                'arrival' => $data['arrival'],
                'departure' => $data['departure'],
                'adults' => $adults,
                'children' => $children,
                'payment_mode' => $data['payment_mode'] ?? 'pay_at_property',
                'hold_expires_at' => $status === 'hold' ? now()->addMinutes(self::HOLD_MINUTES) : null,
                'special_requests' => $data['special_requests'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $reservation->rooms()->create([
                'room_type_id' => $type->id,
                'rate_plan_id' => $plan->id,
                'adults' => $adults,
                'children' => $children,
                'nightly_prices' => $nightly,
                'amount' => round(array_sum($nightly), 2),
            ]);

            foreach ($nightly as $date => $price) {
                $rate = $this->tax->accommodationRate((float) $price, $date);
                $reservation->charges()->create([
                    'type' => 'room',
                    'description' => "{$type->name} ({$plan->code})",
                    'service_date' => $date,
                    'quantity' => 1,
                    'unit_price' => $price,
                    'amount' => $price,
                    'sac_code' => '996311',
                    'gst_rate' => $rate,
                    'tax_amount' => $this->tax->tax((float) $price, $rate),
                ]);
            }

            $this->recalculate($reservation);
            AuditLog::record('reservation.created', $reservation, null, ['source' => $reservation->source, 'code' => $reservation->code]);

            return $reservation->fresh(['rooms', 'charges', 'guest']);
        });
    }

    public function confirm(Reservation $r): Reservation
    {
        if ($r->status !== 'hold') {
            return $r;
        }
        $r->update(['status' => 'confirmed', 'hold_expires_at' => null]);
        AuditLog::record('reservation.confirmed', $r);

        return $r;
    }

    public function cancel(Reservation $r, ?string $reason = null, string $status = 'cancelled'): Reservation
    {
        if (! in_array($r->status, ['hold', 'confirmed'], true)) {
            throw ValidationException::withMessages(['status' => "A {$r->status} reservation can't be cancelled."]);
        }

        return DB::transaction(function () use ($r, $reason, $status) {
            foreach ($r->rooms as $room) {
                $this->inventory->release($room->roomType, $r->arrival->toDateString(), $r->departure->toDateString());
            }
            $before = ['status' => $r->status];
            $r->update(['status' => $status, 'cancelled_at' => now(), 'cancel_reason' => $reason, 'hold_expires_at' => null]);
            AuditLog::record("reservation.{$status}", $r, $before, ['status' => $status, 'reason' => $reason]);

            return $r;
        });
    }

    /** Website holds that were never paid give their rooms back. */
    public function expireHolds(): int
    {
        $n = 0;
        Reservation::where('status', 'hold')->where('hold_expires_at', '<', now())->each(function ($r) use (&$n) {
            $this->cancel($r, 'Payment not completed in time', 'cancelled');
            $n++;
        });

        return $n;
    }

    public function checkIn(Reservation $r, int $roomId, array $idDetails = []): Reservation
    {
        if ($r->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => 'Only confirmed reservations can check in.']);
        }
        $line = $r->rooms()->firstOrFail();
        $room = Room::where('property_id', $r->property_id)->where('room_type_id', $line->room_type_id)->findOrFail($roomId);
        if ($room->housekeeping_status === 'out_of_order') {
            throw ValidationException::withMessages(['room_id' => "Room {$room->number} is out of order."]);
        }
        $occupied = Reservation::where('status', 'checked_in')
            ->whereHas('rooms', fn ($q) => $q->where('room_id', $room->id))->exists();
        if ($occupied) {
            throw ValidationException::withMessages(['room_id' => "Room {$room->number} is occupied."]);
        }

        $guest = $r->guest;
        if ($guest->isForeign() && empty($idDetails['passport_details'] ?? $guest->passport_details)) {
            throw ValidationException::withMessages(['passport_details' => 'Passport and visa details are needed for Form C.']);
        }
        if (! empty($idDetails)) {
            $guest->fill(array_intersect_key($idDetails, array_flip(['id_type', 'id_number', 'passport_details', 'nationality'])))->save();
        }

        $line->update(['room_id' => $room->id]);
        $r->update(['status' => 'checked_in', 'checked_in_at' => now()]);
        AuditLog::record('reservation.checked_in', $r, null, ['room' => $room->number]);

        return $r->fresh(['rooms.room', 'guest']);
    }

    public function checkOut(Reservation $r, bool $allowBalance = false): Reservation
    {
        if ($r->status !== 'checked_in') {
            throw ValidationException::withMessages(['status' => 'Only checked-in guests can check out.']);
        }
        $this->recalculate($r);
        if (! $allowBalance && $r->balance() > 0.009) {
            throw ValidationException::withMessages(['balance' => 'Balance due: ₹'.number_format($r->balance(), 2)]);
        }
        foreach ($r->rooms as $line) {
            if ($line->room_id) {
                Room::whereKey($line->room_id)->update(['housekeeping_status' => 'dirty']);
            }
        }
        $r->update(['status' => 'checked_out', 'checked_out_at' => now()]);
        AuditLog::record('reservation.checked_out', $r);

        return $r;
    }

    public function addCharge(Reservation $r, array $c): FolioCharge
    {
        $amount = round((float) $c['quantity'] * (float) $c['unit_price'], 2);
        $rate = (float) ($c['gst_rate'] ?? 18);
        $charge = $r->charges()->create([
            'type' => $c['type'],
            'description' => $c['description'],
            'service_date' => $c['service_date'] ?? now()->toDateString(),
            'quantity' => $c['quantity'],
            'unit_price' => $c['unit_price'],
            'amount' => $amount,
            'sac_code' => $c['sac_code'] ?? '996339',
            'gst_rate' => $rate,
            'tax_amount' => $this->tax->tax($amount, $rate),
            'created_by' => auth()->id(),
        ]);
        $this->recalculate($r);
        AuditLog::record('folio.charge_added', $r, null, $charge->only(['type', 'description', 'amount']));

        return $charge;
    }

    public function recordPayment(Reservation $r, array $p): Payment
    {
        $payment = $r->payments()->create([
            'method' => $p['method'],
            'status' => 'captured',
            'amount' => $p['amount'],
            'reference' => $p['reference'] ?? null,
            'gateway_order_id' => $p['gateway_order_id'] ?? null,
            'gateway_payment_id' => $p['gateway_payment_id'] ?? null,
            'recorded_by' => auth()->id(),
        ]);
        $this->recalculate($r);
        AuditLog::record('payment.recorded', $r, null, $payment->only(['method', 'amount', 'reference']));

        return $payment;
    }

    public function recalculate(Reservation $r): void
    {
        $charges = $r->charges()->get();
        $room = $charges->where('type', 'room')->sum('amount');
        $net = $charges->sum('amount');
        $tax = $charges->sum('tax_amount');
        $paid = $r->payments()->whereIn('status', ['captured', 'partially_refunded', 'refunded'])->get()
            ->sum(fn ($p) => (float) $p->amount - (float) $p->refunded_amount);

        $r->update([
            'room_total' => round($room, 2),
            'tax_total' => round($tax, 2),
            'grand_total' => round($net + $tax, 2),
            'paid_total' => round($paid, 2),
        ]);
    }

    private function upsertGuest(array $g): Guest
    {
        $guest = null;
        if (! empty($g['email'])) {
            $guest = Guest::where('email', strtolower($g['email']))->first();
        }
        if (! $guest && ! empty($g['phone'])) {
            $guest = Guest::where('phone', $g['phone'])->first();
        }
        $fields = array_filter([
            'first_name' => $g['first_name'] ?? null,
            'last_name' => $g['last_name'] ?? null,
            'email' => isset($g['email']) ? strtolower($g['email']) : null,
            'phone' => $g['phone'] ?? null,
            'nationality' => isset($g['nationality']) ? strtoupper($g['nationality']) : null,
            'company_name' => $g['company_name'] ?? null,
            'gstin' => isset($g['gstin']) ? strtoupper($g['gstin']) : null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($guest) {
            $guest->update($fields);

            return $guest;
        }

        return Guest::create($fields + ['first_name' => 'Guest']);
    }

    private function newCode(): string
    {
        do {
            $code = 'LP-'.strtoupper(Str::random(6));
        } while (Reservation::where('code', $code)->exists());

        return $code;
    }
}
