<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // 防呆：確認連到測試 DB，避免 config 快取或設定錯誤時寫進開發 DB
        if (\DB::connection()->getDatabaseName() !== 'nametool_test') {
            $this->fail('測試必須連到 nametool_test，目前是 ' . \DB::connection()->getDatabaseName());
        }
    }
}
