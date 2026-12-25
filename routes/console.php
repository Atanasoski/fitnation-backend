<?php

use App\Jobs\FetchExpoReceipts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\WebhookClient\Models\WebhookCall;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Everything scheduled here runs at :00 and :30. The App cluster scales to zero
// (Laravel Cloud) and a due task wakes it for the sleep timeout, so every tick
// is paid compute: two ticks an hour reach every timezone — each local hour
// contains one — and leave one retry for a missed tick, at a third of the
// wakes of a quarter-hour clock.
//
// Push receipts: Expo holds the outcome of each push for a day; collect them
// and retire dead Devices. See docs/issues/018 and DEPLOY_LIGHTSAIL.md for the
// cron that drives this.
Schedule::job(new FetchExpoReceipts)
    ->hourlyAt([0, 30])
    ->withoutOverlapping()
    ->onOneServer();

// Inactivity Nudges: 18:00 local is a different UTC minute for every timezone.
// A user is due for the whole of their hour, and running more than once in it
// is harmless — the Sent Record dedupes.
Schedule::command('notifications:inactivity')
    ->hourlyAt([0, 30])
    ->withoutOverlapping()
    ->onOneServer();

// Unfinished Account nudges: 10:00 local — the home timezone for the many who
// have no Device yet — on the same clock, deduped the same way.
Schedule::command('notifications:unfinished-accounts')
    ->hourlyAt([0, 30])
    ->withoutOverlapping()
    ->onOneServer();

// First Workout Nudges: 10:00 local, on the same clock, deduped the same way.
// Sends nothing until FIRST_WORKOUT_EMAILS is on (config/notifications.php).
Schedule::command('notifications:first-workouts')
    ->hourlyAt([0, 30])
    ->withoutOverlapping()
    ->onOneServer();

// Weekly Summaries: Monday 08:00 local, on the same clock and deduped the same
// way. Six days a week the first read finds no timezone at Monday 08:00 and the
// command returns at once.
Schedule::command('notifications:weekly-summaries')
    ->hourlyAt([0, 30])
    ->withoutOverlapping()
    ->onOneServer();

// Prune stored webhook payloads past their retention window. The webhook-client
// config declares delete_after_days but ships no scheduled pruner, so wire one.
Schedule::call(function () {
    $days = (int) config('webhook-client.delete_after_days', 90);

    WebhookCall::where('created_at', '<', now()->subDays($days))->delete();
})->daily()->name('prune-webhook-calls');

// Prune every Prunable model: Untrained Programs (Plan) and generator junk —
// Draft Sessions and setless Cancelled ones — once Insights can no longer look
// back at them (WorkoutSession, ADR-0012). `model:prune --pretend` counts
// without deleting.
Schedule::command('model:prune')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();
