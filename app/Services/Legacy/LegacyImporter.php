<?php

namespace App\Services\Legacy;

use App\Models\DailyRate;
use App\Models\Inventory;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\BookingService;
use App\Services\InventoryService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the current laplage.in data into the new PMS. Safe to run again: rows are matched on their old ids.
 * Rows may come from the old public API or straight from its MySQL tables (flat columns or a JSON `data` column).
 */
class LegacyImporter
{
    public array $report = ['properties' => 0, 'room_types' => 0, 'weekend_nights' => 0, 'price_overrides' => 0, 'blocked_nights' => 0, 'bookings' => 0, 'skipped' => []];

    public function __construct(private InventoryService $inventory, private BookingService $bookings) {}

    /** Flatten one old row: merge its JSON `data`, decode JSON strings, snake_case the keys. */
    public static function normalize(array|object $row): array
    {
        $row = (array) $row;
        if (isset($row['data'])) {
            $data = is_string($row['data']) ? json_decode($row['data'], true) : $row['data'];
            unset($row['data']);
            $row = array_merge(is_array($data) ? $data : [], $row);
        }
        $out = [];
        foreach ($row as $k => $v) {
            if (is_string($v) && in_array(substr(ltrim($v), 0, 1), ['[', '{'], true)) {
                $decoded = json_decode($v, true);
                $v = json_last_error() === JSON_ERROR_NONE ? $decoded : $v;
            }
            $out[Str::snake($k)] = $v;
        }

        return $out;
    }

    /** Photos, amenities and the facts line, as the booking pages show them. */
    public static function details(array $r): array
    {
        $list = fn ($v) => array_values(array_filter(array_map(fn ($x) => is_string($x) ? trim($x) : ($x['url'] ?? $x['src'] ?? null), (array) ($v ?? [])), fn ($x) => is_string($x) && $x !== ''));

        return [
            'subtitle' => isset($r['room_subtitle']) ? Str::limit(trim((string) $r['room_subtitle']), 250, '') : null,
            'photos' => array_values(array_filter($list($r['gallery_images'] ?? []), fn ($u) => str_starts_with($u, 'https://'))),
            'amenities' => array_slice($list($r['room_amenities'] ?? []), 0, 60),
            'bed_info' => isset($r['bed_type']) ? Str::limit((string) $r['bed_type'], 80, '') : null,
            'size_label' => isset($r['room_size']) ? Str::limit((string) $r['room_size'], 40, '') : null,
        ];
    }

    /** Refresh only photos and descriptions, leaving prices and calendars untouched. */
    public function importDetails(iterable $rows): void
    {
        foreach ($rows as $raw) {
            $r = self::normalize($raw);
            $type = empty($r['id']) ? null : RoomType::where('legacy_id', $r['id'])->first();
            if ($type) {
                $type->update(self::details($r) + ['description' => $r['room_description'] ?? $type->description]);
                $this->report['room_types']++;
            }
        }
    }

    public function importRoomTypes(iterable $rows, int $horizonDays = 365): void
    {
        foreach ($rows as $raw) {
            $r = self::normalize($raw);
            if (empty($r['id']) || empty($r['room_title'])) {
                continue;
            }
            DB::transaction(function () use ($r, $horizonDays) {
                $title = trim($r['room_title']);
                $short = trim(Str::before(Str::before($title, ' – '), ' | ')) ?: $title;
                $slug = Str::slug(Str::limit($title, 60, ''));

                $type = RoomType::where('legacy_id', $r['id'])->first();
                $property = $type?->property ?? Property::firstOrCreate(
                    ['slug' => Str::slug($short) ?: 'listing-'.substr($r['id'], -6)],
                    ['name' => $short, 'city' => $r['nearby_location_city'] ?? 'Puducherry'],
                );
                $property->wasRecentlyCreated && $this->report['properties']++;

                $weekday = (float) ($r['weekday_price'] ?? 0) ?: (float) ($r['price_per_night'] ?? 0);
                $guests = max(1, (int) ($r['max_guests'] ?? 2));
                $fields = [
                    'property_id' => $property->id,
                    'name' => $title,
                    'slug' => $slug,
                    'description' => $r['room_description'] ?? null,
                    'base_price' => $weekday,
                    'max_adults' => $guests,
                    'max_occupancy' => $guests,
                    'base_occupancy' => min($guests, max(1, (int) ($r['extra_guest_threshold'] ?? 2))),
                    'extra_adult_price' => (float) ($r['extra_guest_charge'] ?? 0),
                    'extra_child_price' => (float) ($r['extra_guest_charge'] ?? 0),
                    'sort_order' => (int) ($r['display_order'] ?? 0),
                    'is_active' => (bool) ($r['is_active'] ?? true) && (($r['status'] ?? 'approved') === 'approved'),
                    'legacy_id' => $r['id'],
                ] + self::details($r);
                $type ? $type->update($fields) : $type = RoomType::create($fields);
                $this->report['room_types']++;

                $rooms = max(1, (int) ($r['total_rooms'] ?? 1));
                for ($i = $type->rooms()->count() + 1; $i <= $rooms; $i++) {
                    $type->rooms()->create(['property_id' => $property->id, 'number' => strtoupper(substr($property->slug, 0, 3)).'-'.$type->id.'-'.$i]);
                }
                $plan = RatePlan::firstOrCreate(['room_type_id' => $type->id, 'code' => 'EP'], ['property_id' => $property->id, 'name' => 'Room only']);

                // The old site charged its weekend price on Friday and Saturday nights.
                $weekend = (float) ($r['weekend_price'] ?? 0);
                if ($weekend > 0 && abs($weekend - $weekday) > 0.009) {
                    $today = CarbonImmutable::now('Asia/Kolkata');
                    foreach (CarbonPeriod::create($today, $today->addDays($horizonDays)) as $d) {
                        if (in_array($d->dayOfWeek, [5, 6], true)) {
                            $row = DailyRate::firstOrNew(['rate_plan_id' => $plan->id, 'date' => $d->toDateString()]);
                            if ($row->price === null) {
                                $row->price = $weekend;
                                $row->save();
                                $this->report['weekend_nights']++;
                            }
                        }
                    }
                }
            });
        }
    }

