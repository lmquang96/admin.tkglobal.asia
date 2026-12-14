<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ScanClickService
{
    public function scan(string $timeGe, string $timeLt) {
        $deleteSql = "DELETE FROM click_summaries WHERE date BETWEEN " . substr($timeGe, 0, 10) . " AND " . substr($timeLt, 0, 10);
        $insertSql = "
        INSERT INTO click_summaries (
            date,
            user_id,
            campaign_id,
            total_clicks,
            created_at,
            updated_at
        )
        SELECT
            DATE(c.created_at),
            lh.user_id,
            lh.campaign_id,
            COUNT(*),
            NOW(),
            NOW()
        FROM clicks AS c
        INNER JOIN link_histories AS lh
            ON lh.id = c.link_history_id
        WHERE c.created_at >= '$timeGe'
            AND c.created_at < '$timeLt'
        GROUP BY
            DATE(c.created_at),
            lh.user_id,
            lh.campaign_id
        ON DUPLICATE KEY UPDATE
            total_clicks = VALUES(total_clicks),
            updated_at = NOW();
        ";

        try {
            DB::statement($deleteSql);
            DB::statement($insertSql);
        } catch (\Throwable $th) {
            throw $th->getMessage();
        }

        dd('check');
    }
}