<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION["mem_id"])) {
    header("Location: after_login.php");
    exit;
}

$mem_id = (int)$_SESSION["mem_id"];
$ord_id = $_GET['ord_id'] ?? $_GET['order_id'] ?? '';

require_once __DIR__ . '/db_connect.php';

$sql = "SELECT * FROM member_order_records WHERE mem_ord_id = ? AND mem_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $ord_id, $mem_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $status      = (int)$row['mem_ord_state']; // 0已繳費、1未繳費、2核對中
    $payType     = (int)$row['mem_ord_pay'];   // 0轉帳、1LINE Pay
    $order_items = json_decode($row['mem_ord_item'], true) ?: [];
} else {
    $status      = null;
    $payType     = null;
    $order_items = [];
}

/**
 * 課程資訊卡片
 */
function renderCourseCards(array $items): string
{
    if (empty($items)) {
        return '<p class="text-muted mb-0">無課程資料</p>';
    }

    $htmlParts = [];

    foreach ($items as $item) {
        $name    = trim($item['name'] ?? '');
        $timeStr = trim($item['time'] ?? '');

        if ($name === '' && $timeStr === '') continue;

        $nameEsc = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        // 先把 HTML tags 去掉
        $cleanTimeStr = strip_tags($timeStr);
        // 在每個欄位前面補換行，便於 regex 拆解
        $cleanTimeStr = preg_replace('/(🕓|📅|⏰|🏫|👩‍🏫|上課日期：)/u', "\n$1", $cleanTimeStr);

        // 正規化換行
        $cleanTimeStr = preg_replace('/\r\n|\r|\n/', "\n", $cleanTimeStr);
        $cleanTimeStr = trim($cleanTimeStr);

        // 支援 emoji + 多行
        $pattern = '/課程期間：(?P<period>.+?)\n'
                 . '📅 上課日：(?P<weekday>.+?)\n'
                 . '⏰ 課程時間：(?P<time>.+?)\n'
                 . '🏫 地點：(?P<place>.+?)\n'
                 . '👩‍🏫 老師：(?P<teacher>.+?)\n'
                 . '上課日期：(?P<dates>.+)$/u';

        // 以「🕓 課程期間」切成多個時段
        $blocks = preg_split('/(?=🕓 )/u', $cleanTimeStr, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($blocks as $bidx => $block) {
            $block = trim($block);
            if ($block === '') continue;

            $period = $weekday = $classtime = $place = $teacher = $dates = '';

            if (preg_match($pattern, $block, $m)) {
                // ========= 有成功解析：走「標準列表版」 =========
                $period    = htmlspecialchars(trim($m['period']),   ENT_QUOTES, 'UTF-8');
                $weekday   = htmlspecialchars(trim($m['weekday']),  ENT_QUOTES, 'UTF-8');
                $classtime = htmlspecialchars(trim($m['time']),     ENT_QUOTES, 'UTF-8');
                $place     = htmlspecialchars(trim($m['place']),    ENT_QUOTES, 'UTF-8');
                $teacher   = htmlspecialchars(trim($m['teacher']),  ENT_QUOTES, 'UTF-8');

                // ---- 上課日期處理：跨年時只在變年時顯示年份 ----
                $rawDates = trim($m['dates']);

                // 拆分：中文頓號或逗號
                $parts = preg_split('/\s*[、,，]\s*/u', $rawDates);

                // 找出預設年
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

                    if (preg_match('/(?:(\d{4})[\/\-])?(\d{1,2})[\/\-](\d{1,2})(.*)$/u', $p, $pm)) {
                        $year   = ($pm[1] !== '') ? (int)$pm[1] : null;
                        $month  = (int)$pm[2];
                        $day    = (int)$pm[3];
                        $suffix = isset($pm[4]) ? $pm[4] : '';

                        if ($year === null) {
                            $year = $prevYear !== null ? $prevYear : $defaultYear;
                        }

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
                        // 解析失敗就原樣輸出
                        $display = $orig;
                        if ($idx === 0 && !preg_match('/\d{4}/', $orig)) {
                            $display = $defaultYear . '/' . $orig;
                            $prevYear = $defaultYear;
                        } elseif (preg_match('/(\d{4})/', $orig, $ym2)) {
                            $prevYear = (int)$ym2[1];
                        }
                        $outParts[] = htmlspecialchars(trim($display), ENT_QUOTES, 'UTF-8');
                        continue;
                    }

                    // 移除原本的括號內容，避免重複
                    $display = preg_replace('/\([^)]*\)/u', '', $display);
                    $display = rtrim($display, ')');

                    // 依日期重新計算星期
                    $weekdayMap = [
                        '0' => '日', '1' => '一', '2' => '二',
                        '3' => '三', '4' => '四', '5' => '五', '6' => '六'
                    ];
                    $timestamp   = strtotime(sprintf('%04d-%02d-%02d', $year, $month, $day));
                    $weekdayChar = $weekdayMap[date('w', $timestamp)];
                    $display    .= sprintf('(%s)', $weekdayChar);

                    $display = trim($display);
                    $outParts[] = htmlspecialchars($display, ENT_QUOTES, 'UTF-8');
                }

                $dates = implode('、', $outParts);
            }

            // === 建立卡片 ===
            $html  = '<div class="course-info-card">';

            if ($nameEsc !== '') {
                $html .= '<div class="course-title">' . $nameEsc . '</div>';
            }

            if ($period || $weekday || $classtime || $place || $teacher || $dates) {
                // ========= 正常解析成功：用列表顯示 =========
                $html .= '<ul class="course-meta-list">';

                if ($period) {
                    $html .= '<li><span>🕓 課程期間：' . $period . '</span></li>';
                }
                if ($weekday) {
                    $html .= '<li><span>📅 上課日：' . $weekday . '</span></li>';
                }
                if ($classtime) {
                    $html .= '<li><span>⏰ 課程時間：' . $classtime . '</span></li>';
                }
                if ($place) {
                    $html .= '<li><span>🏫 地點：' . $place . '</span></li>';
                }
                if ($teacher) {
                    $html .= '<li><span>👩‍🏫 老師：' . $teacher . '</span></li>';
                }
                if ($dates) {
                    $html .= '<li><span>📆 上課日期：' . $dates . '</span></li>';
                }

                $html .= '</ul>';
            } else {
                // ========= 解析失敗：fallback 也用列表結構，確保行距一致 =========
                $html .= '<ul class="course-meta-list">';

                // 依換行拆分每一行
                $lines = preg_split('/\r\n|\r|\n/', $block);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '') continue;

                    // 「上課日期：」自動補上 📆
                    if (mb_strpos($line, '上課日期：') !== false && mb_strpos($line, '📆') === false) {
                        $line = '📆 ' . $line;
                    }

                    $html .= '<li><span>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</span></li>';
                }

                $html .= '</ul>';
            }

            $html .= '</div>';
            $htmlParts[] = $html;
        }
    }

    return implode('', $htmlParts);
}

