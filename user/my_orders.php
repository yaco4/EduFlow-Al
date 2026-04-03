<?php
session_start();
if (!isset($_SESSION["mem_id"])) {
    header("Location: after_login.php");
    exit;
}

$mem_id = $_SESSION["mem_id"];

require_once __DIR__ . '/db_connect.php';

// 抓所有（已老師審核通過的）訂單
$sql = "SELECT * FROM member_order_records 
        WHERE mem_id = ? AND mem_result = 1 
        ORDER BY mem_ord_datetime DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $mem_id);
$stmt->execute();
$result = $stmt->get_result();

$paid_orders   = [];
$unpaid_orders = [];



while ($row = $result->fetch_assoc()) {
    if ((int)$row['mem_ord_state'] === 0) {
        $paid_orders[] = $row;      // 已繳費
    } else {
        $unpaid_orders[] = $row;    // 未繳費 / 核對中
    }
}

/**
 * 移除 emoji 及不可見字元
 */
function removeEmojiAndInvisible($str) {
    // 移除 emoji 及不可見符號
    $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{2300}-\x{23FF}\x{2B50}\x{2B06}\x{2194}-\x{21AA}\x{2934}-\x{2935}\x{25A0}-\x{25FF}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{200D}\x{FE0F}\x{1F1E6}-\x{1F1FF}\x{1F191}-\x{1F251}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{3030}\x{2B05}\x{2B07}\x{2934}\x{2935}\x{2B06}\x{2194}-\x{21AA}\x{3297}\x{3299}\x{303D}\x{00A9}\x{00AE}\x{2122}\x{23F3}\x{231A}\x{231B}\x{2328}\x{23CF}\x{23ED}-\x{23EF}\x{23F1}-\x{23F2}\x{23E9}-\x{23EC}\x{23F8}-\x{23FA}\x{24C2}\x{25AA}-\x{25AB}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{2611}\x{2614}-\x{2615}\x{2648}-\x{2653}\x{267B}\x{267F}\x{2692}-\x{2697}\x{2699}\x{269B}-\x{269C}\x{26A0}-\x{26A1}\x{26AA}-\x{26AB}\x{26B0}-\x{26B1}\x{26BD}-\x{26BE}\x{26C4}-\x{26C5}\x{26C8}\x{26CE}-\x{26CF}\x{26D1}\x{26D3}-\x{26D4}\x{26E9}-\x{26EA}\x{26F0}-\x{26F5}\x{26F7}-\x{26FA}\x{26FD}\x{2702}\x{2705}\x{2708}-\x{270D}\x{270F}\x{2712}\x{2714}\x{2716}\x{271D}\x{2721}\x{2728}\x{2733}-\x{2734}\x{2744}\x{2747}\x{274C}\x{274E}\x{2753}-\x{2755}\x{2757}\x{2763}-\x{2764}\x{2795}-\x{2797}\x{27A1}\x{27B0}\x{27BF}\x{2934}-\x{2935}\x{2B05}-\x{2B07}\x{2B1B}-\x{2B1C}\x{2B50}\x{2B55}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F004}\x{1F0CF}\x{1F170}-\x{1F171}\x{1F17E}-\x{1F17F}\x{1F18E}\x{1F191}-\x{1F19A}\x{1F1E6}-\x{1F1FF}\x{1F201}-\x{1F202}\x{1F21A}\x{1F22F}\x{1F232}-\x{1F23A}\x{1F250}-\x{1F251}\x{1F300}-\x{1F321}\x{1F324}-\x{1F393}\x{1F396}-\x{1F397}\x{1F399}-\x{1F39B}\x{1F39E}-\x{1F3F0}\x{1F3F3}-\x{1F3F5}\x{1F3F7}-\x{1F4FD}\x{1F4FF}-\x{1F53D}\x{1F549}-\x{1F54E}\x{1F550}-\x{1F567}\x{1F56F}-\x{1F570}\x{1F573}-\x{1F579}\x{1F587}\x{1F58A}-\x{1F58D}\x{1F590}\x{1F595}-\x{1F596}\x{1F5A4}\x{1F5A5}\x{1F5A8}\x{1F5B1}-\x{1F5B2}\x{1F5BC}\x{1F5C2}-\x{1F5C4}\x{1F5D1}-\x{1F5D3}\x{1F5DC}-\x{1F5DE}\x{1F5E1}\x{1F5E3}\x{1F5E8}\x{1F5EF}\x{1F5F3}\x{1F5FA}-\x{1F64F}\x{1F680}-\x{1F6C5}\x{1F6CB}-\x{1F6D2}\x{1F6E0}-\x{1F6E5}\x{1F6E9}\x{1F6EB}-\x{1F6EC}\x{1F6F0}\x{1F6F3}-\x{1F6F8}\x{1F910}-\x{1F93A}\x{1F93C}-\x{1F93E}\x{1F940}-\x{1F945}\x{1F947}-\x{1F94C}\x{1F950}-\x{1F96B}\x{1F980}-\x{1F997}\x{1F9C0}\x{1F9D0}-\x{1F9E6}\x{1FA70}-\x{1FA73}\x{1FA78}-\x{1FA7A}\x{1FA80}-\x{1FA82}\x{1FA90}-\x{1FA95}\x{E0020}-\x{E007F}\x{E0100}-\x{E01EF}\x{200B}-\x{200D}\x{FE0E}-\x{FE0F}]/u';
    return preg_replace($regex, '', $str);
}


