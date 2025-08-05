<?php

namespace App\Console;

use App\Console\Commands\SyncCurrencies;
use App\Models\General\EventPackage;
use App\Models\Transactions\EventPackageClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Auth;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {

        // $schedule->command('inspire')->hourly();
        $schedule->call(function () {
            \Log::info('Auto Package Expire Schedule is running!');
            $today = now()->toDateString();
            $event_packages = EventPackageClient::whereStatus(\AppConst::PACKAGE_ACTIVE)
                ->where('expire_date', '<', $today)
                ->with('agent', 'university', 'package')->get();

            foreach ($event_packages as $package) {
                $events_credit_cols = [
                    'university_fair_schools_campus',
                    'international_virtual_events',
                    'career_talks_school_campus',
                    'work_shops_university_campus',
                    'open_days_university_campus',
                    'student_for_a_day_university_campus',
                    'competition_university_campus',
                ];
                $events_credit = 0;
                foreach ($events_credit_cols as $col) {
                    $events_credit += $package?->{$col} ?? 0;
                }
                $institute = $package->university ?? $package->agent;
                if (!empty($institute)) {
                    $institute->event_credit = ($institute->event_credit - $events_credit);
                    $institute->ur_credit = $institute->ur_credit - $package->repositories_credit;
                    $institute->save();
                    $transaction = ($package->is_top_up ? "Account Top Up" : "Event Package: " . $package->package?->title) . " Expired";
                    if ($events_credit > 0) {
                        $institute->eventTransactions()->create([
                            'event_name' => $transaction,
                            'credit_out' => $events_credit,
                            'credit_in' => 0,
                            'event_package_client_id' => $package->id,
                            'by_user_id' => 1,
                            'event_accepted_method'=>'Auto CJ'
                        ]);
                    }
                    if ($package->repositories_credit > 0) {
                        $institute->repositoryTransactions()->create([
                            'description' => $transaction,
                            'quantity_purchased' => 0,
                            'ur_credit_out' => $package->repositories_credit,
                            'ur_credit_in' => 0,
                            'event_package_client_id' => $package->id,
                            'by_user_id' => 1,
                            'event_accepted_method'=>'Auto CJ'
                        ]);
                    }
                }

                $package->status = \AppConst::PACKAGE_EXPIRED;
                $package->save();

            }
        })->onSuccess(function (){
            $today = now()->toDateString();
            \Log::info($today.' Auto Package Expire Job Done!');
        })->daily();

        // ✅ Currency Sync Monthly Job
        $schedule->command(SyncCurrencies::class)
            ->monthlyOn(1, '02:00') // Run on 1st of each month at 2 AM
            ->withoutOverlapping()
            ->runInBackground()
            ->onSuccess(function () {
                \Log::info(now()->toDateString() . ' Currency Sync Job Done!');
            });

    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
