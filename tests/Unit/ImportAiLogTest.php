<?php

namespace Tests\Unit;

use App\ImportAiLog;
use Tests\TestCase;

/**
 * ImportAiLog::duration 必須是正數秒數
 * Carbon 3（B3）起 diffInSeconds 會帶正負號，ImportAiLog.php 需調整才會通過
 */
class ImportAiLogTest extends TestCase
{
    public function test_duration_is_positive_seconds(): void
    {
        $log = new ImportAiLog([
            'started_at' => '2026-12-01 10:00:00',
            'completed_at' => '2026-12-01 10:01:30',
        ]);

        $this->assertEquals(90, $log->duration);
    }

    public function test_duration_is_null_when_not_finished(): void
    {
        $log = new ImportAiLog(['started_at' => '2026-12-01 10:00:00']);

        $this->assertNull($log->duration);
    }
}
