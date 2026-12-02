<?php

namespace App\Http\Middleware;

use App\MyNamespace;
use Closure;
use Illuminate\Http\Request;

/**
 * 名錄是個人資料：只有擁有者可以讀寫。
 * 用法：->middleware('namespace.owner:<路由參數名稱>')，例如 namespace.owner:namespaceId。
 * 路由沒有這個參數時（例如 resource 的 index、store）直接放行。
 */
class EnsureNamespaceOwner
{
    public function handle(Request $request, Closure $next, string $parameter = 'namespaceId')
    {
        $id = $request->route($parameter);

        if ($id === null) {
            return $next($request);
        }

        if (!ctype_digit((string) $id)) {
            return response()->json(['message' => '找不到此名錄'], 404);
        }

        $namespace = MyNamespace::find((int) $id);

        if (!$namespace) {
            return response()->json(['message' => '找不到此名錄'], 404);
        }

        if ((int) $namespace->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => '沒有權限'], 403);
        }

        return $next($request);
    }
}
