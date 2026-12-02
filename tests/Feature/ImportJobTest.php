<?php

namespace Tests\Feature;

use App\ImportLog;
use App\Jobs\ImportPersonJob;
use App\Jobs\ImportReferenceJob;
use App\Jobs\ImportTaxonNameJob;
use App\Person;
use App\Reference;
use App\TaxonName;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 匯入 Job 直接執行（不經 queue）：完成、資料錯誤產生錯誤檔、取消
 * 錯誤檔寫在 public/import/...，測試結束時刪除
 */
class ImportJobTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::fake(); // 匯入完成後會通知 TaiCOL API / 更新服務，測試中不真的送出
        $this->user = $this->makeAdmin();
    }

    /** 把 rows 存成上傳檔並建立 pending 的 ImportLog */
    private function makeLog(string $type, array $rows, array $extra = []): ImportLog
    {
        $path = 'imports/test_' . uniqid() . '.xlsx';
        Storage::disk('local')->put($path, file_get_contents($this->xlsxFile($rows)));

        return ImportLog::create(array_merge([
            'type' => $type,
            'status' => 'pending',
            'user_id' => $this->user->id,
            'file_path' => $path,
            'original_filename' => 'test.xlsx',
        ], $extra));
    }

    /** 錯誤檔存在，且最後一欄是 error_message；回傳每列的錯誤訊息 */
    private function assertErrorFile(ImportLog $log): array
    {
        $this->assertNotNull($log->error_file_path, '應產生錯誤檔');
        $full = public_path($log->error_file_path);
        $this->cleanupLater($full);
        $this->assertFileExists($full);

        $rows = IOFactory::load($full)->getActiveSheet()->toArray();
        $this->assertSame('error_message', end($rows[0]));

        return array_map(fn ($row) => end($row), array_slice($rows, 1));
    }

    // ---- 人名 ----

    public function test_person_import_completes(): void
    {
        $log = $this->makeLog('person', [
            ['last_name', 'first_name', 'middle_name', 'year_birth', 'biology_departments'],
            ['Phpunit', 'Alpha', '', '1901', 'animalia'],
            ['Phpunit', 'Beta', '', '1902', ''],
        ]);

        (new ImportPersonJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('completed', $log->status, (string) $log->error_message);
        $this->assertSame(2, (int) $log->success_count);
        $this->assertSame(2, Person::where('last_name', 'Phpunit')->count());
        Storage::disk('local')->assertMissing($log->file_path);
    }

    public function test_person_import_with_errors_writes_error_file(): void
    {
        $log = $this->makeLog('person', [
            ['last_name', 'first_name'],
            ['Phpunit', ''],        // 名必填
            ['Phpunit', 'Gamma'],   // 正確
        ]);

        (new ImportPersonJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $messages = $this->assertErrorFile($log);
        $this->assertStringContainsString('必填', (string) $messages[0]);
        $this->assertEmpty($messages[1]);
        $this->assertSame(0, Person::where('last_name', 'Phpunit')->count(), '有錯誤時不應寫入任何資料');
        Storage::disk('local')->assertMissing($log->file_path);
    }

    // ---- 文獻 ----

    public function test_reference_import_completes(): void
    {
        Person::factory()->create(['original_full_name' => 'Phpunit Author', 'last_name' => 'Author']);

        $log = $this->makeLog('reference', [
            ['type', 'authors', 'publish_year', 'article_title', 'book_title', 'language'],
            ['期刊文章', 'Phpunit Author', '2020', 'Phpunit article', 'Phpunit Journal', '英文'],
        ]);

        (new ImportReferenceJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('completed', $log->status, (string) $log->error_message);
        $this->assertSame(1, (int) $log->success_count);
        $this->assertSame(1, Reference::where('publish_year', '2020')->where('properties->article_title', 'Phpunit article')->count());
    }

    public function test_reference_import_with_errors_writes_error_file(): void
    {
        $log = $this->makeLog('reference', [
            ['type', 'authors', 'publish_year', 'article_title', 'book_title'],
            ['', 'Nobody Phpunit', '', 'A title', ''],
        ]);

        (new ImportReferenceJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $messages = $this->assertErrorFile($log);
        $this->assertStringContainsString('文獻類型', (string) $messages[0]);
        $this->assertSame(0, Reference::where('title', 'like', '%A title%')->count());
    }

    // ---- 學名 ----

    public function test_taxon_name_import_completes(): void
    {
        $log = $this->makeLog('taxon_name', [
            ['nomenclature', 'rank', 'latin_name'],
            ['ICZN', 'genus', 'Phpunitgenus'],
        ]);

        (new ImportTaxonNameJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('completed', $log->status, (string) $log->error_message);
        $this->assertSame(1, (int) $log->success_count);
        $this->assertTrue(TaxonName::where('name', 'Phpunitgenus')->exists());
    }

    public function test_taxon_name_import_with_errors_writes_error_file(): void
    {
        $log = $this->makeLog('taxon_name', [
            ['nomenclature', 'rank', 'latin_name'],
            ['NOT-A-CODE', 'genus', 'Phpunitbad'],
        ]);

        (new ImportTaxonNameJob($log->id))->handle();

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $messages = $this->assertErrorFile($log);
        $this->assertNotEmpty($messages[0]);
        $this->assertFalse(TaxonName::where('name', 'Phpunitbad')->exists());
    }

    public function test_taxon_name_import_missing_required_column_fails(): void
    {
        $log = $this->makeLog('taxon_name', [
            ['nomenclature', 'rank'],
            ['ICZN', 'genus'],
        ]);

        try {
            (new ImportTaxonNameJob($log->id))->handle();
        } catch (\Throwable $e) {
            // Job 會把例外往外丟交給 queue 記錄；狀態應已標記失敗
        }

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('latin_name', (string) $log->error_message);
    }

    // ---- 取消 ----

    /** @dataProvider jobs */
    #[DataProvider('jobs')]
    public function test_cancel_before_start(string $type, string $jobClass): void
    {
        $log = $this->makeLog($type, [['x'], ['y']], ['cancel_requested_at' => now()]);

        (new $jobClass($log->id))->handle();

        $log->refresh();
        $this->assertSame('cancelled', $log->status);
        $this->assertNotNull($log->dismissed_at);
        Storage::disk('local')->assertMissing($log->file_path);
    }

    public static function jobs(): array
    {
        return [
            'taxon name' => ['taxon_name', ImportTaxonNameJob::class],
            'person' => ['person', ImportPersonJob::class],
            'reference' => ['reference', ImportReferenceJob::class],
        ];
    }
}
