<?php

namespace App\Http\Controllers;

use App\User;
use App\MyNamespace;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Mail\Email;
use Illuminate\Support\Facades\Mail;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();


        if ($user->status != User::STATUS_ENABLE) {
            return response()->noContent()->setStatusCode(401);
        }

        return response([
            'name' => $user->name,
            'role_id' => $user->role_id,
            'id' => $user->id,
        ]);
    }

    public function getUser($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->noContent()->setStatusCode(404);
        }

        return response([
            'data' => [
                'id' => $user->id,
                'role' => $user->role_id,
                'name' => $user->name,
                'email' => $user->email,
                'biology_departments' => explode(',', $user->biology_departments),
                'status' => $user->status,
                'updated_at' => $user->updated_at->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    public function logout(Request $request)
    {
        try {
            $request->user()->tokens()->delete();
        } catch (Exception $e) {
            Log::error("[logout]: {$e->getMessage()}");
        }

        return response([]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device' => 'required',
        ], [
            'required' => 'user.required',
            'email' => 'user.email',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['帳號密碼不符或該組帳號尚未開通。'],
            ]);
        }

        if ($user->status !== 1) {
            throw ValidationException::withMessages([
                'email' => ['帳號密碼不符或該組帳號尚未開通。'],
            ]);
        }

        $token = $user->createToken($request->device)->plainTextToken;
        return response(['tk' => $token]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|max:255|same:password_confirm',
            'name' => 'required|string|max:255',
            'biology_departments' => 'nullable|array',
            'biology_departments.*' => 'string|max:30',
            'password_confirm' => [
                Rule::requiredIf(function () use ($request) {
                    return !!$request->get('password');
                }),
            ],
        ], [
            'required' => 'user.required',
            'email' => 'user.email',
            'same' => '「:attribute」與「:other」需一致',
            'unique' => '已被使用',
        ], [
            'password' => '密碼',
            'password_confirm' => '再次確認密碼',
        ]);

        DB::beginTransaction();
        try {
            $user = new User();
            $user->name = $request->get('name');
            // 公開註冊一律是一般帳號；只有已登入的管理員（後台新增使用者）可以指定角色
            $operator = auth('sanctum')->user();
            $isAdmin = $operator && (int) $operator->role_id === User::ROLE_ADMIN;
            $user->role_id = $isAdmin && (int) $request->get('role') === User::ROLE_ADMIN
                ? User::ROLE_ADMIN
                : User::ROLE_GENERAL;
            $user->email = $request->get('email');
            $user->password = Hash::make($request->get('password'));
            $user->biology_departments = implode(',', $request->get('biology_departments') ?? []);
            $user->status = 2; // 新的帳號皆為等待開通
            $user->save();

            DB::commit();

            # 寄信給管理員通知需要開通
            $adminEmails = User::where('role_id',1)->where('status',1)->pluck('email')->toArray();
            Mail::bcc($adminEmails)->send(new Email('有新的註冊帳號', '[TaiCOL] 註冊帳號通知', '管理員'));

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[user store]', ['exception' => $e]);
            return response()->json(['message' => '建立失敗'], 500);
        }
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|integer|in:' . User::STATUS_DISABLE . ',' . User::STATUS_ENABLE . ',' . User::STATUS_WAITING,
        ], [
            'required' => 'user.required',
            'email' => 'user.email',
        ]);

        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => '找不到此使用者'], 404);
        }

        $originalStatus =  $user->status;

        $user->status = (int) $request->get('status');
        $user->save();

        # 原本不是開通 後來變成開通 寄信通知

        if ($originalStatus != 1 && $user->status == 1){
            Mail::to($user->email)->send(new Email('您在物種學名管理工具註冊的帳號已經開通，歡迎使用～<br>
                                                    Your user account in TaiCOL - Name Tool has been activated. Welcome.<br>
                                                    https://nametool.taicol.tw/', 'TaiCOL物種學名管理工具 - 註冊帳號開通通知',$user->name));
         }

        return response([]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'status' => 'required',
            'role' => 'required|in:1,0',
            'biology_departments' => 'nullable|array',
            'biology_departments.*' => 'string|max:30',
            'password' => [
                'same:password_confirm',
                Rule::requiredIf(function () use ($request) {
                    return !!$request->get('password_confirm');
                }),
            ],
            'password_confirm' => [
                Rule::requiredIf(function () use ($request) {
                    return !!$request->get('password');
                }),
            ]
        ], [
            'required' => 'user.required',
            'email' => 'user.email',
            'same' => '「:attribute」與「:other」需一致'
        ], [
            'password' => '密碼',
            'password_confirm' => '再次確認密碼',
        ]);

        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => '找不到此使用者'], 404);
        }

        $originalStatus =  $user->status;

        $password = $request->get('password');

        $user->name = $request->get('name');
        $user->role_id = $request->get('role', 0);
        $user->biology_departments = implode(',', $request->get('biology_departments') ?? []);

        if ($password != '' && $password == $request->get('password_confirm')) {
            $user->password = Hash::make($request->get('password'));
        }

        $user->save();

        # 原本不是開通 後來變成開通 寄信通知

        if ($originalStatus != 1 && $user->status == 1){
            Mail::to($user->email)->send(new Email('您在物種學名管理工具註冊的帳號已經開通，歡迎使用～<br>
                                                    Your user account in TaiCOL - Name Tool has been activated. Welcome.<br>
                                                    https://nametool.taicol.tw/','TaiCOL物種學名管理工具 - 註冊帳號開通通知', $user->name));
         }

        return response(['user' => $user]);
    }

    public function list(Request $request)
    {
        $usersQuery = User::query();

        // 前端排序欄位對應到 users 的欄位（users 沒有 last_name；也避免任意欄位名稱進 orderBy）
        $sortable = ['last_name' => 'name', 'name' => 'name', 'status' => 'status', 'id' => 'id'];
        $sortby = $sortable[$request->get('sortby')] ?? null;

        if ($sortby) {
            $usersQuery->orderBy($sortby, $request->get('direction') === 'desc' ? 'desc' : 'asc');
        }
    
        $users = $usersQuery->paginate(20);

        return response([
            'message' => 'success',
            'total' => $users->total(),
            'data' => $users->items(),
            'per_page' => $users->perPage(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
        ]);
    }


    public function namespaces(Request $request)
    {
        // 給生物誌（biota）用：與 /api/biota 相同，以 token 參數驗證，沒設定 token 時一律拒絕
        // 升級分支 0-7 已把 BIOTA_TOKEN 收進 config('services.biota.token')；dev 尚未有這個設定時退回讀 env
        $expected = (string) config('services.biota.token', env('BIOTA_TOKEN'));
        if ($expected === '' || !hash_equals($expected, (string) $request->get('token'))) {
            return response()->json(['message' => 'Incorrect token'], 403);
        }

        $request->validate(['email' => 'required|email|max:255']);

        $email = $request->get('email');
        $user = User::where('email', $email)->first();

        if (!$user) {
            return response([
                'namespaces' => [],
            ]);        
        }

        $namespaces = MyNamespace::where('user_id', $user->id)
            ->pluck('id');

        return response([
            'namespaces' => $namespaces,
        ]);
    }


}
