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

// cPanel cron: * * * * * php /home/.../artisan schedule:run
Schedule::command('bookings:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('channel:push')->everyMinute()->withoutOverlapping();
Schedule::command('channel:pull')->everyFiveMinutes()->withoutOverlapping();
