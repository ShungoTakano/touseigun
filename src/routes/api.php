<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Carbon;
use App\Http\Controllers\LearningLogController;
use Illuminate\Support\Facades\Storage;
use App\LearningLog;
use Illuminate\Support\Facades\Log;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// --- R-001: 問題リストの取得 ---
Route::get('/problems', function () {
    $problems = DB::table('problems')->get();
    return response()->json($problems);
});

// --- R-002: 個別問題(JSON)の取得 ---
Route::get('/problems/{id}', function (string $id) {
    $problem = DB::table('problems')->find($id);
    if (!$problem) {
        return response()->json(['message' => 'Problem not found'], 404);
    }

    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");

    if (!File::exists($filePath)) {
        return response()->json(['message' => "File not found at: {$filePath}"], 404);
    }

    $jsonContent = File::get($filePath);
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', $jsonContent);
    $data = json_decode($jsonContent);
    if (is_null($data)) {
        return response()->json(['message' => 'Failed to decode JSON file', 'file' => $filename], 500);
    }
    return response()->json($data);
});


// --- R-001: セッションと進捗状況の取得 ---
Route::get('/sessions/{id}', function (string $id) {
    $session = DB::table('learning_sessions')->find($id);
    if (!$session) {
        return response()->json(['message' => 'Session not found'], 404);
    }

    $progress = DB::table('learning_progress')
                  ->where('session_id', $id)
                  ->orderBy('challenge_index', 'asc')
                  ->get();

    $problem = DB::table('problems')->find($session->problem_id);
    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    return response()->json([
        'session' => $session,
        'progress' => $progress,
        'problem_data' => $problemData
    ]);
});


// --- R-001: 【テスト用】新しい学習セッションの開始 ---
Route::get('/create-session/{problem_id}', function (string $problem_id) {

    $problem = DB::table('problems')->find($problem_id);
    if (!$problem) {
        return response()->json(['message' => 'Problem not found'], 404);
    }

    $sessionId = DB::table('learning_sessions')->insertGetId([
        'problem_id' => $problem_id,
        'start_time' => Carbon::now(),
        'status' => 'in_progress',
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ]);

    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    $challenges = $problemData->challenges ?? [];
    $progressToInsert = [];

    foreach ($challenges as $index => $challenge) {
        $progressToInsert[] = [
            'session_id' => $sessionId,
            'challenge_index' => $index,
            'is_learned' => false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }

    if (!empty($progressToInsert)) {
        DB::table('learning_progress')->insert($progressToInsert);
    }
    // 1. DBから、今作成したセッションと進捗を取得し直す
    $session = DB::table('learning_sessions')->find($sessionId);
    $progress = DB::table('learning_progress')
                    ->where('session_id', $sessionId)
                    ->orderBy('challenge_index', 'asc')
                    ->get();
    $problem = DB::table('problems')->find($problem_id); // (これは上にある $problem を再利用可)

    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    // 2. redirect する代わりに、JSON を返す
    return response()->json([
        'session' => $session,
        'progress' => $progress,
        'problem_data' => $problemData
    ]);
});

// --- R-003: 変数変化問題の回答 ---
Route::post('/progress/{progress_id}/trace', function (string $progress_id, Request $request) {
    $userAnswer = $request->input('answer');

    $progress = DB::table('learning_progress')->find($progress_id);
    $session = DB::table('learning_sessions')->find($progress->session_id);
    $problem = DB::table('problems')->find($session->problem_id);

    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    $challenge = $problemData->challenges[$progress->challenge_index];
    $correctAnswer = $challenge->variable_trace_problem->correct_answer;

    if ($userAnswer == $correctAnswer) {
        LearningLog::create([
            'session_id' => $progress->session_id,
            'action' => 'answer_trace_correct',
            'details' => ['progress_id' => $progress_id, 'answer' => $userAnswer],
        ]);
        return response()->json(['status' => 'correct']);
    } else {
        return response()->json(['status' => 'incorrect'], 422);
    }
});


// --- R-004 / R-005: 要求記述問題の回答 ---
Route::post('/progress/{progress_id}/requirement', function (string $progress_id, Request $request) {
    $userAnswer = $request->input('answer');

    $progress = DB::table('learning_progress')->find($progress_id);
    $session = DB::table('learning_sessions')->find($progress->session_id);
    $problem = DB::table('problems')->find($session->problem_id);

    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    $challenge = $problemData->challenges[$progress->challenge_index];
    $reqProblem = $challenge->requirement_description_problem;
    $correctAnswer = $reqProblem->correct_answer;

    if ($userAnswer == $correctAnswer) {
        return response()->json(['status' => 'correct']);
    }

    $errorKey = implode('_', $userAnswer);

    if (isset($reqProblem->error_scenarios->$errorKey)) {
        $errorData = $reqProblem->error_scenarios->$errorKey;
        return response()->json([
            'status' => 'incorrect_with_scenario',
            'error_key' => $errorKey,
            'error_data' => $errorData
        ], 422);
    } else {
        return response()->json(['status' => 'incorrect'], 422);
    }
});


// --- R-006: 機能記述（自由記述）の保存 ---
Route::post('/progress/{progress_id}/function', function (string $progress_id, Request $request) {
    $description = $request->input('description');

    DB::table('learning_progress')
        ->where('id', $progress_id)
        ->update([
            'user_function_description' => $description,
            'is_learned' => true,
            'updated_at' => Carbon::now()
        ]);

    return response()->json(['status' => 'success']);
});


// --- R-007: 並び替え問題の回答 ---
Route::post('/sessions/{session_id}/order', function (string $session_id, Request $request) {
    $userOrder = $request->input('order');

    $session = DB::table('learning_sessions')->find($session_id);
    $problem = DB::table('problems')->find($session->problem_id);
    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    $correctOrder = $problemData->correct_requirement_order;

    if ($userOrder == $correctOrder) {
        return response()->json(['status' => 'correct']);
    } else {
        return response()->json(['status' => 'incorrect'], 422);
    }
});

// --- R-008: 最終問題（問題文作成）の回答 ---
Route::post('/sessions/{session_id}/complete', function (string $session_id, Request $request) {
    $userAnswer = $request->input('answer');

    $session = DB::table('learning_sessions')->find($session_id);
    $problem = DB::table('problems')->find($session->problem_id);
    $filename = $problem->problem_json_file;
    $filePath = storage_path("app/problems/{$filename}");
    $jsonContent = preg_replace('/^\xEF\xBB\xBF/', '', File::get($filePath));
    $problemData = json_decode($jsonContent);

    $correctAnswer = $problemData->final_problem_statement->correct_answer;

    if ($userAnswer == $correctAnswer) {
        DB::table('learning_sessions')
            ->where('id', $session_id)
            ->update([
                'status' => 'completed',
                'end_time' => Carbon::now()
            ]);

        LearningLog::create([
            'session_id' => $session_id,
            'action' => 'session_completed',
            'details' => ['answer' => $userAnswer],
        ]);

        return response()->json(['status' => 'correct']);
    } else {
        return response()->json(['status' => 'incorrect'], 422);
    }
});
//Route::post('/save-log-file', [LearningLogController::class, 'store']);
// ★ 2. [修正] 最後の /log-action ルートを以下で置き換える
Route::post('/log-action', [LearningLogController::class, 'store']);
