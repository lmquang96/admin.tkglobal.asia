<?php

namespace App\Console\Commands;

use App\Jobs\SendPostbackJob;
use App\Repositories\PostbackDeliveryRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class DispatchPostbacksCommand extends Command
{
    protected $signature = 'postbacks:dispatch
                            {--limit=1000 : Maximum deliveries to scan}
                            {--chunk=200 : Database chunk size}';

    protected $description = 'Dispatch pending and retrying postback deliveries';

    public function handle(
        PostbackDeliveryRepository $repository
    ): int {
        $limit = (int) $this->option('limit');
        $chunkSize = (int) $this->option('chunk');

        if ($limit <= 0 || $chunkSize <= 0) {
            $this->error('Limit and chunk must be greater than zero.');

            return self::FAILURE;
        }

        $scanned = 0;
        $submitted = 0;
        $failed = 0;

        $startedAt = microtime(true);

        $deliveryIds = $repository
            ->getDueDeliveryIds($chunkSize)
            ->take($limit);

        foreach ($deliveryIds as $deliveryId) {
            $scanned++;

            try {
                SendPostbackJob::dispatch((int) $deliveryId);

                $submitted++;
            } catch (Throwable $e) {
                $failed++;

                Log::error('Failed to dispatch postback job', [
                    'delivery_id' => $deliveryId,
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                ]);

                $this->error(
                    "Failed to dispatch delivery #{$deliveryId}"
                );

                // Stop this batch to avoid repeated errors
                // when Redis is unavailable.
                break;
            }
        }

        $duration = round(
            microtime(true) - $startedAt,
            3
        );

        $this->table(
            ['Metric', 'Value'],
            [
                ['Scanned', $scanned],
                ['Submitted', $submitted],
                ['Failed', $failed],
                ['Duration', "{$duration}s"],
            ]
        );

        if ($scanned > 0) {
            Log::info('Postback dispatch completed', [
                'scanned' => $scanned,
                'submitted' => $submitted,
                'failed' => $failed,
                'duration' => $duration,
            ]);
        }

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}