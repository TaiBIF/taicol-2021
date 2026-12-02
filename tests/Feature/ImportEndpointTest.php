<?php

namespace Tests\Feature;

use App\ImportLog;
use App\Jobs\ImportPersonJob;
use App\Jobs\ImportReferenceJob;
use App\Jobs\ImportTaxonNameJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 學名 / 人名 / 文獻 Excel 匯入 API：上傳 202 + log_id、重複送出 409、取消
 * Job 本身的行為見 ImportJobTest
 */
class ImportEndpointTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    public static function importTypes(): array
    {
        return [
            'taxon name' => ['/api/import/taxon-names', 'taxon_name', ImportTaxonNameJob::class],
            'person' => ['/api/import/persons', 'person', ImportPersonJob::class],
            'reference' => ['/api/import/references', 'reference', ImportReferenceJob::class],
        ];
    }

    /** @dataProvider importTypes */
    #[DataProvider('importTypes')]
    public function test_upload_returns_202_and_dispatches_job(string $url, string $type, string $jobClass): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $response = $this->postJson($url, ['file' => $this->xlsxUpload([['header'], ['value']], 'upload.xlsx')])
            ->assertStatus(202)
            ->assertJsonStructure(['message', 'log_id']);

        $log = ImportLog::find($response->json('log_id'));
        $this->assertSame($type, $log->type);
        $this->assertSame('pending', $log->status);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('upload.xlsx', $log->original_filename);
        Storage::disk('local')->assertExists($log->file_path);

        Queue::assertPushed($jobClass);
    }

    /** @dataProvider importTypes */
    #[DataProvider('importTypes')]
    public function test_second_upload_while_in_progress_returns_409(string $url, string $type, string $jobClass): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        ImportLog::create([
            'type' => $type,
            'status' => 'processing',
            'user_id' => $admin->id,
            'file_path' => 'imports/existing.xlsx',
        ]);

        $this->postJson($url, ['file' => $this->xlsxUpload([['header'], ['value']])])
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        Queue::assertNotPushed($jobClass);
    }

    /** @dataProvider importTypes */
    #[DataProvider('importTypes')]
    public function test_invalid_file_is_rejected(string $url, string $type, string $jobClass): void
    {
        Sanctum::actingAs($this->makeAdmin());

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson($url, ['file' => UploadedFile::fake()->create('names.csv', 1, 'text/csv')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        Queue::assertNotPushed($jobClass);
    }

    public function test_cancel_pending_import(): void
    {
        $user = $this->makeAdmin();
        Sanctum::actingAs($user);

        $log = ImportLog::create([
            'type' => 'taxon_name',
            'status' => 'pending',
            'user_id' => $user->id,
            'file_path' => 'imports/a.xlsx',
        ]);

        $this->postJson("/api/import/logs/{$log->id}/cancel")
            ->assertOk()
            ->assertJson(['data' => true]);

        $this->assertNotNull($log->fresh()->cancel_requested_at);
    }

    public function test_cancel_finished_import_returns_409(): void
    {
        $user = $this->makeAdmin();
        Sanctum::actingAs($user);

        $log = ImportLog::create([
            'type' => 'taxon_name',
            'status' => 'completed',
            'user_id' => $user->id,
            'file_path' => 'imports/a.xlsx',
        ]);

        $this->postJson("/api/import/logs/{$log->id}/cancel")
            ->assertStatus(409)
            ->assertJson(['data' => false]);
    }

    public function test_cannot_see_or_cancel_other_users_import(): void
    {
        $owner = $this->makeAdmin();
        $log = ImportLog::create([
            'type' => 'taxon_name',
            'status' => 'pending',
            'user_id' => $owner->id,
            'file_path' => 'imports/a.xlsx',
        ]);

        Sanctum::actingAs($this->makeAdmin());

        $this->getJson("/api/import/logs/{$log->id}")->assertNotFound();
        $this->postJson("/api/import/logs/{$log->id}/cancel")->assertNotFound();
        $this->assertNull($log->fresh()->cancel_requested_at);
    }

    public function test_poll_and_latest(): void
    {
        $user = $this->makeAdmin();
        Sanctum::actingAs($user);

        $log = ImportLog::create([
            'type' => 'person',
            'status' => 'processing',
            'user_id' => $user->id,
            'file_path' => 'imports/a.xlsx',
            'total_rows' => 10,
            'processed_rows' => 3,
        ]);

        $this->getJson("/api/import/logs/{$log->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.processed_rows', 3);

        $this->getJson('/api/import/logs/latest?type=person')
            ->assertOk()
            ->assertJsonPath('data.id', $log->id);

        $this->getJson('/api/import/logs/latest?type=reference')
            ->assertOk()
            ->assertJsonPath('data', null);
    }
}
