<?php
// test_gemini_fixed.php
require_once __DIR__ . '/vendor/autoload.php';

$api_key = 'AIzaSyBc64SaKqhi_As2xB0-BK1VTDBtee5ayho'; // 您的金鑰

$client = new GuzzleHttp\Client(['verify' => false, 'timeout' => 30]);

try {
    echo "測試 API 金鑰: " . substr($api_key, 0, 10) . "...\n";
    
    // 使用正確的模型名稱
    $response = $client->post("https://generativelanguage.googleapis.com/v1/models/gemini-1.5-pro:generateContent?key={$api_key}", [
        'json' => [
            'contents' => [
                [
                    'parts' => [
                        ['text' => '請用繁體中文說「你好，測試成功！」']
                    ]
                ]
            ]
        ]
    ]);
    
    $result = json_decode($response->getBody(), true);
    $answer = $result['candidates'][0]['content']['parts'][0]['text'];
    
    echo "✅ 成功！\n";
    echo "回應: {$answer}\n";
    
} catch (Exception $e) {
    echo "❌ 失敗: " . $e->getMessage() . "\n";
    
    // 如果還是失敗，嘗試其他模型
    if (strpos($e->getMessage(), '404') !== false) {
        echo "💡 嘗試其他模型...\n";
        testAlternativeModels($api_key);
    }
}

function testAlternativeModels($api_key) {
    $client = new GuzzleHttp\Client(['verify' => false, 'timeout' => 30]);
    $models = ['gemini-1.0-pro', 'gemini-pro', 'models/gemini-pro'];
    
    foreach ($models as $model) {
        try {
            echo "嘗試模型: {$model}\n";
            $response = $client->post("https://generativelanguage.googleapis.com/v1/models/{$model}:generateContent?key={$api_key}", [
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => '測試']
                            ]
                        ]
                    ]
                ]
            ]);
            echo "✅ 可用模型: {$model}\n";
            return $model;
        } catch (Exception $e) {
            echo "❌ {$model} 不可用\n";
        }
    }
    return null;
}
?>