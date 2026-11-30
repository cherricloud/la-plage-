<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\ChannelLog;
use App\Models\ChannelOutbox;
use App\Models\DailyRate;
use App\Models\Inventory;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\PricingService;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/** Sends queued changes out and brings OTA bookings in, for whichever provider a property uses. */
class ChannelGateway
{
    public function __construct(
        private BookingService $bookings,
        private InventoryService $inventory,
        private PricingService $pricing,
    ) {}

    public function provider(ChannelConnection $c): ChannelProvider
    {
        return match ($c->provider) {
            'channex' => app(ChannexProvider::class),
            default => throw new InvalidArgumentException("No adapter for {$c->provider} yet."),
        };
    }

    /** Process pending outbox rows. Failed rows retry with growing delays (1, 2, 4 ... 60 min). */
    public function pushPending(int $limit = 50): int
    {
        $done = 0;
        $rows = ChannelOutbox::with('connection.mappings')->where('status', 'pending')
            ->where('available_at', '<=', now())->orderBy('id')->limit($limit)->get();

        foreach ($rows as $row) {
            $c = $row->connection;
            try {
                $this->pushRow($c, $row);
                $row->update(['status' => 'sent', 'attempts' => $row->attempts + 1, 'last_error' => null]);
                ChannelLog::create(['channel_connection_id' => $c->id, 'direction' => 'push', 'kind' => $row->kind, 'ok' => true, 'summary' => "{$row->date_from->toDateString()} to {$row->date_to->toDateString()}"]);
                $done++;
            } catch (Throwable $e) {
                $attempts = $row->attempts + 1;
                $row->update([
                    'attempts' => $attempts,
                    'last_error' => substr($e->getMessage(), 0, 1000),
                    'available_at' => now()->addMinutes(min(60, 2 ** ($attempts - 1))),
                    'status' => $attempts >= 12 ? 'failed' : 'pending',
                ]);
                ChannelLog::create(['channel_connection_id' => $c->id, 'direction' => 'push', 'kind' => $row->kind, 'ok' => false, 'summary' => substr($e->getMessage(), 0, 500)]);
            }
        }

        return $done;
    }

    private function pushRow(ChannelConnection $c, ChannelOutbox $row): void
    {
        $from = $row->date_from->toDateString();
        $to = $row->date_to->toDateString();
        $types = $row->room_type_id ? RoomType::whereKey($row->room_type_id)->get() : RoomType::where('property_id', $c->property_id)->get();

        if (in_array($row->kind, ['availability', 'full_sync'], true)) {
            $values = [];
            foreach ($types as $t) {
                $ext = $c->externalId('room_type', $t->id);
                if (! $ext) {
                    continue;
                }
                $this->inventory->ensureRows($t, $from, $to);
                foreach (Inventory::where('room_type_id', $t->id)->where('date', '>=', $from)->where('date', '<', $to)->get() as $inv) {
                    $values[] = ['external_room_type_id' => $ext, 'date' => $inv->date->toDateString(), 'availability' => $inv->available()];
                }
            }
            if ($values) {
                $this->provider($c)->pushAvailability($c, $values);
            }
        }

        if (in_array($row->kind, ['rates', 'restrictions', 'full_sync'], true)) {
            $plans = $row->rate_plan_id ? RatePlan::whereKey($row->rate_plan_id)->get() : RatePlan::whereIn('room_type_id', $types->pluck('id'))->get();
            $values = [];
            foreach ($plans as $p) {
                $ext = $c->externalId('rate_plan', $p->id);
                if (! $ext) {
                    continue;
                }
                $rows = DailyRate::where('rate_plan_id', $p->id)->where('date', '>=', $from)->where('date', '<', $to)->get()->keyBy(fn ($r) => $r->date->toDateString());
                foreach (CarbonPeriod::create($from, \Carbon\CarbonImmutable::parse($to)->subDay()) as $day) {
                    $d = $day->toDateString();
                    $r = $rows->get($d);
                    $values[] = [
                        'external_rate_plan_id' => $ext, 'date' => $d,
                        'rate' => $this->pricing->nightlyBase($p, $d),
                        'min_stay' => $r->min_stay ?? 1,
                        'closed_to_arrival' => (bool) ($r->closed_to_arrival ?? false),
                        'closed_to_departure' => (bool) ($r->closed_to_departure ?? false),
                        'stop_sell' => (bool) ($r->stop_sell ?? false),
                    ];
                }
            }
            if ($values) {
                $this->provider($c)->pushRates($c, $values);
            }
        }
    }

