<?php
session_start();

// 檢查登入狀態（統一用 username）
$teacherUsername = $_SESSION['username'] ?? '';
if (!$teacherUsername) {
  header('Location: login.php');
  exit;
}

// DB 連線（db_connect.php 需建立 $pdo）
try {
  require_once 'db_connect.php';
} catch (Exception $e) {
  die("資料庫連線失敗: " . $e->getMessage());
}

// 取得老師資料
try {
  $stmt = $pdo->prepare('SELECT tea_id, tea_account_number, tea_name FROM teacher WHERE tea_account_number = ?');
  $stmt->execute([$teacherUsername]);
  $teacherData = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$teacherData) {
    die("找不到該老師的資料");
  }

  $teacherId   = (int)$teacherData['tea_id'];
  $teacherName = $teacherData['tea_name'];
} catch (PDOException $e) {
  die("無法獲取老師資料: " . $e->getMessage());
}

// ----------------------------
// 今日狀態（⚠️ 改用時間區間，不用 DATE()/CURDATE()）
// ----------------------------
$todayStatus      = '尚未簽到';
$todayStatusClass = 'text-danger';
$latestSignIn     = '';
$latestSignOut    = '';

$todayStart = date('Y-m-d 00:00:00');
$todayEnd   = date('Y-m-d 23:59:59');

