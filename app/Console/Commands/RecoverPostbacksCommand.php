<?php

namespace App\Console\Commands;

use App\Enums\Postback\PostbackStatus;
use App\Repositories\PostbackDeliveryRepository;
use App\Services\Postback\PostbackRecoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecoverPostbacksCommand extends Command
{
    protected $signature = 'postbacks:recover
                            {--limit=1000 : Maximum deliveries to recover}
                            {--chunk=200 : Database chunk size}';

    protected $description =
        'Recover expired processing postback deliveries';

    public function handle(
        PostbackDeliveryRepository $repository,
        PostbackRecoveryService $recoveryService,
    ): int {
        $limit = (int) $this->option('limit');
        $chunkSize = (int) $this->option('chunk');

        if ($limit <= 0 || $chunkSize <= 0) {
            $this->error(
                'Limit and chunk must be greater than zero.'
            );

            return self::FAILURE;
        }

        $scanned = 0;
        $retrying = 0;
        $failed = 0;
        $skipped = 0;
        $errors = 0;

        $startedAt = microtime(true);

        $deliveryIds = $repository
            ->getExpiredProcessingIds($chunkSize)
            ->take($limit);

        foreach ($deliveryIds as $deliveryId) {

            $scanned++;

            try {
                $status = $recoveryService->recover(
                    (int) $deliveryId
                );

                match ($status) {
                    PostbackStatus::RETRYING => $retrying++,
                    PostbackStatus::FAILED => $failed++,
                    default => $skipped++,
                };

            } catch (Throwable $e) {

                $errors++;

                Log::error('Postback recovery failed', [
                    'delivery_id' => $deliveryId,
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                ]);

                $this->error(
                    "Failed to recover delivery #{$deliveryId}"
                );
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
                ['Recovered to retrying', $retrying],
                ['Recovered to failed', $failed],
                ['Skipped', $skipped],
                ['Errors', $errors],
                ['Duration', "{$duration}s"],
            ]
        );

        if ($scanned > 0) {
            Log::info('Postback recovery completed', [
                'scanned' => $scanned,
                'retrying' => $retrying,
                'failed' => $failed,
                'skipped' => $skipped,
                'errors' => $errors,
                'duration' => $duration,
            ]);
        }

        return $errors > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}