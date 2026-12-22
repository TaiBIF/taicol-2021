<?php

namespace App\Http\Controllers;

use App\Rank;
use Illuminate\Support\Facades\Cache;

class RankController extends Controller
{
    public function index()
    {
        // 快取方式同 NomenclatureController；用 SQL 改 ranks 後，執行 php artisan cache:forget api.ranks
        $json = Cache::remember('api.ranks', 3600, function () {
            return Rank::select('key', 'abbreviation', 'display', 'order')->get()->toJson();
        });

        return response($json)
            ->header('Content-Type', 'application/json')
            ->header('Cache-Control', 'private, max-age=600');
    }
}