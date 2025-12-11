<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB; // DBファサードを使用

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// 【追加】R-001: 問題リストを取得するAPI
Route::get('/problems', function () {
    // problemsテーブルから全件取得してJSONで返す
    $problems = DB::table('problems')->get();
    return response()->json($problems);
});
