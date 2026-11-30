<?php

namespace App\Services\Ical;

use App\Exceptions\NoAvailability;
use App\Models\IcalFeed;
use App\Models\Inventory;
use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\InventoryService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Free two-way calendar sync with OTAs that offer iCal links (Airbnb, Booking.com, Agoda).
 * Import: each event in their calendar becomes a reservation here, which blocks the dates everywhere.
 * Export: our calendar link shows every night that is full here, so they close those dates.
 * Only dates move this way, never prices or guest details.
 */
class IcalSync
{
    public function __construct(private BookingService $bookings, private InventoryService $inventory) {}

    /** @return array{created:int, cancelled:int, errors:array<int,string>} */
    public function import(IcalFeed $feed, ?string $body = null): array
    {
        $result = ['created' => 0, 'cancelled' => 0, 'errors' => []];
        try {
            $body ??= Http::timeout(30)->withHeaders(['User-Agent' => 'LaPlagePMS/1.0'])->get($feed->import_url)->throw()->body();
            if (! str_contains($body, 'BEGIN:VCALENDAR')) {
                throw new \RuntimeException('The link did not return a calendar. Check that you copied the export link from the OTA.');
            }
        } catch (Throwable $e) {
            // Never cancel anything when the calendar could not be read
            $feed->update(['last_error' => substr($e->getMessage(), 0, 500), 'last_synced_at' => now()]);
            $result['errors'][] = $e->getMessage();

            return $result;
        }

        $today = now('Asia/Kolkata')->toDateString();
        $events = collect($this->parse($body))->filter(fn ($e) => $e['end'] > $today && $e['end'] > $e['start']);
        $prefix = $feed->externalPrefix();
        $seen = [];

        foreach ($events as $e) {
            $ext = $prefix.substr(sha1($e['uid']), 0, 32);
            $seen[] = $ext;
            $existing = Reservation::where('source', $feed->source())->where('external_id', $ext)->first();
            if ($existing && $existing->arrival->toDateString() === $e['start'] && $existing->departure->toDateString() === $e['end']) {
                continue;
            }
            try {
                if ($existing) {
                    // Dates changed on the OTA: free the old dates, book the new ones
                    if (in_array($existing->status, ['hold', 'confirmed'], true)) {
                        $this->bookings->cancel($existing, 'Dates changed on '.IcalFeed::CHANNELS[$feed->channel]);
                    }
                    $existing->update(['external_id' => $ext.'#'.$existing->id]);
                }
                $this->createBlock($feed, $e, $ext);
                $result['created']++;
            } catch (NoAvailability $x) {
                $result['errors'][] = 'Possible double booking: '.IcalFeed::CHANNELS[$feed->channel]." has {$e['start']} to {$e['end']}, but {$x->date} is already taken here.";
            } catch (Throwable $x) {
                $result['errors'][] = "{$e['start']} to {$e['end']}: ".$x->getMessage();
            }
        }

        // Gone from their calendar (cancelled there): release the dates here
        $gone = Reservation::where('source', $feed->source())->where('external_id', 'like', $prefix.'%')
            ->where('external_id', 'not like', '%#%')->whereIn('status', ['hold', 'confirmed'])
            ->where('departure', '>', $today)->whereNotIn('external_id', $seen)->get();
        foreach ($gone as $r) {
            $this->bookings->cancel($r, 'Removed from '.IcalFeed::CHANNELS[$feed->channel].' calendar');
            $result['cancelled']++;
        }

        $feed->update([
            'last_synced_at' => now(),
            'last_event_count' => $events->count(),
            'last_error' => $result['errors'] ? substr(implode("\n", $result['errors']), 0, 2000) : null,
        ]);

        return $result;
    }

