<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DailyRate;
use App\Models\Inventory;
use App\Models\Property;
use App\Models\RatePlan;
use App\Services\ChannelSync;
use App\Services\InventoryService;
use App\Services\PricingService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One grid for rates, availability and restrictions, with bulk update over a date range. */
class CalendarController extends Controller
{
    public function __construct(private InventoryService $inventory, private PricingService $pricing, private ChannelSync $sync) {}

    public function show(Request $request, Property $property)
    {
        $from = $request->date('from')?->toDateString() ?? now('Asia/Kolkata')->toDateString();
        $to = $request->date('to')?->toDateString() ?? CarbonImmutable::parse($from)->addDays(30)->toDateString();
        abort_if(CarbonImmutable::parse($from)->diffInDays($to) > 120, 422, 'Show at most 120 days at once.');

        $types = $property->roomTypes()->where('is_active', true)->with('ratePlans')->orderBy('sort_order')->get();

        return $types->map(function ($t) use ($from, $to) {
            $this->inventory->ensureRows($t, $from, $to);
            $inv = Inventory::where('room_type_id', $t->id)->where('date', '>=', $from)->where('date', '<', $to)->get()->keyBy(fn ($r) => $r->date->toDateString());

            return [
                'room_type' => $t->only(['id', 'name', 'base_price']),
                'availability' => $inv->map(fn ($r) => ['total' => $r->total, 'sold' => $r->sold, 'blocked' => $r->blocked, 'available' => $r->available()]),
                'rate_plans' => $t->ratePlans->map(function ($p) use ($from, $to) {
                    $rows = DailyRate::where('rate_plan_id', $p->id)->where('date', '>=', $from)->where('date', '<', $to)->get()->keyBy(fn ($r) => $r->date->toDateString());
                    $days = [];
                    foreach (CarbonPeriod::create($from, CarbonImmutable::parse($to)->subDay()) as $d) {
                        $k = $d->toDateString();
                        $r = $rows->get($k);
                        $days[$k] = [
                            'price' => $this->pricing->nightlyBase($p, $k),
                            'min_stay' => $r->min_stay ?? 1,
                            'closed_to_arrival' => (bool) ($r->closed_to_arrival ?? false),
                            'closed_to_departure' => (bool) ($r->closed_to_departure ?? false),
                            'stop_sell' => (bool) ($r->stop_sell ?? false),
                        ];
                    }

                    return ['id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'derived' => (bool) $p->parent_rate_plan_id, 'days' => $days];
                }),
            ];
        });
    }

    /** Bulk update: e.g. "weekends in December, Azure Suite room-only, ₹9,500, min stay 2". */
    public function update(Request $request, Property $property)
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from', // inclusive
            'weekdays' => 'nullable|array', 'weekdays.*' => 'integer|between:0,6', // 0 = Sunday
            'rate_plan_id' => 'nullable|integer',
            'room_type_id' => 'nullable|integer',
            'price' => 'nullable|numeric|min:0',
            'min_stay' => 'nullable|integer|min:1|max:60',
            'max_stay' => 'nullable|integer|min:1|max:365',
            'closed_to_arrival' => 'nullable|boolean',
            'closed_to_departure' => 'nullable|boolean',
            'stop_sell' => 'nullable|boolean',
            'blocked' => 'nullable|integer|min:0',
        ]);
        $days = collect(CarbonPeriod::create($data['from'], $data['to']))
            ->filter(fn ($d) => empty($data['weekdays']) || in_array($d->dayOfWeek, $data['weekdays'], true))
            ->map(fn ($d) => $d->toDateString())->values();
        $end = CarbonImmutable::parse($data['to'])->addDay()->toDateString();

        DB::transaction(function () use ($data, $days, $property, $end) {
            if (! empty($data['rate_plan_id'])) {
                $plan = RatePlan::where('property_id', $property->id)->findOrFail($data['rate_plan_id']);
                $fields = array_intersect_key($data, array_flip(['price', 'min_stay', 'max_stay', 'closed_to_arrival', 'closed_to_departure', 'stop_sell']));
                foreach ($days as $d) {
                    $row = DailyRate::firstOrNew(['rate_plan_id' => $plan->id, 'date' => $d]);
                    $row->fill($fields)->save();
                }
                $this->sync->queue($property->id, 'rates', $plan->room_type_id, $plan->id, $data['from'], $end);
                // Plans derived from this one change too
                foreach (RatePlan::where('parent_rate_plan_id', $plan->id)->get() as $child) {
                    $this->sync->queue($property->id, 'rates', $child->room_type_id, $child->id, $data['from'], $end);
                }
            }
            if (array_key_exists('blocked', $data) && $data['blocked'] !== null && ! empty($data['room_type_id'])) {
                $type = $property->roomTypes()->findOrFail($data['room_type_id']);
                foreach ($days as $d) {
                    $this->inventory->setBlocked($type, $d, CarbonImmutable::parse($d)->addDay()->toDateString(), $data['blocked']);
                }
            }
            AuditLog::record('calendar.updated', null, null, $data + ['nights' => $days->count()], $property->id);
        });

        return ['updated_nights' => $days->count()];
    }
}
