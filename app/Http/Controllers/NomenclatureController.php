<?php

namespace App\Http\Controllers;

use App\Nomenclature;
use Illuminate\Support\Facades\Cache;

class NomenclatureController extends Controller
{
    public function index()
    {
        // 每次載入網站都會打，且資料很少變動：後端快取 1 小時、瀏覽器快取 10 分鐘
        // 直接用 SQL 改 nomenclatures／ranks 後，執行 php artisan cache:forget api.nomenclatures
        $json = Cache::remember('api.nomenclatures', 3600, function () {
            // 在這邊加上命名規約對應的kingdom
            return Nomenclature::with('ranks', 'kingdoms')->get()->toJson();
        });

        return response($json)
            ->header('Content-Type', 'application/json')
            ->header('Cache-Control', 'private, max-age=600');
    }
}