    private function createBlock(IcalFeed $feed, array $e, string $ext): Reservation
    {
        $nights = [];
        foreach (CarbonPeriod::create($e['start'], CarbonImmutable::parse($e['end'])->subDay()) as $d) {
            $nights[$d->toDateString()] = 0;
        }
        $label = IcalFeed::CHANNELS[$feed->channel];
        $plan = $feed->roomType->ratePlans()->orderBy('id')->firstOrFail();

        return $this->bookings->create($feed->property, [
            'room_type_id' => $feed->room_type_id,
            'rate_plan_id' => $plan->id,
            'arrival' => $e['start'],
            'departure' => $e['end'],
            'adults' => 2,
            'source' => $feed->source(),
            'external_id' => $ext,
            'status' => 'confirmed',
            'payment_mode' => 'ota_collect',
            'nightly_prices' => $nights,
            'guest' => ['first_name' => $label.' guest'],
            'special_requests' => trim("From {$label} calendar. ".($e['summary'] ?? '').' Price and guest details are only on '.$label.'.'),
        ]);
    }

    /** Minimal RFC 5545 reader: VEVENT start/end dates, UID and summary. */
    public function parse(string $ics): array
    {
        $ics = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics)); // unfold long lines
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $blocks);
        $out = [];
        foreach ($blocks[1] as $b) {
            $get = function (string $prop) use ($b) {
                return preg_match('/^'.$prop.'(?:;[^:\n]*)?:(.*)$/m', $b, $m) ? trim($m[1]) : null;
            };
            $start = $this->date($get('DTSTART'));
            $end = $this->date($get('DTEND')) ?? ($start ? CarbonImmutable::parse($start)->addDay()->toDateString() : null);
            if (! $start) {
                continue;
            }
            $out[] = ['uid' => $get('UID') ?? sha1($b), 'start' => $start, 'end' => $end, 'summary' => $get('SUMMARY')];
        }

        return $out;
    }

    private function date(?string $v): ?string
    {
        return $v && preg_match('/^(\d{4})(\d{2})(\d{2})/', $v, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /** Our calendar for one OTA listing: every night with no room left, not counting that OTA's own bookings. */
    public function export(IcalFeed $feed): string
    {
        $type = $feed->roomType;
        $from = now('Asia/Kolkata')->toDateString();
        $to = CarbonImmutable::parse($from)->addDays(365)->toDateString();
        $this->inventory->ensureRows($type, $from, $to);
        $inv = Inventory::where('room_type_id', $type->id)->where('date', '>=', $from)->where('date', '<', $to)->orderBy('date')->get();

        // That OTA already knows about its own bookings: add them back so they are not sent to it twice
        $own = Reservation::where('property_id', $type->property_id)->where('source', $feed->source())
            ->whereIn('status', Reservation::ACTIVE)->where('departure', '>', $from)
            ->whereHas('rooms', fn ($q) => $q->where('room_type_id', $type->id))->get();
        $ownPerNight = [];
        foreach ($own as $r) {
            foreach (CarbonPeriod::create($r->arrival, $r->departure->subDay()) as $d) {
                $ownPerNight[$d->toDateString()] = ($ownPerNight[$d->toDateString()] ?? 0) + 1;
            }
        }

        $full = $inv->filter(fn ($row) => $row->available() + ($ownPerNight[$row->date->toDateString()] ?? 0) <= 0)
            ->map(fn ($row) => $row->date->toDateString())->values();

        // Merge consecutive nights into one event
        $ranges = [];
        foreach ($full as $d) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $d) {
                $ranges[$last][1] = CarbonImmutable::parse($d)->addDay()->toDateString();
            } else {
                $ranges[] = [$d, CarbonImmutable::parse($d)->addDay()->toDateString()];
            }
        }

        $stamp = now('UTC')->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//La Plage//PMS//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        foreach ($ranges as [$s, $e]) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.sha1($feed->id.$s.$e).'@laplage.in';
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART;VALUE=DATE:'.str_replace('-', '', $s);
            $lines[] = 'DTEND;VALUE=DATE:'.str_replace('-', '', $e);
            $lines[] = 'SUMMARY:Not available';
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }
}
