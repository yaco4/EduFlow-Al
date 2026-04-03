<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/php-error.log');

try {
    $raw   = file_get_contents('php://input');
    $input = json_decode($raw ?: '[]', true) ?: [];
    $text  = trim((string)($input['text'] ?? ''));

    if (!function_exists('openai_chat')) {
        @require_once __DIR__ . '/openai.php';
        if (!function_exists('openai_chat')) { function openai_chat(array $m, float $t=0.2): ?array { return null; } }
    }

    /* ---------- 正規化（容錯） ---------- */
    function normalize_str($s): string {
        $s = (string)($s ?? '');
        $s = str_replace(
            ['＋','　',' ',' ','，','。','！','？','、','－','（','）','：','；','／','・','‧'],
            ['+',' ',' ',' ', '.', '.', '!', '?', ',', '-', '(', ')', ':', ';', '/', '/', '/', '/'],
            $s
        );
        // plus / 加 → +
        $s = preg_replace('/\bplus\b/iu', '+', $s ?? '') ?? '';
        $s = str_replace(['加','＋'], '+', $s);
        // yoyo → 幼幼（常見口語）
        $s = preg_replace('/\byo\s*yo\b/iu', '幼幼', $s ?? '') ?? '';

        $s = mb_strtolower($s);
        $s = preg_replace('/[\s\-_.,()\\[\\]{}:;\'"~`/]/u', '', $s ?? '') ?? '';
        $s = preg_replace('/\++/u', '+', $s ?? '') ?? '';
        return $s;
    }
    function canonical_term($t): string {
        $t = normalize_str($t);
        $t = str_replace(['入門＋','入門加','入門plus'], '入門+', $t);
        $t = str_replace(['初階＋','初階加','初階plus'], '初階+', $t);
        $t = str_replace(['進階＋','進階加','進階plus'], '進階+', $t);
        return $t;
    }

    /* ---------- 依圖片課程定義索引集合 ---------- */
    function course_index_sets(): array {
        return [
            'ADV 滑步車系列' => [
                'adv滑步車','滑步車','滑步車課','滑步車班','adv平衡車','平衡車',
                // 幼幼變體
                '幼幼','入門(幼幼)','入門幼幼','幼幼班','幼幼入門','yoyo','yo yo',
                // 等級
                '入門','入門+','入門加','入門plus','入門升級',
                '初階','初階+','初階加','初階plus',
                '進階','進階+','進階班','進階plus',
            ],
            '蛇板課程' => [
                '蛇板','蛇板課','蛇板班',
                '蛇板入門','入門蛇板','蛇板基礎','蛇板初級','蛇板beginner',
                '蛇板進階','蛇板高階','蛇板進階班',
            ],
            '多元運動體驗課程' => [
                '多元運動體驗課程','多元運動','綜合運動','運動體驗',
                '綜合運動基礎班','多元體驗','綜合運動體驗',
            ],
            '夏令營系列' => [
                '夏令營','營隊','營期','夏令營活動','夏令營課程','綜合活動課程'
            ],
        ];
    }
    function index_terms(): array {
        $sets = course_index_sets();
        $flat = array_keys($sets);
        foreach ($sets as $arr) $flat = array_merge($flat, $arr);
        return array_values(array_unique($flat));
    }

    function detect_series_keywords(string $t): array {
        $sets = course_index_sets();
        $found = [];
        foreach ($sets as $series => $kws) {
            if (mb_stripos($t, $series) !== false) $found[$series][] = $series;
            foreach ($kws as $kw) if (mb_stripos($t, $kw) !== false) $found[$series][] = $kw;
        }
        return $found;
    }
    function simple_keywords(string $t): array {
        $out = [];
        foreach (index_terms() as $w) if (mb_stripos($t, $w) !== false) $out[] = $w;
        return array_values(array_unique($out));
    }

    /* ---------- 初始輸出 ---------- */
    $out = [
        'intent'              => '查詢',
        'course'              => '',
        'qty'                 => 1,
        'keywords'            => [],
        'reply'               => '',
        'series'              => '',
        'out_of_scope'        => false,
        'has_index'           => false,
        'matched_index_terms' => [],
    ];

    /* ---------- （可選）AI ---------- */
    $ai = openai_chat([
        ['role'=>'system','content'=>'輸出JSON：{"intent":"查詢|新增|刪除|清除對話|清空購物車|結帳","series":"","course":"","qty":1,"keywords":["..."]}。'],
        ['role'=>'user','content'=>$text]
    ], 0.1);
    if ($ai && isset($ai['choices'][0]['message']['content'])) {
        $j = json_decode((string)$ai['choices'][0]['message']['content'], true);
        if (is_array($j)) foreach ($out as $k => $_) if (array_key_exists($k, $j) && $j[$k] !== null) $out[$k] = $j[$k];
    }

    /* ---------- 回退解析 ---------- */
    if (!$ai){
        $t=$text;
        if (preg_match('/(結帳|買單)/u',$t))        $out['intent']='結帳';
        elseif (preg_match('/(清除對話)/u',$t))     $out['intent']='清除對話';
        elseif (preg_match('/(清空購物車|刪除購物車)/u',$t)) $out['intent']='清空購物車';
        elseif (preg_match('/(加|加入|新增|報名|我要)/u',$t)) $out['intent']='新增';
        elseif (preg_match('/(刪|移除)/u',$t))      $out['intent']='刪除';
        else                                         $out['intent']='查詢';

        if (preg_match('/(\d+)\s*(堂|個)/u',$t,$m)) $out['qty']=max(1,(int)$m[1]);

        $out['keywords'] = simple_keywords($t);
        $seriesMatch     = detect_series_keywords($t);
        if(!empty($seriesMatch)){
            $out['series']=array_keys($seriesMatch)[0];
            foreach($seriesMatch as $arr) $out['keywords']=array_values(array_unique(array_merge($out['keywords'],$arr)));
        }
        if($out['series']){
            foreach($out['keywords'] as $kw){
                if(preg_match('/幼幼|入門\+?|初階\+?|進階\+?/u',$kw)){ $out['course']=trim($out['series'].' '.$kw); break; }
                if(preg_match('/綜合運動基礎班|多元體驗/u',$kw)){        $out['course']=trim($out['series'].' '.$kw); break; }
            }
        }
    }

    /* ---------- 索引命中：放寬條件 ---------- */
    $normText = canonical_term($text);
    $matched  = [];
    foreach (index_terms() as $term) {
        $ct = canonical_term($term);
        if ($ct !== '' && mb_strpos($normText, $ct) !== false) $matched[] = $term;
    }
    $matched = array_values(array_unique($matched));

    // 只要上面抽到 series / keywords，也視為命中
    $hasByHeuristics = (!empty($out['series']) || !empty($out['keywords']));
    $out['has_index']           = $hasByHeuristics || (count($matched) > 0);
    $out['matched_index_terms'] = array_values(array_unique(array_merge($matched, $out['keywords'])));

    if (!$out['has_index']) {
        $out['out_of_scope'] = true;
        $out['reply'] = '不在範圍內';
    }

    echo json_encode($out, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error'=>'SERVER_ERROR','message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
