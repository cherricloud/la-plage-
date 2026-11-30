<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Channex.io adapter. Endpoints follow Channex's public API docs; check them against
 * the staging sandbox (staging.channex.io) during certification before going live.
 */
class ChannexProvider implements ChannelProvider
{
    private function http(ChannelConnection $c): PendingRequest
    {
        $base = rtrim(config('services.channex.url'), '/');

        return Http::baseUrl($base.'/api/v1')
            ->withHeaders(['user-api-key' => $c->credentials['api_key'] ?? config('services.channex.key')])
            ->acceptJson()->timeout(30)->retry(2, 500, throw: false);
    }

    public function pushAvailability(ChannelConnection $c, array $values): void
    {
        $payload = ['values' => array_map(fn ($v) => [
            'property_id' => $c->external_property_id,
            'room_type_id' => $v['external_room_type_id'],
            'date' => $v['date'],
            'availability' => $v['availability'],
        ], $values)];

        $this->check($this->http($c)->post('/availability', $payload), 'availability');
    }

    public function pushRates(ChannelConnection $c, array $values): void
    {
        $payload = ['values' => array_map(fn ($v) => [
            'property_id' => $c->external_property_id,
            'rate_plan_id' => $v['external_rate_plan_id'],
            'date' => $v['date'],
            'rate' => number_format($v['rate'], 2, '.', ''),
            'min_stay_arrival' => $v['min_stay'],
            'closed_to_arrival' => $v['closed_to_arrival'],
            'closed_to_departure' => $v['closed_to_departure'],
            'stop_sell' => $v['stop_sell'],
        ], $values)];

        $this->check($this->http($c)->post('/restrictions', $payload), 'restrictions');
    }

    public function pullBookings(ChannelConnection $c): array
    {
        $res = $this->http($c)->get('/booking_revisions/feed', ['filter[property_id]' => $c->external_property_id]);
        $this->check($res, 'booking feed');

        return collect($res->json('data', []))->map(function ($rev) {
            $a = $rev['attributes'] ?? [];
            $room = $a['rooms'][0] ?? [];
            $customer = $a['customer'] ?? [];
            $nightly = collect($room['days'] ?? [])->map(fn ($p) => (float) $p)->all();

            return [
                'revision_id' => $rev['id'],
                'external_id' => (string) ($a['ota_reservation_code'] ?? $a['booking_id'] ?? $rev['id']),
                'ota' => strtolower((string) ($a['ota_name'] ?? 'ota')),
                'status' => $a['status'] ?? 'new',
                'external_room_type_id' => $room['room_type_id'] ?? null,
                'external_rate_plan_id' => $room['rate_plan_id'] ?? null,
                'arrival' => $a['arrival_date'] ?? null,
                'departure' => $a['departure_date'] ?? null,
                'adults' => (int) ($room['occupancy']['adults'] ?? 2),
                'children' => (int) ($room['occupancy']['children'] ?? 0),
                'nightly_prices' => $nightly,
                'guest' => [
                    'first_name' => $customer['name'] ?? 'OTA guest',
                    'last_name' => $customer['surname'] ?? null,
                    'email' => $customer['mail'] ?? null,
                    'phone' => $customer['phone'] ?? null,
                    'nationality' => $customer['country'] ?? 'IN',
                ],
            ];
        })->all();
    }

    public function acknowledge(ChannelConnection $c, string $revisionId): void
    {
        $this->check($this->http($c)->post("/booking_revisions/{$revisionId}/ack"), 'acknowledge');
    }

    private function check($res, string $what): void
    {
        if (! $res->successful()) {
            throw new RuntimeException("Channex {$what} failed: HTTP {$res->status()} ".substr($res->body(), 0, 300));
        }
    }
}