    /** Date overrides: a price for that night, or the night closed (host block, Airbnb calendar, maintenance). */
    public function importAvailability(iterable $rows): void
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        foreach ($rows as $raw) {
            $a = self::normalize($raw);
            $date = isset($a['date']) ? CarbonImmutable::parse($a['date'])->toDateString() : null;
            $type = RoomType::where('legacy_id', $a['room_type_id'] ?? '')->first();
            if (! $date || ! $type || $date < $today) {
                continue;
            }
            if (! empty($a['dynamic_price']) && (float) $a['dynamic_price'] > 0) {
                $plan = RatePlan::where('room_type_id', $type->id)->where('code', 'EP')->first();
                DailyRate::updateOrCreate(['rate_plan_id' => $plan->id, 'date' => $date], ['price' => (float) $a['dynamic_price']]);
                $this->report['price_overrides']++;
            }
            $closed = ! empty($a['blocked_by_host']) || in_array($a['status'] ?? '', ['blocked', 'booked'], true)
                || (array_key_exists('is_available', $a) && ! $a['is_available']);
            if ($closed) {
                $next = CarbonImmutable::parse($date)->addDay()->toDateString();
                $this->inventory->setBlocked($type, $date, $next, PHP_INT_MAX);
                $this->report['blocked_nights']++;
            }
        }
    }

    /**
     * Future confirmed bookings become reservations. Their nights were blocked above if the old
     * calendar marked them booked, so release that block first and book the night properly.
     */
    public function importBookings(iterable $rows): void
    {
        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        foreach ($rows as $raw) {
            $b = self::normalize($raw);
            $code = $b['booking_code'] ?? $b['id'] ?? null;
            $status = $b['booking_status'] ?? 'pending';
            if (! $code || $status !== 'confirmed' || ($b['check_out'] ?? '') <= $today) {
                continue;
            }
            if (Reservation::where('source', 'website')->where('external_id', 'legacy:'.$code)->exists()) {
                continue;
            }
            $type = RoomType::where('legacy_id', $b['room_type_id'] ?? '')->first();
            if (! $type) {
                $this->report['skipped'][] = "{$code}: listing not found";

                continue;
            }
            $in = CarbonImmutable::parse($b['check_in'])->toDateString();
            $out = CarbonImmutable::parse($b['check_out'])->toDateString();
            $nights = max(1, CarbonImmutable::parse($in)->diffInDays($out));
            $perNight = round((float) ($b['base_amount'] ?? 0) / $nights, 2);
            $nightly = [];
            foreach (CarbonPeriod::create($in, CarbonImmutable::parse($out)->subDay()) as $d) {
                $nightly[$d->toDateString()] = $perNight;
            }
            [$first, $last] = array_pad(explode(' ', trim((string) ($b['guest_name'] ?? 'Guest')), 2), 2, null);

            try {
                DB::transaction(function () use ($type, $in, $out, $b, $code, $nightly, $first, $last) {
                    Inventory::where('room_type_id', $type->id)->where('date', '>=', $in)->where('date', '<', $out)->update(['blocked' => 0]);
                    $r = $this->bookings->create($type->property, [
                        'room_type_id' => $type->id,
                        'rate_plan_id' => RatePlan::where('room_type_id', $type->id)->value('id'),
                        'arrival' => $in, 'departure' => $out,
                        'adults' => max(1, (int) ($b['num_guests'] ?? 2)),
                        'nightly_prices' => $nightly,
                        'guest' => ['first_name' => $first ?: 'Guest', 'last_name' => $last, 'email' => $b['guest_email'] ?? null, 'phone' => $b['guest_phone'] ?? null],
                        'source' => 'website', 'external_id' => 'legacy:'.$code, 'status' => 'confirmed',
                        'special_requests' => $b['special_requests'] ?? null,
                    ]);
                    if ((float) ($b['amount_paid'] ?? 0) > 0) {
                        $this->bookings->recordPayment($r, ['method' => 'bank_transfer', 'amount' => (float) $b['amount_paid'], 'reference' => 'Paid on old site']);
                    }
                });
                $this->report['bookings']++;
            } catch (Throwable $e) {
                $this->report['skipped'][] = "{$code}: ".$e->getMessage();
            }
        }
    }
}
