<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LearningAnalysisController;

// 主要頁面路由
Route::get('/', [LearningAnalysisController::class, 'showForm']);

// 學習分析功能路由
Route::post('/analyze', [LearningAnalysisController::class, 'analyzeLearning'])->name('analyze.learning');

// 報告下載路由
Route::post('/download-report', [LearningAnalysisController::class, 'downloadReport'])->name('download.report');
Route::post('/download-html-report', [LearningAnalysisController::class, 'downloadHtmlReport'])->name('download.html.report');

// 測試路由（可選）
Route::get('/test-api', function() {
    try {
        $apiKey = env('OPENAI_API_KEY');
        
        if (empty($apiKey)) {
            return '❌ API Key 未設定';
        }
        
        return '✅ 環境設定正確';
        
    } catch (\Exception $e) {
        return '❌ 錯誤: ' . $e->getMessage();
    }
});