    /** Bring in OTA bookings for one connection and acknowledge each one we saved. */
    public function pullBookings(ChannelConnection $c): int
    {
        $c->loadMissing('mappings', 'property');
        $provider = $this->provider($c);
        $saved = 0;

        foreach ($provider->pullBookings($c) as $b) {
            try {
                DB::transaction(function () use ($c, $b) {
                    $source = $this->sourceFor($b['ota']);
                    $existing = Reservation::where('source', $source)->where('external_id', $b['external_id'])->first();

                    if ($b['status'] === 'cancelled') {
                        if ($existing && in_array($existing->status, ['hold', 'confirmed'], true)) {
                            $this->bookings->cancel($existing, 'Cancelled on '.$b['ota']);
                        }

                        return;
                    }
                    if ($existing && $b['status'] === 'modified') {
                        // Simplest safe handling: release the old stay and book the new one under the same OTA id.
                        $this->bookings->cancel($existing, 'Modified on '.$b['ota']);
                        $existing->update(['external_id' => $existing->external_id.'#'.$existing->id]);
                    } elseif ($existing) {
                        return;
                    }

                    $typeId = $c->mappings->first(fn ($m) => $m->local_type === 'room_type' && $m->external_id === $b['external_room_type_id'])?->local_id;
                    $planId = $c->mappings->first(fn ($m) => $m->local_type === 'rate_plan' && $m->external_id === $b['external_rate_plan_id'])?->local_id
                        ?? RatePlan::where('room_type_id', $typeId)->value('id');

                    $this->bookings->create($c->property, [
                        'room_type_id' => $typeId,
                        'rate_plan_id' => $planId,
                        'arrival' => $b['arrival'],
                        'departure' => $b['departure'],
                        'adults' => $b['adults'],
                        'children' => $b['children'],
                        'nightly_prices' => $b['nightly_prices'] ?: null,
                        'guest' => $b['guest'],
                        'source' => $source,
                        'external_id' => $b['external_id'],
                        'status' => 'confirmed',
                        'payment_mode' => 'ota_collect',
                    ]);
                });
                $provider->acknowledge($c, $b['revision_id']);
                ChannelLog::create(['channel_connection_id' => $c->id, 'direction' => 'pull', 'kind' => 'booking', 'ok' => true, 'summary' => "{$b['ota']} {$b['external_id']} {$b['status']}"]);
                $saved++;
            } catch (Throwable $e) {
                // Not acknowledged, so the provider sends it again on the next pull. Overbooking shows up here.
                ChannelLog::create(['channel_connection_id' => $c->id, 'direction' => 'pull', 'kind' => 'booking', 'ok' => false, 'summary' => substr("{$b['ota']} {$b['external_id']}: ".$e->getMessage(), 0, 500)]);
            }
        }

        return $saved;
    }

    private function sourceFor(string $ota): string
    {
        return match (true) {
            str_contains($ota, 'airbnb') => 'airbnb',
            str_contains($ota, 'booking') => 'booking_com',
            str_contains($ota, 'agoda') => 'agoda',
            str_contains($ota, 'goibibo') => 'goibibo',
            str_contains($ota, 'makemytrip'), $ota === 'mmt' => 'mmt',
            str_contains($ota, 'expedia') => 'expedia',
            default => 'ota',
        };
    }
}
