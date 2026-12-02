<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * 封面圖：只接受前端 FileReader.readAsDataURL 產生的 data URI（png / jpg / jpeg）。
 * 不能是檔案路徑或網址：saveCoverImage() 會用 file_get_contents() 讀取這個值。
 */
class isBase64Image implements Rule
{
    // 解碼後上限 5 MB
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function passes($attribute, $value)
    {
        if (!is_string($value)
            || !preg_match('#^data:image/(png|jpe?g);base64,([A-Za-z0-9+/=\r\n]+)$#', $value, $m)) {
            return false;
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || $binary === '' || strlen($binary) > self::MAX_BYTES) {
            return false;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);

        return in_array($mime, ['image/png', 'image/jpeg'], true);
    }

    public function message()
    {
        return '格式不符合 (jpg, jpeg, png)';
    }
}
