<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('/login', 'UserController@login');
Route::post('/users', 'UserController@store');
Route::get('/user/namespace', 'UserController@namespaces');

Route::get('/search', 'SearchController@index');
Route::get('/search-references', 'SearchController@reference');
Route::get('/search-taxon-names', 'SearchController@taxonName');
Route::get('/search-persons', 'SearchController@person');

Route::get('/countries', 'CountryController@index');
Route::get('/nomenclatures', 'NomenclatureController@index');
Route::get('/ranks', 'RankController@index');
Route::get('/edit-logs', 'EditLogController@logs');

Route::get('/persons/{id}', 'PersonController@show');
Route::get('/persons/{id}/references', 'PersonController@references');
Route::get('/persons/{id}/type-specimens', 'PersonController@typeSpecimens');

Route::resource('references', 'ReferenceController')->only('index', 'show');
Route::get('references/{id}/usages', 'ReferenceController@usages');
Route::get('citations', 'ReferenceController@citations');

Route::get('simple-taxon-names', 'TaxonNameController@simpleIndex');
Route::get('taxon-names', 'TaxonNameController@index');
Route::get('taxon-names/{id}', 'TaxonNameController@show');
Route::get('taxon-names/{id}/references', 'TaxonNameController@references');
Route::get('taxon-names/{id}/accepted', 'TaxonNameController@accepted');
Route::get('taxon-names/{id}/homonyms', 'TaxonNameController@homonyms');
Route::get('taxon-names/{id}/homotypic', 'TaxonNameController@homotypic');
Route::get('taxon-names/{id}/synonyms', 'TaxonNameController@synonyms');
Route::get('taxon-names/{id}/sub-taxon-names', 'TaxonNameController@subTaxonNames');
Route::get('taxon-names/{id}/common-names', 'TaxonNameController@commonNames');
Route::get('taxon-names/{id}/parents', 'TaxonNameController@parents');
Route::get('taxon-names/{id}/per_usages', 'TaxonNameController@per_usages');
Route::get('taxon-names/{id}/type-specimens', 'TaxonNameController@typeSpecimens');
Route::get('/doi', 'ReferenceController@fetchDoi');
Route::get('/higher-taxa', 'ReferenceUsageController@higherTaxa');
Route::post('/selected-usages', 'ReferenceUsageController@usages');
Route::get('/tmp-usages', 'ReferenceUsageController@tmpUsages');
Route::get('/selected-references', 'ReferenceUsageController@references');

// biota
Route::get('/biota', 'MyNamespaceUsageController@biota');
// Route::get('/usage/preview', 'MyNamespaceUsageController@usage_preview');

// 更新服務通知（job blocked／failed），用 X-Notify-Token 驗證，不走登入
Route::post('/update-service/notify', 'UpdateServiceController@notify');


