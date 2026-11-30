<?php

namespace App\Services;

use App\Exceptions\NoAvailability;
use App\Models\Inventory;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

class InventoryService
{
    public function __construct(private ChannelSync $sync) {}

    /** Create missing rows for the nights in [from, to). Total = active rooms of the type. */
    public function ensureRows(RoomType $type, string $from, string $to): void
    {
        $total = max(1, $type->rooms()->where('is_active', true)->count());
        $existing = Inventory::where('room_type_id', $type->id)
            ->where('date', '>=', $from)->where('date', '<', $to)
            ->pluck('date')->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())->all();

        $rows = [];
        foreach (CarbonPeriod::create($from, CarbonImmutable::parse($to)->subDay()) as $day) {
            $d = $day->toDateString();
            if (! in_array($d, $existing, true)) {
                $rows[] = ['room_type_id' => $type->id, 'date' => $d, 'total' => $total, 'sold' => 0, 'blocked' => 0, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        if ($rows) {
            Inventory::insertOrIgnore($rows);
        }
    }

    /** Rooms free on every night of [from, to). */
    public function available(RoomType $type, string $from, string $to): int
    {
        $this->ensureRows($type, $from, $to);

        return (int) Inventory::where('room_type_id', $type->id)
            ->where('date', '>=', $from)->where('date', '<', $to)
            ->get()->min(fn ($r) => $r->available());
    }

    /**
     * Take $qty rooms for each night. Must run inside a DB transaction:
     * the rows stay locked until it commits, so two channels can never sell the same night.
     */
    public function reserve(RoomType $type, string $from, string $to, int $qty = 1): void
    {
        $this->ensureRows($type, $from, $to);

        $rows = Inventory::where('room_type_id', $type->id)
            ->where('date', '>=', $from)->where('date', '<', $to)
            ->orderBy('date')->lockForUpdate()->get();

        foreach ($rows as $row) {
            if ($row->available() < $qty) {
                throw new NoAvailability($type->name, $row->date->toDateString());
            }
        }
        foreach ($rows as $row) {
            $row->increment('sold', $qty);
        }

        $this->sync->queue($type->property_id, 'availability', $type->id, null, $from, $to);
    }

    public function release(RoomType $type, string $from, string $to, int $qty = 1): void
    {
        $rows = Inventory::where('room_type_id', $type->id)
            ->where('date', '>=', $from)->where('date', '<', $to)
            ->lockForUpdate()->get();

        foreach ($rows as $row) {
            $row->update(['sold' => max(0, $row->sold - $qty)]);
        }

        $this->sync->queue($type->property_id, 'availability', $type->id, null, $from, $to);
    }

    /** Owner or manager closes rooms (maintenance, personal use). Can't block below what is sold. */
    public function setBlocked(RoomType $type, string $from, string $to, int $blocked): void
    {
        $this->ensureRows($type, $from, $to);

        $rows = Inventory::where('room_type_id', $type->id)
            ->where('date', '>=', $from)->where('date', '<', $to)
            ->lockForUpdate()->get();

        foreach ($rows as $row) {
            $row->update(['blocked' => max(0, min($blocked, $row->total - $row->sold))]);
        }

        $this->sync->queue($type->property_id, 'availability', $type->id, null, $from, $to);
    }
}
