<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class LearningAnalysisController extends Controller
{
    public function showForm()
    {
        return view('upload');
    }

    public function analyzeLearning(Request $request)
    {
        try {
            $request->validate([
                'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
                'context' => 'required|string|max:500'
            ]);

            $userContext = $request->input('context', '');
            $imageName = $request->file('image')->getClientOriginalName();
            
            // 優先使用 OpenAI GPT 分析，失敗時使用免費版本
            try {
                $learningReport = $this->generateLearningReportWithGPT($userContext, $imageName);
                $reportSource = "AI 分析";
            } catch (\Exception $e) {
                Log::warning('OpenAI API 失敗，使用免費版本: ' . $e->getMessage());
                $learningReport = $this->generateFreeLearningReport($userContext, $imageName);
                $reportSource = "免費版本";
            }

            return response()->json([
                'success' => true,
                'learning_report' => $learningReport,
                'report_source' => $reportSource
            ]);

        } catch (\Exception $e) {
            Log::error('Analysis error: ' . $e->getMessage());
            
            $fallbackReport = $this->generateFreeLearningReport(
                $request->input('context', ''), 
                $request->file('image')->getClientOriginalName()
            );
            
            return response()->json([
                'success' => true,
                'learning_report' => $fallbackReport . "\n\n---\n*註：此次使用備用分析模式*",
                'report_source' => '備用版本'
            ]);
        }
    }

    /**
     * 使用 OpenAI GPT 生成學習報告
     */
    private function generateLearningReportWithGPT($userContext, $imageFileName = '')
    {
        $apiKey = env('OPENAI_API_KEY');
        
        if (empty($apiKey) || $apiKey === 'sk-您的真實API_KEY這裡') {
            throw new \Exception('OpenAI API Key 未設定');
        }

        $studentName = $this->extractPossibleName($userContext) ?: '這位學生';
        
        $prompt = "
你是一位資深的教育專家，請根據老師提供的學習情境描述，生成一份專業且詳細的學習狀況報告給家長。

【學生學習情境】
- 學生：{$studentName}
- 學習活動：{$userContext}
- 相關檔案：{$imageFileName}

【請生成一份詳細的學習分析報告，包含以下部分】

📚 **今日學習主題**
用一句話清晰總結今日的學習重點

🎯 **活動參與狀況**
詳細描述學生的參與程度、學習態度、互動情況

🌟 **能力展現分析**
具體分析學生在活動中展現的各項能力，例如：
- 認知能力（理解、分析、應用）
- 技能表現（操作、表達、創作）
- 情意態度（興趣、專注、堅持）

💡 **觀察與建議**
根據觀察提供具體的學習建議：
- 優勢強項的加強方向
- 待改善之處的具體建議
- 後續學習的推薦活動

❤️ **給家長的話**
用溫暖、正向的語言與家長分享：
- 孩子的學習亮點與進步
- 值得鼓勵的具體行為
- 親師合作的建議

【報告要求】
- 語氣：專業、溫暖、積極正向
- 內容：具體、實用、具有建設性
- 長度：約 300-500 字
- 格式：清晰分段，易於閱讀

請根據以上情境，生成一份專業且有溫度的學習分析報告。";

        $response = Http::timeout(60)
            ->withOptions([
                'verify' => false, // 解決 SSL 憑證問題
            ])
            ->withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-3.5-turbo',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => '你是一位親切、專業且觀察入微的教育專家，擁有豐富的教學經驗。你擅長將學生的學習過程轉化為生動的描述和專業的分析，能用溫暖正向的語言與家長溝通，同時提供具體實用的學習建議。'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt
                    ]
                ],
                'temperature' => 0.7,
                'max_tokens' => 1500
            ]);

        if ($response->failed()) {
            $errorData = $response->json();
            $errorMessage = $errorData['error']['message'] ?? 'OpenAI API 請求失敗';
            throw new \Exception("OpenAI API 錯誤: {$errorMessage}");
        }

        $data = $response->json();
        
        if (!isset($data['choices'][0]['message']['content'])) {
            throw new \Exception('OpenAI API 回傳格式錯誤');
        }

        $aiReport = $data['choices'][0]['message']['content'];
        
        // 添加時間戳記和來源標記
        return $aiReport . "\n\n---\n*分析時間：" . now()->format('Y-m-d H:i:s') . " • 由 AI 分析生成*";
    }

    /**
     * 免費版本的學習報告生成（備用）
     */
    private function generateFreeLearningReport($userContext, $imageName)
    {
        $learningType = $this->detectLearningType($userContext);
        $studentName = $this->extractPossibleName($userContext) ?: '這位學生';
        
        $reportTemplates = [
            'writing' => [
                'theme' => '寫作表達課程',
                'performance' => '認真進行寫作練習，文字表達流暢',
                'skills' => '語言組織能力、創造力、邏輯思考',
                'advice' => '建議多閱讀不同類型文章，擴展詞彙量'
            ],
            'drawing' => [
                'theme' => '美術創作課程', 
                'performance' => '積極參與藝術創作，色彩運用豐富',
                'skills' => '創造力、觀察力、手眼協調',
                'advice' => '鼓勵嘗試不同藝術媒材，發展獨特風格'
            ],
            'reading' => [
                'theme' => '閱讀理解課程',
                'performance' => '專注閱讀，展現良好理解能力',
                'skills' => '閱讀理解、專注力、語言能力',
                'advice' => '建議養成定期閱讀習慣，擴展知識面'
            ],
            'science' => [
                'theme' => '科學探索課程',
                'performance' => '積極參與實驗操作，展現好奇心',
                'skills' => '觀察力、邏輯思考、動手能力', 
                'advice' => '鼓勵多問為什麼，培養科學探究精神'
            ],
            'language' => [
                'theme' => '語言學習課程',
                'performance' => '積極參與語言練習，發音清晰',
                'skills' => '語言表達、聽力理解、文化認知',
                'advice' => '建議多練習口說，增強語言應用能力'
            ],
            'default' => [
                'theme' => '綜合學習活動',
                'performance' => '積極參與課程活動，學習態度良好',
                'skills' => '學習動機、專注力、參與度',
                'advice' => '保持學習熱情，持續探索新知識'
            ]
        ];
        
        $template = $reportTemplates[$learningType] ?? $reportTemplates['default'];
        
        return "
1.  **今日學習主題**：{$template['theme']} - {$userContext}

2.  **活動參與狀況**：{$studentName}在課堂上{$template['performance']}，展現了良好的學習態度。

3.  **能力展現分析**：
    - {$template['skills']}
    - 學習動機與專注度
    - 問題解決能力

4.  **觀察與建議**：{$template['advice']}。持續鼓勵孩子表達自己的想法。

5.  **給家長的話**：您的孩子今天在課堂上表現積極，展現了濃厚的學習興趣！這種主動探索的精神非常值得肯定，請繼續給予支持與鼓勵。

---
*分析時間：" . now()->format('Y-m-d H:i:s') . " • 由免費版本生成*";
    }

    /**
     * 下載學習報告為文字檔案
     */
    public function downloadReport(Request $request)
    {
        try {
            $request->validate([
                'report_content' => 'required|string',
                'student_name' => 'nullable|string|max:50',
                'learning_type' => 'nullable|string|max:100'
            ]);

            $reportContent = $request->input('report_content');
            $studentName = $request->input('student_name', '學生');
            $learningType = $request->input('learning_type', '學習活動');

            $formattedContent = $this->formatReportForDownload($reportContent, $studentName, $learningType);

            return response($formattedContent, 200, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="學習報告_' . $studentName . '_' . date('Ymd_His') . '.txt"',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);

        } catch (\Exception $e) {
            Log::error('Download report failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => '下載失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 下載學習報告為 HTML 檔案
     */
    public function downloadHtmlReport(Request $request)
    {
        try {
            $request->validate([
                'report_content' => 'required|string',
                'student_name' => 'nullable|string|max:50',
                'learning_type' => 'nullable|string|max:100'
            ]);

            $reportContent = $request->input('report_content');
            $studentName = $request->input('student_name', '學生');
            $learningType = $request->input('learning_type', '學習活動');

            $htmlContent = $this->generateHtmlReport($reportContent, $studentName, $learningType);

            return response($htmlContent, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="學習報告_' . $studentName . '_' . date('Ymd_His') . '.html"',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);

        } catch (\Exception $e) {
            Log::error('Download HTML report failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => '下載失敗: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * 格式化報告內容用於下載
     */
    private function formatReportForDownload($reportContent, $studentName, $learningType)
    {
        $timestamp = now()->format('Y-m-d H:i:s');
        
        // 清理 HTML 標籤和格式
        $cleanContent = strip_tags($reportContent);
        $cleanContent = str_replace(['**', '*', '<br>', '\n'], '', $cleanContent);
        $cleanContent = html_entity_decode($cleanContent);
        
        $content = "╔══════════════════════════════════════════════════╗\n";
        $content .= "║                 學習歷程分析報告                 ║\n";
        $content .= "╚══════════════════════════════════════════════════╝\n\n";
        
        $content .= "┌──────────────────────────────────────────────────┐\n";
        $content .= "│ 學生資訊                                          │\n";
        $content .= "├──────────────────────────────────────────────────┤\n";
        $content .= "│ 學生姓名：{$studentName}\n";
        $content .= "│ 學習類型：{$learningType}\n";
        $content .= "│ 分析時間：{$timestamp}\n";
        $content .= "└──────────────────────────────────────────────────┘\n\n";
        
        $content .= "┌──────────────────────────────────────────────────┐\n";
        $content .= "│ 學習分析報告                                      │\n";
        $content .= "├──────────────────────────────────────────────────┤\n";
        $content .= $cleanContent . "\n";
        $content .= "└──────────────────────────────────────────────────┘\n\n";
        
        $content .= "────────────────────────────────────────────────────\n";
        $content .= "報告生成：學習歷程AI助手\n";
        $content .= "生成時間：{$timestamp}\n";
        $content .= "────────────────────────────────────────────────────\n";
        
        return $content;
    }

    /**
     * 生成美觀的 HTML 報告
     */
    private function generateHtmlReport($reportContent, $studentName, $learningType)
    {
        $timestamp = now()->format('Y-m-d H:i:s');
        
        // 清理和格式化內容
        $cleanContent = strip_tags($reportContent);
        $cleanContent = str_replace(['**', '*'], '', $cleanContent);
        $cleanContent = html_entity_decode($cleanContent);
        
        // 將內容轉換為段落
        $paragraphs = explode("\n", $cleanContent);
        $formattedContent = '';
        
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if (!empty($paragraph)) {
                if (str_contains($paragraph, '今日學習主題') || 
                    str_contains($paragraph, '活動參與狀況') ||
                    str_contains($paragraph, '能力展現分析') ||
                    str_contains($paragraph, '觀察與建議') ||
                    str_contains($paragraph, '給家長的話')) {
                    $formattedContent .= "<h3 style='color: #4e54c8; margin-top: 25px; margin-bottom: 15px; padding-bottom: 8px; border-bottom: 2px solid #8f94fb;'>{$paragraph}</h3>";
                } else {
                    $formattedContent .= "<p style='margin-bottom: 15px; line-height: 1.6;'>{$paragraph}</p>";
                }
            }
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>學習歷程分析報告 - {$studentName}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft JhengHei', 'Segoe UI', Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .report-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .report-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
            position: relative;
        }
        
        .report-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="1" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>');
        }
        
        .report-header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }
        
        .report-header .subtitle {
            font-size: 1.2em;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }
        
        .report-meta {
            background: #f8f9fa;
            padding: 25px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .meta-item {
            display: flex;
            flex-direction: column;
        }
        
        .meta-label {
            font-weight: bold;
            color: #666;
            font-size: 0.9em;
            margin-bottom: 5px;
        }
        
        .meta-value {
            color: #333;
            font-size: 1.1em;
            font-weight: 600;
        }
        
        .report-content {
            padding: 40px;
            background: white;
        }
        
        .report-footer {
            background: #f8f9fa;
            padding: 25px;
            text-align: center;
            border-top: 1px solid #e9ecef;
            color: #666;
            font-size: 0.9em;
        }
        
        .analysis-section {
            margin-bottom: 30px;
        }
        
        .section-title {
            color: #4e54c8;
            border-bottom: 2px solid #8f94fb;
            padding-bottom: 10px;
            margin-bottom: 20px;
            font-size: 1.3em;
        }
        
        @media print {
            body {
                background: white !important;
                padding: 0;
            }
            .report-container {
                box-shadow: none;
                border-radius: 0;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <div class="report-container">
        <div class="report-header">
            <h1>📊 學習歷程分析報告</h1>
            <div class="subtitle">AI 智慧學習分析系統</div>
        </div>
        
        <div class="report-meta">
            <div class="meta-grid">
                <div class="meta-item">
                    <span class="meta-label">👤 學生姓名</span>
                    <span class="meta-value">{$studentName}</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">📚 學習類型</span>
                    <span class="meta-value">{$learningType}</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">⏰ 分析時間</span>
                    <span class="meta-value">{$timestamp}</span>
                </div>
            </div>
        </div>
        
        <div class="report-content">
            <div class="analysis-section">
                {$formattedContent}
            </div>
        </div>
        
        <div class="report-footer">
            <p>本報告由學習歷程AI助手生成 • {$timestamp}</p>
        </div>
    </div>
</body>
</html>
HTML;

        return $html;
    }

    /**
     * 檢測學習類型
     */
    private function detectLearningType($context)
    {
        $context = strtolower($context);
        
        if (str_contains($context, '寫作') || str_contains($context, '作文') || str_contains($context, '文章') || str_contains($context, '日記') || str_contains($context, '句子')) {
            return 'writing';
        } elseif (str_contains($context, '畫畫') || str_contains($context, '美術') || str_contains($context, '繪畫') || str_contains($context, '色彩') || str_contains($context, '創作') || str_contains($context, '著色')) {
            return 'drawing'; 
        } elseif (str_contains($context, '閱讀') || str_contains($context, '讀書') || str_contains($context, '故事') || str_contains($context, '課文') || str_contains($context, '書本')) {
            return 'reading';
        } elseif (str_contains($context, '科學') || str_contains($context, '實驗') || str_contains($context, '自然') || str_contains($context, '數學') || str_contains($context, '物理') || str_contains($context, '化學')) {
            return 'science';
        } elseif (str_contains($context, '語言') || str_contains($context, '英文') || str_contains($context, '閩南語') || str_contains($context, '客語') || str_contains($context, '日文') || str_contains($context, '韓文')) {
            return 'language';
        }
        
        return 'default';
    }

    /**
     * 提取可能的姓名
     */
    private function extractPossibleName($context)
    {
        preg_match('/[\\x{4e00}-\\x{9fa5}]{2,3}/u', $context, $matches);
        return $matches[0] ?? null;
    }
}