// 寫入頻率限制 api-write 只計 POST/PUT/DELETE（RouteServiceProvider）
Route::middleware(['auth:sanctum', 'throttle:api-write'])->group(function () {
    Route::get('/user', 'UserController@index');
    Route::post('/logout', 'UserController@logout');

    // 人名
    Route::post('/persons', 'PersonController@store');
    Route::put('/persons/{id}', 'PersonController@update');
    Route::get('/persons', 'PersonController@index');

    Route::get('/books', 'BookController@index');

    // 文獻、學名沒有 create / edit / destroy（皆軟刪除、前端無刪除），只保留有實作的方法
    Route::resource('references', 'ReferenceController')->only('store', 'update');
    Route::get('references/{id}/info', 'ReferenceController@info');
    Route::post('/fetch/reference/ai', 'ReferenceController@fetchReferenceAi');
    Route::post('/fetch/reference/ai/bind', 'ReferenceController@bindReferenceAi');

    Route::resource('taxon-names', 'TaxonNameController')->only('store', 'update');
    Route::get('taxon-names/{id}/info', 'TaxonNameController@info');
    Route::get('taxon-names/{id}/usage-info', 'TaxonNameController@usage_info');

    // reference usage edit
    Route::get('references/{id}/usages-edit', 'ReferenceUsageController@index');
    Route::get('references/{id}/usages-edit/{usageId}', 'ReferenceUsageController@show');
    Route::post('reference/{id}/usages-edit', 'ReferenceUsageController@store');
    Route::put('references/{id}/usages-edit/{usageId}', 'ReferenceUsageController@update');
    Route::put('reference/{id}/usages-properties', 'ReferenceUsageController@updateUsageProperties');

    // 新增俗名
    Route::post('common-name', 'ReferenceUsageController@updateCommonName');

    // 我的名錄（個人資料：namespace.owner 檢查擁有者，不存在 404、非擁有者 403）
    Route::resource('namespaces', 'MyNamespaceController')
        ->only('index', 'show', 'store', 'update', 'destroy')
        ->middleware('namespace.owner:namespace');
    Route::post('namespaces/import/{referenceId}', 'MyNamespaceController@import');

    Route::middleware('namespace.owner:namespaceId')->group(function () {
        Route::get('namespaces/{namespaceId}/usages', 'MyNamespaceUsageController@index');
        Route::post('namespaces/{namespaceId}/usages', 'MyNamespaceUsageController@store');
        Route::get('namespaces/{namespaceId}/names', 'MyNamespaceUsageController@createName');
        Route::post('namespaces/{namespaceId}/import/nameandusage', 'MyNamespaceUsageController@addNameAndUsage');

        Route::post('namespaces/{namespaceId}/clear', 'MyNamespaceUsageController@clear');

        Route::get('namespaces/{namespaceId}/usages/{usageId}', 'MyNamespaceUsageController@show');
        Route::put('namespaces/{namespaceId}/usages/{usageId}', 'MyNamespaceUsageController@update');
        Route::put('namespaces/{namespaceId}/usages-properties', 'MyNamespaceUsageController@updateUsageProperties');
    });

    Route::post('/import/namespaces/{id}/usages', 'MyNamespaceUsageController@import')
        ->middleware('namespace.owner:id');
    // 匯出名錄（原本不用登入，任何人猜到 id 就能下載）
    Route::get('/export/namespaces/{id}/usages', 'MyNamespaceUsageController@export')
        ->middleware('namespace.owner:id');
    Route::get('/import/logs/latest', 'ImportLogController@latest');
    Route::get('/import/logs/{id}', 'ImportLogController@show');
    Route::post('/import/logs/{id}/dismiss', 'ImportLogController@dismiss');
    Route::post('/import/logs/{id}/cancel', 'ImportLogController@cancel');
    Route::post('/import/checklist/usages', 'MyNamespaceUsageController@importChecklist');
    Route::post('/clear/checklist/usages', 'MyNamespaceUsageController@clearChecklist');
    Route::post('/fetch/namespace/usage/ai', 'MyNamespaceUsageController@fetchUsageAi');

    Route::middleware('auth.admin')->group(function () {
        Route::get('/users', 'UserController@list');
        Route::get('/users/{id}', 'UserController@getUser');
        Route::put('/users/{id}', 'UserController@update');
        Route::put('/users/{id}/status', 'UserController@updateStatus');
        Route::post('/users/{id}', 'UserController@store');

        Route::post('/import/persons', 'PersonController@import');
        Route::post('/import/references', 'ReferenceController@import');
        Route::post('/import/taxon-names', 'TaxonNameController@import');

        // 檢查usage（勾 is_checked 會影響名錄更新的把關，只開放管理員）
        Route::get('/get-unchecked-usage', 'ReferenceUsageController@getUncheckedUsage');
        Route::get('/update-usage-check', 'ReferenceUsageController@updateUsageCheck');
        Route::post('/update-usage-checked', 'ReferenceUsageController@updateUsageChecked');

        // 名錄更新（更新服務）
        Route::get('/update-service/status', 'UpdateServiceController@status');
        Route::get('/update-service/jobs', 'UpdateServiceController@index');
        Route::post('/update-service/jobs', 'UpdateServiceController@store');
        Route::get('/update-service/jobs/{id}', 'UpdateServiceController@show')->whereNumber('id');
        Route::get('/update-service/jobs/{id}/log', 'UpdateServiceController@log')->whereNumber('id');
        Route::get('/update-service/jobs/{id}/export', 'UpdateServiceController@export')->whereNumber('id');
        Route::get('/update-service/jobs/{id}/publish-preview', 'UpdateServiceController@publishPreview')->whereNumber('id');

        // 版本名錄檢核結果（api_taxon_issue）管理
        Route::get('/taxon-issues', 'TaxonIssueController@index');
        Route::get('/taxon-issues/export', 'TaxonIssueController@export');
        Route::post('/taxon-issues/update', 'TaxonIssueController@update');
    });

    Route::resource('/favorite-folders', 'FavoriteFolderController')->only('index', 'show', 'store', 'update');

    Route::get('/favorite-folders-status', 'FavoriteFolderController@getFolderWithItemStatus');

    Route::resource('/favorite-folders/{folderId}/items', 'FavoriteItemController')->only('index', 'store', 'destroy');
});