?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>訂單詳細</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

  <link rel="stylesheet" href="order_detail.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="order-page">
  <div class="order-container">

    <?php if ($status === null): ?>
      <div class="info-box text-center">
        <h3 class="mb-3">訂單資訊</h3>
        <p class="text-danger fw-bold mb-4">找不到此訂單或無權查看。</p>
        <a href="my_orders.php" class="btn btn-dark rounded-pill px-4">返回我的訂單</a>
      </div>

    <?php else: ?>

      <h2 class="page-title text-center mb-4">訂單進度</h2>

      <!-- 進度條 -->
      <div class="progress-container">
        <div class="step-wrap">

          <div class="step">
            <div class="circle done">✓</div>
            <div class="label">訂單成立</div>
          </div>

          <div class="line <?= ($status != 1) ? 'done' : '' ?>"></div>

          <div class="step">
            <div class="circle <?= ($status == 0 || $status == 2) ? 'done' : '' ?>">✓</div>
            <div class="label">核對中</div>
          </div>

          <div class="line <?= ($status == 0) ? 'done' : '' ?>"></div>

          <div class="step">
            <div class="circle <?= ($status == 0) ? 'done' : '' ?>">✓</div>
            <div class="label">繳費成功</div>
          </div>

        </div>
      </div>

      <!-- 訂單資訊 -->
      <div class="info-box text-center">
        <h3>訂單資訊</h3>
        <p><strong>訂單編號：</strong><?= htmlspecialchars($ord_id) ?></p>
        <p><strong>訂購日期：</strong><?= htmlspecialchars($row['mem_ord_datetime']) ?></p>
        <p><strong>金額：</strong>NT$<?= number_format((float)$row['mem_ord_finalamount']) ?></p>
        <p><strong>付款方式：</strong><?= $payType === 0 ? '轉帳' : 'LINE Pay' ?></p>

        <p class="mb-1"><strong>訂購課程：</strong></p>
        <?= renderCourseCards($order_items); ?>

        <?php if ($status != 0): ?>
          <form method="post"
                action="<?= $payType === 0 ? 'pay.php' : 'linepay_request.php' ?>"
                class="action-row text-center">
            <input type="hidden" name="order_id" value="<?= htmlspecialchars($ord_id) ?>">
            <button type="submit" class="btn btn-primary rounded-pill px-4">前往繳費</button>
            <a href="my_orders.php" class="btn btn-dark rounded-pill px-4 ms-2">返回我的訂單</a>
          </form>
        <?php else: ?>
          <div class="paid-message text-center">已完成付款，感謝您！</div>
          <div class="text-center mt-3">
            <a href="my_orders.php" class="btn btn-dark rounded-pill px-4">返回我的訂單</a>
          </div>
        <?php endif; ?>
      </div>

    <?php endif; ?>

  </div>
</main>

<?php include __DIR__ . '/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
