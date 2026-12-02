<?php

namespace Tests\Feature;

use App\ImportAiLog;
use App\Jobs\ProcessAiUsageRequest;
use App\Reference;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * AI 擷取：呼叫 TAICOL_AI_API_ROOT（Phase 0-7 改由 config 讀取）、每日上限、功能開關
 * 外部 AI 服務以 Http::fake() 模擬；每日次數（Redis）以 mock 取代，不碰開發環境的 redis
 */
class AiRequestTest extends TestCase
{
    use DatabaseTransactions;

    private const AI_ROOT = 'http://ai-service.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.taicol_ai.root' => self::AI_ROOT,
            'services.gemini.enabled' => true,
            'services.gemini.daily_limit' => 5,
        ]);
        Storage::fake('pdfs');
        Sanctum::actingAs($this->makeUser());
    }

    private function todayCalls(int $calls): void
    {
        Redis::shouldReceive('get')->with('gemini_api_calls:' . date('Y-m-d'))->andReturn($calls);
    }

    private function uploadPdf()
    {
        return $this->postJson('/api/fetch/reference/ai', [
            'file' => UploadedFile::fake()->create('paper.pdf', 20, 'application/pdf'),
        ]);
    }

    // ---- 文獻 AI ----

    public function test_reference_ai_calls_configured_service(): void
    {
        $this->todayCalls(0);
        Redis::shouldReceive('incr')->once();
        Redis::shouldReceive('expire')->once();

        Http::fake([
            self::AI_ROOT . '/*' => Http::response([
                'success' => true,
                'result' => ['type' => 'not-a-known-type'], // 走到「未知類型」就結束，不會建立文獻
                'source' => 'gemini',
            ]),
        ]);

        $this->uploadPdf()
            ->assertStatus(409)
            ->assertJson(['code' => 'UNKNOWN_TYPE']);

        Http::assertSent(function (Request $request) {
            return $request->url() === self::AI_ROOT . '/process-reference'
                && str_starts_with($request['file_path'], 'references/paper_');
        });

        $log = ImportAiLog::where('job_type', 'reference_gemini_url')->latest('id')->first();
        $this->assertSame('completed', $log->status);
        Storage::disk('pdfs')->assertExists($log->file_path);
    }

    public function test_reference_ai_daily_limit(): void
    {
        $this->todayCalls(5);
        Http::fake();

        $this->uploadPdf()
            ->assertStatus(429)
            ->assertJson(['message_key' => 'aiImport.server.dailyLimit']);

        Http::assertNothingSent();
        $this->assertSame(0, ImportAiLog::where('job_type', 'reference_gemini_url')->count());
    }

    public function test_reference_ai_service_down_returns_503(): void
    {
        $this->todayCalls(0);
        Http::fake(function () {
            throw new ConnectionException('Connection refused');
        });

        $this->uploadPdf()->assertStatus(503)->assertJsonStructure(['message', 'message_key']);

        $log = ImportAiLog::where('job_type', 'reference_gemini_url')->latest('id')->first();
        $this->assertSame('failed', $log->status);
    }

    public function test_reference_ai_requires_file(): void
    {
        $this->postJson('/api/fetch/reference/ai', [])->assertStatus(400);
    }

    public function test_ai_disabled_returns_403(): void
    {
        config(['services.gemini.enabled' => false]);
        Http::fake();

        $this->uploadPdf()->assertForbidden();
        $this->postJson('/api/fetch/namespace/usage/ai', ['reference_id' => 1])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_guest_cannot_use_ai(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->guard('sanctum')->forgetUser();

        $this->postJson('/api/fetch/reference/ai', [])->assertUnauthorized();
    }

    // ---- 學名使用 AI（背景 Job）----

    private function referenceWithPdf(): Reference
    {
        Storage::disk('pdfs')->put('references/phpunit.pdf', '%PDF-1.4 test');

        return Reference::factory()->create([
            'is_publish' => 1,
            'properties' => ['file' => 'references/phpunit.pdf'],
        ]);
    }

    public function test_usage_ai_is_queued(): void
    {
        Queue::fake();
        $this->todayCalls(0);
        $reference = $this->referenceWithPdf();

        $this->postJson('/api/fetch/namespace/usage/ai', ['reference_id' => $reference->id])
            ->assertOk()
            ->assertJson(['status' => 'queued']);

        Queue::assertPushed(ProcessAiUsageRequest::class);
        $this->assertSame(1, ImportAiLog::where('job_type', 'usage_gemini_url')->where('status', 'processing')->count());
    }

    public function test_usage_ai_daily_limit(): void
    {
        Queue::fake();
        $this->todayCalls(5);
        $reference = $this->referenceWithPdf();

        $this->postJson('/api/fetch/namespace/usage/ai', ['reference_id' => $reference->id])
            ->assertStatus(429);

        Queue::assertNotPushed(ProcessAiUsageRequest::class);
    }

    public function test_usage_ai_reference_not_found(): void
    {
        $this->postJson('/api/fetch/namespace/usage/ai', ['reference_id' => 999999999])->assertNotFound();
    }
}
