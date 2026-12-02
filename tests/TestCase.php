<?php

namespace Tests;

use App\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** 測試中產生的暫存檔，tearDown 時刪除 */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        // 防呆：確認連到測試 DB，避免 config 快取或設定錯誤時寫進開發 DB
        if (\DB::connection()->getDatabaseName() !== 'nametool_test') {
            $this->fail('測試必須連到 nametool_test，目前是 ' . \DB::connection()->getDatabaseName());
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /** 建立使用者（預設一般帳號、已啟用） */
    protected function makeUser(int $role = User::ROLE_GENERAL, int $status = User::STATUS_ENABLE): User
    {
        return User::factory()->create([
            'role_id' => $role,
            'status' => $status,
        ]);
    }

    protected function makeAdmin(): User
    {
        return $this->makeUser(User::ROLE_ADMIN);
    }

    /**
     * 產生一個真的 xlsx 上傳檔
     * @param array $rows 第一列為表頭，例：[['last_name', 'first_name'], ['Smith', '']]
     */
    protected function xlsxUpload(array $rows, string $name = 'import.xlsx'): UploadedFile
    {
        return new UploadedFile($this->xlsxFile($rows), $name, null, null, true);
    }

    /** 產生 xlsx 暫存檔，回傳路徑（tearDown 時刪除） */
    protected function xlsxFile(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);

        $base = tempnam(sys_get_temp_dir(), 'nt-test-');
        @unlink($base); // tempnam 會先建立空檔，只用它的名稱
        $path = $base . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $this->tempFiles[] = $path;

        return $path;
    }

    /** 登記要在測試結束時刪除的檔案（例如匯入產生的錯誤檔） */
    protected function cleanupLater(string $path): void
    {
        $this->tempFiles[] = $path;
    }
}
