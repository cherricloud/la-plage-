<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ChannelConnection;
use App\Models\ChannelLog;
use App\Models\ChannelMapping;
use App\Models\ChannelOutbox;
use App\Models\Property;
use App\Services\Channels\ChannelGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Channel manager panel: connect a property to Channex, map rooms and rates, watch the sync. */
class ChannelController extends Controller
{
    public const STATUSES = ['draft' => 'Not sending yet', 'testing' => 'Testing (sandbox)', 'live' => 'Live', 'paused' => 'Paused'];

    public function __construct(private ChannelGateway $gateway) {}

    private function connection(Property $property): ?ChannelConnection
    {
        return ChannelConnection::with('mappings')->where('property_id', $property->id)->where('provider', 'channex')->first();
    }

    public function show(Property $property)
    {
        $c = $this->connection($property);
        $catalog = null;
        $catalogError = null;
        if ($c && ! empty($c->credentials['api_key'])) {
            try {
                $catalog = $this->gateway->provider($c)->catalog($c);
            } catch (Throwable $e) {
                $catalogError = $e->getMessage();
            }
        }
        $types = $property->roomTypes()->with('ratePlans')->orderBy('sort_order')->get();

        return view('staff.channels', [
            'property' => $property,
            'c' => $c,
            'catalog' => $catalog,
            'catalogError' => $catalogError,
            'types' => $types,
            'statuses' => self::STATUSES,
            'otherKey' => ! $c && ChannelConnection::where('provider', 'channex')->whereNotNull('credentials')->exists(),
            'logs' => $c ? ChannelLog::where('channel_connection_id', $c->id)->orderByDesc('id')->limit(50)->get() : collect(),
            'pending' => $c ? ChannelOutbox::where('channel_connection_id', $c->id)->where('status', 'pending')->count() : 0,
            'failed' => $c ? ChannelOutbox::where('channel_connection_id', $c->id)->where('status', 'failed')->count() : 0,
        ]);
    }

    /** Save the API key, the Channex property and whether we are sending. */
    public function connect(Request $request, Property $property)
    {
        $data = $request->validate([
            'api_key' => 'nullable|string|max:200',
            'external_property_id' => 'nullable|string|max:64',
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
        ]);
        $c = $this->connection($property) ?? new ChannelConnection(['property_id' => $property->id, 'provider' => 'channex']);

        $key = $data['api_key'] ?? null;
        if (! $key && empty($c->credentials['api_key'])) {
            // One Channex account usually covers every property: reuse the key already saved on another one.
            $key = ChannelConnection::where('provider', 'channex')->whereNotNull('credentials')->get()
                ->map(fn ($x) => $x->credentials['api_key'] ?? null)->filter()->first();
        }
        if ($key) {
            $c->credentials = ['api_key' => trim($key)];
        }
        if (empty($c->credentials['api_key'])) {
            return back()->withErrors(['api_key' => 'Enter the Channex API key.']);
        }
        if (array_key_exists('external_property_id', $data)) {
            $c->external_property_id = $data['external_property_id'];
        }
        $goingLive = in_array($data['status'], ['testing', 'live'], true) && ! in_array($c->status, ['testing', 'live'], true);
        $c->status = $data['status'];
        $c->save();
        AuditLog::record('channel.connection', $c, null, ['status' => $c->status, 'external_property_id' => $c->external_property_id, 'key_changed' => (bool) $key], $property->id);

        if ($goingLive && $c->external_property_id) {
            $this->queueFullSync($c);

            return back()->with('ok', 'Saved. Sending your next 365 days of rates and availability to Channex now.');
        }

        return back()->with('ok', 'Saved.');
    }

    public function mappings(Request $request, Property $property)
    {
        $c = $this->connection($property);
        abort_unless($c, 404);
        $data = $request->validate(['room_type' => 'array', 'room_type.*' => 'nullable|string|max:64', 'rate_plan' => 'array', 'rate_plan.*' => 'nullable|string|max:64']);

        $ownTypes = $property->roomTypes()->pluck('id')->all();
        $ownPlans = \App\Models\RatePlan::where('property_id', $property->id)->pluck('id')->all();
        foreach (['room_type' => $ownTypes, 'rate_plan' => $ownPlans] as $kind => $allowed) {
            foreach ($data[$kind] ?? [] as $localId => $externalId) {
                if (! in_array((int) $localId, $allowed, true)) {
                    continue;
                }
                $externalId
                    ? ChannelMapping::updateOrCreate(['channel_connection_id' => $c->id, 'local_type' => $kind, 'local_id' => (int) $localId], ['external_id' => $externalId])
                    : ChannelMapping::where(['channel_connection_id' => $c->id, 'local_type' => $kind, 'local_id' => (int) $localId])->delete();
            }
        }
        AuditLog::record('channel.mappings', $c, null, $data, $property->id);
        if (in_array($c->status, ['testing', 'live'], true)) {
            $this->queueFullSync($c->fresh());
        }

        return back()->with('ok', 'Room matching saved.');
    }

    public function fullSync(Property $property)
    {
        $c = $this->connection($property);
        abort_unless($c && in_array($c->status, ['testing', 'live'], true), 422, 'Turn the connection on first.');
        $this->queueFullSync($c);

        return back()->with('ok', 'Full sync queued. It goes out within a minute.');
    }

    private function queueFullSync(ChannelConnection $c): void
    {
        $from = now('Asia/Kolkata')->toDateString();
        ChannelOutbox::create([
            'channel_connection_id' => $c->id, 'kind' => 'full_sync',
            'date_from' => $from, 'date_to' => CarbonImmutable::parse($from)->addDays(365)->toDateString(),
            'status' => 'pending', 'available_at' => now(),
        ]);
        $c->update(['last_full_sync_at' => now()]);
    }
}
