<?php
// src/app/Http/Controllers/SessionController.php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Problem; // ★ 'Problem' モデルを使用
use App\LearningSession; // ★ 'LearningSession' モデルを使用
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File; // ★ File を使用
use Illuminate\Support\Facades\Storage; // ★ Storage を使用

class SessionController extends Controller
{
    public function create($problemId)
    {
        // 1. 問題IDから 'problem' モデルを取得
        $problem = \App\Problem::findOrFail($problemId);

        // 2. ★ 新しいセッションを作成し、DBに保存 ★
        $session = new \App\LearningSession();
        // (もし user_id があれば auth()->id() などをセット)
        //$session->problem_id = $problem->id; // (learning_sessions に problem_id があると仮定)
        $session->status = 'in_progress'; // (C#版の 'session' データに合わせる)
        $session->start_time = now();
        $session->save(); // ★ これでDBに保存される

        // 3. JSON ファイルを読み込む (C#版 と同じロジック)
        $jsonPath = 'problems/' . $problem->problem_json_file;
        if (!\Illuminate\Support\Facades\Storage::disk('local')->exists($jsonPath)) {
            return response()->json(['error' => 'Problem JSON file not found.'], 404);
        }
        $problemData = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get($jsonPath));

        // 4. Vue に返すデータ (C#版 の 'session' と 'problem_data')
        return response()->json([
            'session' => $session, // ★ DBから取得したセッション (id が 50 などになっている)
            'progress' => [], // (C#版の 'progress')
            'problem_data' => $problemData
        ]);
    }
}