/**
 * 從解好的陣列裡，把所有「含有 name 或 time 的節點」通通撈出來
 * 以支援：舊格式（最外層就是課程陣列）、新格式（外面再包 groups / items 等）
 */
function collectCourseNodes($node, array &$nodes) {
    if (!is_array($node)) return;

    $hasNameOrTime = array_key_exists('name', $node) || array_key_exists('time', $node);
    if ($hasNameOrTime) {
        $nodes[] = $node;
    }

    foreach ($node as $v) {
        if (is_array($v)) {
            collectCourseNodes($v, $nodes);
        }
    }
}

/**
 * 與「課前評估 / 訂單審核」邏輯一致，但多了巢狀支援：
 * - 先遞迴抓出所有擁有 name / time 的節點
 * - 再用原本的呈現方式輸出
 */
function getProductNameAndTime($jsonStr) {
    $arr = json_decode($jsonStr, true);
    if (!$arr || !is_array($arr)) return '';

    // 先把所有課程節點攤平成一個陣列
    $items = [];
    collectCourseNodes($arr, $items);

    // 如果遞迴沒抓到任何東西，但最外層本身就是 list，就退而求其次用原本的 foreach 行為
    if (empty($items) && isset($arr[0]) && is_array($arr[0])) {
        $items = $arr;
    }

    if (empty($items)) return '';

    $htmlParts = [];

    foreach ($items as $item) {
        $name    = trim($item['name'] ?? '');
        $timeStr = trim($item['time'] ?? '');

        if ($name === '' && $timeStr === '') {
            continue;
        }

        $nameEsc = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        // ① time 內含 HTML 標籤 → 直接輸出，不做轉義
        if ($timeStr !== '' && preg_match('/<[^>]+>/', $timeStr)) {
            $html  = '<div class="course-info-card">';
            if ($nameEsc !== '') {
                $html .= '<div class="course-title">' . $nameEsc . '</div>';
            }
            $html .= '<div class="course-raw-html">' . $timeStr . '</div>';
            $html .= '</div>';

            $htmlParts[] = $html;
            continue;
        }

        // ② 只有純文字 → 用正則拆成多行
        $period    = '';
        $weekday   = '';
        $classtime = '';
        $place     = '';
        $teacher   = '';
        $dates     = '';

        $pattern = '/課程期間：(?P<period>.+?)\s+上課日：(?P<weekday>.+?)\s+課程時間：(?P<time>.+?)\s+地點：(?P<place>.+?)\s+老師：(?P<teacher>.+?)\s+上課日期：(?P<dates>.+)$/u';

        if ($timeStr && preg_match($pattern, $timeStr, $m)) {
            $period    = htmlspecialchars(trim($m['period']),   ENT_QUOTES, 'UTF-8');
            $weekday   = htmlspecialchars(trim($m['weekday']),  ENT_QUOTES, 'UTF-8');
            $classtime = htmlspecialchars(trim($m['time']),     ENT_QUOTES, 'UTF-8');
            $place     = htmlspecialchars(trim($m['place']),    ENT_QUOTES, 'UTF-8');
            $teacher   = htmlspecialchars(trim($m['teacher']),  ENT_QUOTES, 'UTF-8');
            // 處理上課日期字串：只在第一筆顯示年分，若跨年則在年份變換時顯示年分
            $rawDates = trim($m['dates']);

            // 拆分日期項目（以中文頓號或逗號分隔）
            $parts = preg_split('/\s*[、,，]\s*/u', $rawDates);

            // 嘗試找出預設年（如果整串中有出現四位數年份就用它）
            $defaultYear = null;
            if (preg_match('/(\d{4})[\/\-]\d{1,2}[\/\-]\d{1,2}/', $rawDates, $yM)) {
                $defaultYear = (int)$yM[1];
            }
            if ($defaultYear === null) {
                $defaultYear = (int)date('Y');
            }

            $prevYear = null;
            $outParts = [];
            foreach ($parts as $idx => $p) {
                $orig = $p;
                $p = trim($p);

                // 嘗試解析 yyyy/mm/dd 或 mm/dd
                if (preg_match('/(?:(\d{4})[\/\-])?(\d{1,2})[\/\-](\d{1,2})(.*)$/u', $p, $pm)) {
                    $year = $pm[1] !== '' ? (int)$pm[1] : null;
                    $month = (int)$pm[2];
                    $day = (int)$pm[3];
                    $suffix = isset($pm[4]) ? $pm[4] : '';

                    if ($year === null) {
                        $year = $prevYear !== null ? $prevYear : $defaultYear;
                    }

                    // 決定是否顯示年份：第一筆一定顯示；若年份變動也顯示
                    $showYear = false;
                    if ($idx === 0) {
                        $showYear = true;
                    } elseif ($year !== $prevYear) {
                        $showYear = true;
                    }

                    $prevYear = $year;

                    if ($showYear) {
                        $display = sprintf('%04d/%02d/%02d%s', $year, $month, $day, $suffix);
                    } else {
                        $display = sprintf('%02d/%02d%s', $month, $day, $suffix);
                    }
                } else {
                    // 無法解析的項目就原樣保留（但仍會根據年份變動邏輯來決定是否要前置預設年）
                    if ($idx === 0) {
                        // 在第一筆嘗試加上預設年（若該項目中沒有年）
                        $display = $defaultYear . '/' . $orig;
                        // 更新 prevYear
                        $prevYear = $defaultYear;
                    } else {
                        // 若項目中包含四位數年份且不同，則顯示該年
                        if (preg_match('/(\d{4})/', $orig, $ym2)) {
                            $y2 = (int)$ym2[1];
                            if ($y2 !== $prevYear) {
                                $display = $orig; // 保留原樣（原本就有年）
                                $prevYear = $y2;
                            } else {
                                $display = $orig;
                            }
                        } else {
                            $display = $orig;
                        }
                    }
                }

                // 移除中文星期的括號標記，例如 (三) 或 （三）
                $display = preg_replace('/[\(（]\s*[一二三四五六日]\s*[\)）]/u', '', $display);
                $display = trim($display);
                $outParts[] = $display;
            }

            $dates = htmlspecialchars(implode('、', $outParts), ENT_QUOTES, 'UTF-8');

            $html  = '<div class="course-info-card">';
            if ($nameEsc !== '') {
                $html .= '<div class="course-title">' . $nameEsc . '</div>';
            }
            $html .= '<ul class="course-meta-list">';

            if ($period !== '') {
                $html .= '<li><i class="fa-regular fa-calendar-days"></i><span>課程期間：' . $period . '</span></li>';
            }
            if ($weekday !== '') {
                $html .= '<li><i class="fa-regular fa-calendar-check"></i><span>上課日：' . $weekday . '</span></li>';
            }
            if ($classtime !== '') {
                $html .= '<li><i class="fa-regular fa-clock"></i><span>課程時間：' . $classtime . '</span></li>';
            }
            if ($place !== '') {
                $html .= '<li><i class="fa-solid fa-location-dot"></i><span>地點：' . $place . '</span></li>';
            }
            if ($teacher !== '') {
                $html .= '<li><i class="fa-solid fa-chalkboard-user"></i><span>老師：' . $teacher . '</span></li>';
            }
            if ($dates !== '') {
                $html .= '<li><i class="fa-regular fa-calendar"></i><span>上課日期：' . $dates . '</span></li>';
            }

            $html .= '</ul>';
            $html .= '</div>';
        } else {
            // ③ 其他純文字，保留原內容
            $html  = '<div class="course-info-card">';
            if ($nameEsc !== '') {
                $html .= '<div class="course-title">' . $nameEsc . '</div>';
            }
            if ($timeStr !== '') {
                $html .= '<div class="course-raw">' . nl2br(htmlspecialchars($timeStr, ENT_QUOTES, 'UTF-8')) . '</div>';
            }
            $html .= '</div>';
        }

        $htmlParts[] = $html;
    }

    return implode('', $htmlParts);
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <title>我的訂單</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <!-- 與審核頁一樣使用 Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <style>
    body {
        font-family: "Noto Sans TC", sans-serif;
        background-color: #f8f4ef;
        margin: 0;
        padding: 20px;
        color: #3e3e3e;
    }

    h2 {
        text-align: center;
        margin-bottom: 30px;
        color: #5c4033;
    }

    .tab-buttons {
        text-align: center;
        margin-bottom: 30px;
    }

    .tab-buttons button {
        padding: 10px 25px;
        margin: 0 8px;
        font-size: 16px;
        border: none;
        border-radius: 20px;
        background-color: #d9c2a3;
        color: #fff;
        cursor: pointer;
        transition: background-color 0.3s ease;
    }

    .tab-buttons button:hover {
        background-color: #bfa07a;
    }

    .tab-buttons button.active {
        background-color: #8c5e3c;
    }

    .orders-container {
        display: none;
        flex-wrap: wrap;
        gap: 25px;
        justify-content: center;
    }

    .orders-container.active {
        display: flex;
    }

    .order-card {
        /* 方案 B：使用 flex-basis，桌面基底寬度 300px，並限制最小/最大寬度 */
        flex: 0 0 300px;
        min-width: 240px;
        max-width: 340px;
        width: 300px;
        background-color: #fffefc;
        border-radius: 15px;
        box-shadow: 2px 4px 10px rgba(0, 0, 0, 0.1);
        padding: 20px;
        box-sizing: border-box;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        cursor: pointer;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .order-card:hover {
        transform: scale(1.03);
        box-shadow: 4px 8px 20px rgba(0, 0, 0, 0.2);
    }

    .order-card p {
        margin: 5px 0;
        font-size: 14px;
    }

    .order-card p strong {
        color: #5a4636;
    }

    .due-date {
        color: #c0392b;
        font-weight: bold;
    }

    /* 商品資訊卡片樣式（與課前評估頁一致） */
    .course-info-card {
        background: #ffffff;
        border-radius: 8px;
        border: 1px solid #e3d5c6;
        padding: 10px 12px;
        margin-top: 6px;
        margin-bottom: 6px;
        font-size: 13px;
        line-height: 1.5;
    }

    .course-title {
        font-weight: 600;
        margin-bottom: 6px;
        color: #3b2b23;
    }

    .course-raw-html {
        font-size: 13px;
        line-height: 1.4;
    }

    .course-raw {
        font-size: 13px;
        line-height: 1.4;
        white-space: normal;
    }

    .course-meta-list {
        list-style: none;
        padding-left: 0;
        margin: 0;
        font-size: 13px;
        line-height: 1.4;
    }

    .course-meta-list li {
        display: flex;
        align-items: center;
        margin-bottom: 2px;
    }

    .course-meta-list i {
        margin-right: 6px;
        width: 18px;
        text-align: center;
    }

    .course-meta-list span {
        flex: 1;
    }

    @media (max-width: 768px) {
        .order-card {
            /* 行動裝置改為占寬 90% */
            flex: 0 0 90%;
            width: 90%;
            min-width: auto;
            max-width: none;
        }
    }
  </style>

  <script>
    function switchTab(tab) {
        document.getElementById('paid').classList.remove('active');
        document.getElementById('unpaid').classList.remove('active');
        document.getElementById(tab).classList.add('active');

        document.getElementById('btn-paid').classList.remove('active');
        document.getElementById('btn-unpaid').classList.remove('active');
        document.getElementById('btn-' + tab).classList.add('active');
    }

    function filterOrders() {
        const query = document.getElementById('searchInput').value.trim().toLowerCase();
        const containers = ['paid', 'unpaid'];

        containers.forEach(containerId => {
            const cards = document.querySelectorAll('#' + containerId + ' .order-card');
            cards.forEach(card => {
                const text = card.innerText.toLowerCase();
                card.style.display = text.includes(query) ? 'flex' : 'none';
            });
        });
    }
  </script>
</head>
<body>
  <?php include 'navbar.php'; ?>

  <div class="container mt-5 pt-4">
    <h2>我的訂單</h2>

    <div style="text-align: center; margin-bottom: 30px;">
        <input type="text" id="searchInput" placeholder="輸入關鍵字、日期或繳費期限"
               style="padding: 8px 12px; width: 300px; font-size: 14px; border-radius: 6px; border: 1px solid #ccc;">
        <button onclick="filterOrders()"
                style="padding: 8px 20px; margin-left: 10px; background-color: #8c5e3c; color: #fff; border: none; border-radius: 6px; cursor: pointer;">
            搜尋
        </button>
    </div>

    <div class="tab-buttons">
        <button id="btn-paid" class="active" onclick="switchTab('paid')">已繳費</button>
        <button id="btn-unpaid" onclick="switchTab('unpaid')">未繳費</button>
    </div>

    <!-- 已繳費訂單 -->
    <div id="paid" class="orders-container active">
    <?php foreach ($paid_orders as $row): ?>
        <?php
            $approved_date = $row['mem_ord_approved_at'] ?: $row['mem_ord_datetime'];
            $due_date      = date('Y-m-d', strtotime($approved_date . ' +7 days'));
        ?>
        <div class="order-card" onclick="location.href='order_detail.php?ord_id=<?= htmlspecialchars($row['mem_ord_id']) ?>'">
            <p><strong>訂單編號：</strong><?= htmlspecialchars($row['mem_ord_id']) ?></p>
            <p><strong>訂購日期：</strong><?= htmlspecialchars($row['mem_ord_datetime']) ?></p>

            <p><strong>商品資訊：</strong></p>
            <?= getProductNameAndTime(removeEmojiAndInvisible($row['mem_ord_item'])); ?>

            <p class="due-date">繳費期限：<?= htmlspecialchars($due_date) ?></p>
            <p><strong>付款方式：</strong><?= $row['mem_ord_pay'] == 0 ? '轉帳' : 'LINE Pay' ?></p>
            <p><strong>金額：</strong>NT$<?= htmlspecialchars($row['mem_ord_finalamount']) ?></p>
            <p><strong>狀態：</strong>已繳費</p>
        </div>
    <?php endforeach; ?>
    </div>

    <!-- 未繳費訂單 -->
    <div id="unpaid" class="orders-container">
    <?php foreach ($unpaid_orders as $row): ?>
        <?php
            $approved_date = $row['mem_ord_approved_at'] ?: $row['mem_ord_datetime'];
            $due_date      = date('Y-m-d', strtotime($approved_date . ' +7 days'));
        ?>
        <div class="order-card" onclick="location.href='order_detail.php?ord_id=<?= htmlspecialchars($row['mem_ord_id']) ?>'">
            <p><strong>訂單編號：</strong><?= htmlspecialchars($row['mem_ord_id']) ?></p>
            <p><strong>訂購日期：</strong><?= htmlspecialchars($row['mem_ord_datetime']) ?></p>

            <p><strong>商品資訊：</strong></p>
            <?= getProductNameAndTime(removeEmojiAndInvisible($row['mem_ord_item'])); ?>

            <p class="due-date">繳費期限：<?= htmlspecialchars($due_date) ?></p>
            <p><strong>付款方式：</strong><?= $row['mem_ord_pay'] == 0 ? '轉帳' : 'LINE Pay' ?></p>
            <p><strong>金額：</strong>NT$<?= htmlspecialchars($row['mem_ord_finalamount']) ?></p>
            <p><strong>狀態：</strong><?= $row['mem_ord_state'] == 2 ? '核對中' : '未繳費' ?></p>
        </div>
    <?php endforeach; ?>
    </div>
  </div>

  <?php include 'footer.php'; ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