try {
  $stmt = $pdo->prepare("
    SELECT tea_att_sign_in_time, tea_att_sign_out_time
    FROM teacher_attendance
    WHERE tea_id = ?
    ORDER BY tea_att_sign_in_time DESC
    LIMIT 1
");
$stmt->execute([$teacherId]);
$todayRecord = $stmt->fetch(PDO::FETCH_ASSOC);

$todayStatus = '尚未簽到';
$todayStatusClass = 'text-danger';
$latestSignIn = '';
$latestSignOut = '';

if ($todayRecord) {
    $latestSignIn = date('Y-m-d H:i:s', strtotime($todayRecord['tea_att_sign_in_time']));

    if ($todayRecord['tea_att_sign_out_time']) {
        $todayStatus = '已簽退';
        $todayStatusClass = 'text-success';
        $latestSignOut = date('Y-m-d H:i:s', strtotime($todayRecord['tea_att_sign_out_time']));
    } else {
        $todayStatus = '已簽到（未簽退）';
        $todayStatusClass = 'text-warning';
    }
}

} catch (PDOException $e) {
  $todayStatus      = '狀態檢查錯誤';
  $todayStatusClass = 'text-danger';
}

// ----------------------------
// 歷史紀錄
// ----------------------------
$records = [];
try {
  $stmt = $pdo->prepare('
    SELECT 
      DATE_FORMAT(tea_att_sign_in_time, "%Y-%m-%d %H:%i:%s")  AS sign_in_time,
      DATE_FORMAT(tea_att_sign_out_time, "%Y-%m-%d %H:%i:%s") AS sign_out_time
    FROM teacher_attendance
    WHERE tea_id = ?
    ORDER BY tea_att_sign_in_time DESC
  ');
  $stmt->execute([$teacherId]);
  $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $records = [];
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>教師簽到系統</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <style>
    .today-status { font-size: 1.2rem; font-weight: bold; }
    .attendance-status { font-weight: bold; }
    .status-signed-in { color: #dc3545; }
    .status-signed-out { color: #28a745; }
    .qrcode-box { display: inline-block; padding: 0; border: none; border-radius: 0; background: none; }
  </style>
</head>

<body class="bg-light">
  <?php include 'navbar.php'; ?>

  <div class="container-fluid">
    <div class="row">
      <?php include 'sidebar.php'; ?>

      <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
        <h2 class="mb-4">🧑‍🏫簽到 / 簽退</h2>

        <div class="card shadow-sm">
          <div class="card-body">

            <!-- 今日狀態 -->
            <div class="alert alert-info mb-4">
              <h5 class="today-status <?= $todayStatusClass ?>">
                <i class="fas fa-user-clock me-2"></i>今日狀態: <?= htmlspecialchars($todayStatus) ?>
              </h5>
              <?php if ($latestSignIn): ?>
                <p class="mb-1">
                  <i class="fas fa-sign-in-alt me-2"></i>簽到時間: <?= htmlspecialchars($latestSignIn) ?>
                </p>
              <?php endif; ?>
              <?php if ($latestSignOut): ?>
                <p class="mb-0">
                  <i class="fas fa-sign-out-alt me-2"></i>簽退時間: <?= htmlspecialchars($latestSignOut) ?>
                </p>
              <?php endif; ?>
            </div>

            <!-- 按鈕 -->
            <div class="d-flex justify-content-between mb-3">
              <div class="btn-group" role="group">
                <button id="manualSignBtn" class="btn btn-primary">
                  <i class="fas fa-sign-in-alt me-1"></i>手動簽到
                </button>
                <button id="manualSignOutBtn" class="btn btn-warning">
                  <i class="fas fa-sign-out-alt me-1"></i>手動簽退
                </button>
                <button id="showQrAutoBtn" class="btn btn-success">
                  <i class="fas fa-qrcode me-1"></i>我的 QRCode
                </button>
              </div>
            </div>

            <!-- ✅ 只保留「容器」，不要放固定 alert（避免兩個資訊） -->

            <!-- 手動簽到表單 -->
            <form id="manualSignInForm" style="display:none;" class="mb-3">
              <div id="signInMessage"></div>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-check-circle me-1"></i>確認簽到
              </button>
            </form>

            <!-- 手動簽退表單 -->
            <form id="manualSignOutForm" style="display:none;" class="mb-3">
              <div id="signOutMessage"></div>
              <button type="submit" class="btn btn-warning">
                <i class="fas fa-check-circle me-1"></i>確認簽退
              </button>
            </form>

            <!-- QRCode -->
            <div id="qrAutoCode" class="text-center my-3" style="display:none;">
              <div id="qrAutoOutput" class="qrcode-box"></div>
            </div>

            <!-- 歷史紀錄 -->
            <h5 class="mt-4 mb-3">
              <i class="fas fa-history me-2"></i>歷史簽到記錄
            </h5>
            <div class="table-responsive">
              <table class="table table-bordered table-hover align-middle bg-white">
                <thead class="table-success">
                  <tr>
                    <th>日期</th>
                    <th>簽到時間</th>
                    <th>簽退時間</th>
                    <th>狀態</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($records)): ?>
                    <tr>
                      <td colspan="4" class="text-center">目前無簽到紀錄</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($records as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars(explode(' ', $r['sign_in_time'])[0]) ?></td>
                        <td><?= htmlspecialchars(explode(' ', $r['sign_in_time'])[1]) ?></td>
                        <td>
                          <?= htmlspecialchars(
                            $r['sign_out_time']
                              ? explode(' ', $r['sign_out_time'])[1]
                              : '尚未簽退'
                          ) ?>
                        </td>
                        <td>
                          <span class="attendance-status <?= $r['sign_out_time'] ? 'status-signed-out' : 'status-signed-in' ?>">
                            <?= $r['sign_out_time'] ? '已簽退' : '已簽到' ?>
                          </span>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

          </div>
        </div>
      </main>
    </div>
  </div>

  <?php include 'footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/qr-code-styling@1.5.0/lib/qr-code-styling.js"></script>
  <script>
    const teacherId   = <?= json_encode($teacherId) ?>;
    const teacherName = <?= json_encode($teacherName, JSON_UNESCAPED_UNICODE) ?>;

    function utf8_to_b64(str) {
      return btoa(unescape(encodeURIComponent(str)));
    }

    document.getElementById('showQrAutoBtn')?.addEventListener('click', () => {
      const payload = { tea_id: teacherId, tea_name: teacherName };
      const encoded = utf8_to_b64(JSON.stringify(payload));

      const block = document.getElementById('qrAutoCode');
      block.style.display = 'block';

      // 隱藏手動表單
      document.getElementById('manualSignInForm').style.display = 'none';
      document.getElementById('manualSignOutForm').style.display = 'none';

      const container = document.getElementById('qrAutoOutput');
      container.innerHTML = '';

      const qrCode = new QRCodeStyling({
        width: 256,
        height: 256,
        data: encoded,
        dotsOptions: { color: "#198754", type: "square" },
        backgroundOptions: { color: "#ffffff" }
      });

      qrCode.append(container);
    });
  </script>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="teacher_attendance.js"></script>
</body>
</html>
