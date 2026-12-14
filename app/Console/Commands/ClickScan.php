<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ScanClickService;
use Carbon\Carbon;

class ClickScan extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:click-scan {start_date?} {end_date?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle(ScanClickService $scanClickService)
    {
        $startDate = $this->argument('start_date');
        $endDate = $this->argument('end_date') ?? $startDate;

        $startDate = Carbon::createFromFormat('Ymd H:i:s', $startDate.' 00:00:00');
        $endDate = Carbon::createFromFormat('Ymd H:i:s', $endDate.' 23:59:59');

        $scanClickService->scan($startDate->format('Y-m-d H:i:s'), $endDate->format('Y-m-d H:i:s'));
    }
}
