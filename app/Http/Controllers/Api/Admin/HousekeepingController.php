<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HousekeepingController extends Controller
{
    public function index(Property $property)
    {
        $occupied = Reservation::where('property_id', $property->id)->where('status', 'checked_in')
            ->with('rooms:id,reservation_id,room_id')->get()->flatMap(fn ($r) => $r->rooms->pluck('room_id'))->filter()->all();
        $today = now('Asia/Kolkata')->toDateString();
        $departing = Reservation::where('property_id', $property->id)->where('status', 'checked_in')->where('departure', $today)
            ->with('rooms:id,reservation_id,room_id')->get()->flatMap(fn ($r) => $r->rooms->pluck('room_id'))->filter()->all();

        return $property->rooms()->with('roomType:id,name')->orderBy('number')->get()
            ->map(fn ($r) => $r->only(['id', 'number', 'floor', 'housekeeping_status', 'notes']) + [
                'room_type' => $r->roomType->name,
                'occupied' => in_array($r->id, $occupied, true),
                'departing_today' => in_array($r->id, $departing, true),
            ]);
    }

    public function update(Request $request, Property $property, Room $room)
    {
        abort_unless($room->property_id == $property->id, 404);
        $data = $request->validate(['housekeeping_status' => ['required', Rule::in(Room::STATUSES)], 'notes' => 'nullable|string|max:200']);
        $before = $room->only('housekeeping_status');
        $room->update($data);
        AuditLog::record('room.status', $room, $before, $data);

        return $room;
    }
}
