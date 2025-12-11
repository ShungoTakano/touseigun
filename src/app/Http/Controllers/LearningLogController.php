<?php
// src/app/Http/Controllers/LearningLogController.php

namespace App\Http\Controllers;

//use App\Http\Controllers\Controller;
use App\LearningLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class LearningLogController extends Controller
{
    /**
     * 学習ログをファイルとして保存する
     * (注: store メソッド を 'saveFile' のロジックで上書き)
     */
    public function store(Request $request)
    {
        $data = $request->all();
        if (empty($data)) {
            $data = json_decode($request->getContent(), true);
        }

        $sessionId = $data['session_id'] ?? 'unknown_session';
        $logs = $data['logs'] ?? [];

        if (empty($logs)) {
            return response()->json(['success' => false, 'message' => 'No logs provided'], 400);
        }
        $logsToInsert = [];

        // App.vueから送られてくるタイムスタンプ (ISO文字列) を 'created_at' に使う
        foreach ($logs as $logEntry) {
            $details = $logEntry['details'] ?? null;

            // details が配列やオブジェクトでない場合は null に設定
            if (!is_array($details) && !is_object($details)) {
                $details = null;
            }

            $logsToInsert[] = [
                'session_id' => $logEntry['session_id'] ?? $sessionId,
                'action' => $logEntry['action'] ?? 'unknown_action',
                'details' => $details,
                'created_at' => $logEntry['timestamp'] ?? now(), // Vue側のタイムスタンプ
                'updated_at' => $logEntry['timestamp'] ?? now(),
            ];
        }

        try {
            // ★ LearningLog モデルの $casts (JSON変換) を活かすため、
            // Eloquent の create() を使って1件ずつ挿入
            // (注: DB::table()->insert() では $casts が機能しません)
            foreach ($logsToInsert as $logData) {
                LearningLog::create($logData);
            }

        } catch (\Exception $e) {
            // エラーが発生した場合、Laravelのログファイル (storage/logs/laravel.log) に記録
            Log::error('Failed to insert learning logs: ' . $e->getMessage(), [
                'data' => $data // 受信したデータも記録
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'inserted_count' => count($logsToInsert)]);
    }
}
