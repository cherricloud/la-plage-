<?php

use App\Models\ChannelConnection;
use App\Services\BookingService;
use App\Services\Channels\ChannelGateway;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('bookings:expire-holds', function (BookingService $b) {
    $this->info($b->expireHolds().' hold(s) released');
})->purpose('Release website holds whose payment window has passed');

Artisan::command('channel:push', function (ChannelGateway $g) {
    $this->info($g->pushPending().' update(s) sent');
})->purpose('Send queued rate and availability changes to the channel manager');

Artisan::command('channel:pull', function (ChannelGateway $g) {
    foreach (ChannelConnection::whereIn('status', ['testing', 'live'])->get() as $c) {
        $this->info("{$c->provider} #{$c->id}: ".$g->pullBookings($c).' booking(s)');
    }
})->purpose('Fetch new OTA bookings (safety net beside webhooks)');

Artisan::command('channel:ical', function (\App\Services\Ical\IcalSync $sync) {
    foreach (\App\Models\IcalFeed::whereNotNull('import_url')->with('property', 'roomType')->get() as $feed) {
        $r = $sync->import($feed);
        $this->info("feed #{$feed->id}: {$r['created']} new, {$r['cancelled']} released, ".count($r['errors']).' problem(s)');
    }
})->purpose('Read Airbnb / Booking.com / Agoda calendar links and block those dates');

// cPanel cron: * * * * * php /home/.../artisan schedule:run
Schedule::command('bookings:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('channel:push')->everyMinute()->withoutOverlapping();
Schedule::command('channel:pull')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('channel:ical')->everyTenMinutes()->withoutOverlapping();

Artisan::command('legacy:import {--api=https://laplage.in/backend/api : Old public API for listings and calendar} {--details-only : Only refresh photos, amenities and descriptions} {--bookings-from-db : Also copy future confirmed bookings from the "legacy" DB connection}', function (\App\Services\Legacy\LegacyImporter $imp) {
    $api = rtrim($this->option('api'), '/');
    $get = fn ($path) => \Illuminate\Support\Facades\Http::acceptJson()->timeout(60)->get("$api/$path")->throw()->json();

    if ($this->option('details-only')) {
        $imp->importDetails($get('room-types?limit=5000'));
        $this->line('room_types updated: '.$imp->report['room_types']);

        return;
    }
    $imp->importRoomTypes($get('room-types?limit=5000'));
    $imp->importAvailability($get('availability?limit=5000'));
    if ($this->option('bookings-from-db')) {
        $imp->importBookings(\Illuminate\Support\Facades\DB::connection('legacy')->table('bookings')->get());
    }
    foreach ($imp->report as $k => $v) {
        $this->line(str_pad($k, 16).(is_array($v) ? count($v).($v ? "\n  ".implode("\n  ", $v) : '') : $v));
    }
})->purpose('Copy listings, prices, blocked dates and future bookings from the current laplage.in backend');
