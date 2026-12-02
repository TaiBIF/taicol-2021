<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * /api 一律回 JSON：不論呼叫端有沒有帶 Accept，驗證錯誤回 422 JSON、未登入回 401 JSON，
 * 不會被導向登入頁或回 HTML 錯誤頁。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
