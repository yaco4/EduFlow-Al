<?php
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
require_once("check_permission.php");
check_permission('approve_resources');

// 使用統一的資料庫連線
require_once("db_connect.php");

if ($conn->connect_error) {
    die("資料庫連線失敗：" . $conn->connect_error);
}

// 處理審核操作 (approve / reject)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    $id = $_POST['id'] ?? '';
    $type = $_POST['type'] ?? '';
    $action = $_POST['action']; // approve or reject

    // 安全白名單：只允許預期的類型與對應欄位
    $mapping = [
        'location' => [
            'table' => 'location_applications',
            'id_field' => 'loc_app_id',
            'status_field' => 'loc_app_status'
        ],
        'equipment' => [
            'table' => 'equipment_applications',
            'id_field' => 'equ_app_id',
            'status_field' => 'equ_app_status'
        ]
    ];

    if (!isset($mapping[$type])) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '不支援的審核類型';
        header("Location: resource_approval.php");
        exit();
    }

    $newStatus = ($action === 'approve') ? '1' : '2'; // 1=已核准, 2=已拒絕
    $table = $mapping[$type]['table'];
    $id_field = $mapping[$type]['id_field'];
    $status_field = $mapping[$type]['status_field'];

    // 使用準備語句更新狀態
    $sql = "UPDATE `$table` SET `$status_field` = ? WHERE `$id_field` = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '準備語句失敗: ' . $conn->error;
        header("Location: resource_approval.php");
        exit();
    }

    $stmt->bind_param('si', $newStatus, $id);
    if ($stmt->execute()) {
        $_SESSION['toastType'] = 'success';
        $_SESSION['toastMessage'] = '審核操作已成功執行';
    } else {
        $_SESSION['toastType'] = 'error';
        $_SESSION['toastMessage'] = '審核操作失敗: ' . $stmt->error;
    }

    $stmt->close();
    header("Location: resource_approval.php");
    exit();
}

// 獲取待審核的申請
$pending_locations = [];
$pending_equipment = [];

$sql = "SELECT * FROM location_applications WHERE loc_app_status = '0' ORDER BY created_at ASC";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $pending_locations = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
}

$sql = "SELECT * FROM equipment_applications WHERE equ_app_status = '0' ORDER BY created_at ASC";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $pending_equipment = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
}

// 獲取所有地點狀態
$locations = [];
$sql = "SELECT pla_pace_name, pla_state, pla_capacity FROM place";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $locations[$row['pla_pace_name']] = [
            'state' => $row['pla_state'],
            'capacity' => $row['pla_capacity']
        ];
    }
    $result->free();
}

// 獲取所有設備資訊
$equipmentList = [];
$sql = "SELECT equ_name, equ_available_quantity FROM equipment";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $equipmentList[$row['equ_name']] = $row['equ_available_quantity'];
    }
    $result->free();
}

// Toast 訊息
$toastType = $_SESSION['toastType'] ?? '';
$toastMessage = $_SESSION['toastMessage'] ?? '';
unset($_SESSION['toastType'], $_SESSION['toastMessage']);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>地點及設備審核</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <style>
    .card-header-transparent {
      background-color: transparent;
      border-bottom: 1px solid #dee2e6;
      color: #212529;
    }
    .card-header-transparent:hover {
      background-color: rgba(0, 0, 0, 0.03);
    }
    .status-badge {
      font-size: 0.8rem;
      padding: 0.25rem 0.5rem;
    }
    .location-info, .equipment-info {
      font-size: 0.8rem;
      color: #6c757d;
    }
    .table-responsive {
      overflow-x: auto;
    }
    .badge-available { background-color: #28a745; }
    .badge-maintenance { background-color: #ffc107; color: #212529; }
    .badge-inuse { background-color: #dc3545; }

    .approval-list {
      max-height: calc(100vh - 420px);
      overflow: auto;
      padding: 12px;
      padding-right: 8px;
      background: #fbfcfe;
      border: 1px solid #e9eef6;
      border-radius: 8px;
      box-shadow: 0 6px 18px rgba(15,23,42,0.06);
      margin-bottom: 8px;
    }
    .approval-list table thead th {
      position: sticky;
      top: 0;
      background: linear-gradient(180deg,#fff,#fbfcfe);
      z-index: 3;
      border-bottom: 1px solid #e9eef6;
    }
    .approval-hint {
      margin-top: 8px;
      margin-bottom: 8px;
      padding: 10px 14px;
      background: #eef6ff;
      border: 1px solid #d7eafd;
      color: #0f5fbf;
      border-radius: 6px;
      font-size: 0.95rem;
    }
    .approval-list table th,
    .approval-list table td {
      text-align: center;
      vertical-align: middle;
    }
  </style>
</head>
<body>

<?php include 'sidebar.php'; ?>
<?php include 'navbar.php'; ?>

<div id="content">
  <h2 class="mt-3"><i class="fas fa-tools"></i>地點及設備審核</h2>
  <div class="approval-hint">表格若列數過多，請於該區塊內捲動審核；你也可收合卡片以檢視頁面下方內容。</div>

  <!-- 地點申請審核 -->
  <div class="card mt-4">
    <div class="card-header card-header-transparent" data-bs-toggle="collapse" href="#locationCollapse" role="button" aria-expanded="false" aria-controls="locationCollapse" style="cursor: pointer;">
      <h4><i class="fas fa-map-marker-alt me-2"></i>地點申請審核</h4>
    </div>
    <div class="collapse show" id="locationCollapse">
      <div class="card-body">
        <?php if (empty($pending_locations)): ?>
          <div class="alert alert-info">目前沒有待審核的地點申請</div>
        <?php else: ?>
          <div class="approval-list">
            <div class="table-responsive">
              <table class="table table-striped table-hover">
                <thead>
                  <tr>
                    <th>申請人</th>
                    <th>地點名稱</th>
                    <th>使用日期</th>
                    <th>使用時間</th>
                    <th>聯絡人</th>
                    <th>電話</th>
                    <th>用途說明</th>
                    <th>申請時間</th>
                    <th>地點狀態</th>
                    <th>操作</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($pending_locations as $location): ?>
                  <?php
                    $locationName = $location['loc_app_location_name'] ?? '';
                    $locationInfo = $locations[$locationName] ?? null;
                    $state = $locationInfo['state'] ?? 0;
                    $start_time = isset($location['loc_app_start_time']) ? date('H:i', strtotime($location['loc_app_start_time'])) : '';
                    $end_time = isset($location['loc_app_end_time']) ? date('H:i', strtotime($location['loc_app_end_time'])) : '';
                    $time_display = ($start_time && $end_time) ? $start_time . ' - ' . $end_time : '';
                    switch ($state) {
                      case 0: $badgeClass = 'badge-available';   $statusText = '可借用'; break;
                      case 1: $badgeClass = 'badge-maintenance'; $statusText = '維修中'; break;
                      case 2: $badgeClass = 'badge-inuse';       $statusText = '使用中'; break;
                      default: $badgeClass = 'bg-secondary';      $statusText = '新地點';
                    }
                  ?>
                  <tr>
                    <td><?= htmlspecialchars($location['loc_app_name'] ?? '') ?></td>
                    <td>
                      <?= htmlspecialchars($locationName) ?>
                      <div class="location-info">容納人數: <?= htmlspecialchars($location['loc_app_capacity'] ?? 'N/A') ?></div>
                    </td>
                    <td><?= htmlspecialchars($location['loc_app_date'] ?? '') ?></td>
                    <td><?= htmlspecialchars($time_display) ?></td>
                    <td><?= htmlspecialchars($location['loc_app_contact_person'] ?? '') ?></td>
                    <td><?= htmlspecialchars($location['loc_app_phone'] ?? '') ?></td>
                    <td><?= nl2br(htmlspecialchars($location['loc_app_reason'] ?? '')) ?></td>
                    <td><?= htmlspecialchars($location['created_at'] ?? '') ?></td>
                    <td>
                      <span class="badge <?= $badgeClass ?> status-badge"><?= $statusText ?></span>
                    </td>
                    <td>
                      <form method="POST" class="d-inline">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($location['loc_app_id']) ?>">
                        <input type="hidden" name="type" value="location">
                        <button type="submit" name="action" value="approve" class="btn btn-success btn-sm me-1">
                          <i class="fas fa-check"></i> 核准
                        </button>
                        <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">
                          <i class="fas fa-times"></i> 拒絕
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- 設備申請審核 -->
  <div class="card mt-4">
    <div class="card-header card-header-transparent" data-bs-toggle="collapse" href="#equipmentCollapse" role="button" aria-expanded="false" aria-controls="equipmentCollapse" style="cursor: pointer;">
      <h4><i class="fas fa-laptop me-2"></i>設備申請審核</h4>
    </div>
    <div class="collapse" id="equipmentCollapse">
      <div class="card-body">
        <?php if (empty($pending_equipment)): ?>
          <div class="alert alert-info">目前沒有待審核的設備申請</div>
        <?php else: ?>
          <div class="approval-list">
            <div class="table-responsive">
              <table class="table table-striped table-hover">
                <thead>
                  <tr>
                    <th>申請人</th>
                    <th>設備名稱</th>
                    <th>使用日期</th>
                    <th>使用時間</th>
                    <th>聯絡人</th>
                    <th>電話</th>
                    <th>用途說明</th>
                    <th>申請時間</th>
                    <th>操作</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($pending_equipment as $equipment): ?>
                  <?php
                    $start_time = isset($equipment['equ_app_start_time']) ? date('H:i', strtotime($equipment['equ_app_start_time'])) : '';
                    $end_time = isset($equipment['equ_app_end_time']) ? date('H:i', strtotime($equipment['equ_app_end_time'])) : '';
                    $time_display = ($start_time && $end_time) ? $start_time . ' - ' . $end_time : '';
                  ?>
                  <tr>
                    <td><?= htmlspecialchars($equipment['equ_app_name'] ?? '') ?></td>
                    <td>
                      <?= htmlspecialchars($equipment['equ_app_equipment_name'] ?? '') ?>
                      <div class="equipment-info">
                        申請數量: <?= $equipment['equ_app_quantity'] ?? '1' ?><br>
                        剩餘數量: <?= $equipmentList[$equipment['equ_app_equipment_name']] ?? 'N/A' ?>
                      </div>
                    </td>
                    <td><?= htmlspecialchars($equipment['equ_app_date'] ?? '') ?></td>
                    <td><?= htmlspecialchars($time_display) ?></td>
                    <td><?= htmlspecialchars($equipment['equ_app_contact_person'] ?? '') ?></td>
                    <td><?= htmlspecialchars($equipment['equ_app_phone'] ?? '') ?></td>
                    <td><?= nl2br(htmlspecialchars($equipment['equ_app_reason'] ?? '')) ?></td>
                    <td><?= htmlspecialchars($equipment['created_at'] ?? '') ?></td>
                    <td>
                      <form method="POST" class="d-inline">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($equipment['equ_app_id']) ?>">
                        <input type="hidden" name="type" value="equipment">
                        <button type="submit" name="action" value="approve" class="btn btn-success btn-sm me-1">
                          <i class="fas fa-check"></i> 核准
                        </button>
                        <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">
                          <i class="fas fa-times"></i> 拒絕
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Toast 提示 -->
  <div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="formToast" class="toast align-items-center text-white <?= ($toastType === 'success') ? 'bg-success' : (($toastType === 'error') ? 'bg-danger' : ''); ?> border-0" role="alert" aria-live="assertive" aria-atomic="true" style="<?= (!$toastType) ? 'display:none;' : ''; ?>">
      <div class="d-flex">
        <div class="toast-body">
          <?= htmlspecialchars($toastMessage) ?>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Floating approval quick panel -->
<div id="approvalFloating" class="approval-floating collapsed" aria-expanded="false">
  <button id="approvalToggle" class="btn btn-sm btn-outline-secondary" aria-label="切換快速面板" style="position:absolute; right:8px; top:8px; z-index:2;">▶</button>
  <div style="padding:10px; border-left:4px solid #ffb100; padding-right:40px;">
    <div style="font-weight:800; margin-bottom:6px; color:#a64d00;">快速審核面板</div>
    <div style="font-size:0.95rem; margin-bottom:8px; color:#333;">
      地點待審: <span class="badge bg-primary" id="count-loc"><?= count($pending_locations) ?></span>
      &nbsp;&nbsp;
      設備待審: <span class="badge bg-secondary" id="count-equ"><?= count($pending_equipment) ?></span>
    </div>
    <div class="d-grid gap-2" id="approvalPanelBody">
      <button id="btn-collapse-all" class="btn btn-outline-secondary btn-sm">收合全部</button>
      <button id="btn-expand-all" class="btn btn-outline-primary btn-sm">展開全部</button>
      <button id="btn-scroll-loc" class="btn btn-success btn-sm">跳到地點審核</button>
      <button id="btn-scroll-equ" class="btn btn-warning btn-sm">跳到設備審核</button>
    </div>
  </div>
</div>

<script>
// Floating panel behaviors
document.addEventListener('DOMContentLoaded', function () {
  const style = document.createElement('style');
  style.textContent = `
    .approval-floating { position: fixed; right: 18px; top: 110px; width: 220px; z-index: 1050; background: #fff; border: 1px solid #e9eef6; border-radius: 10px; box-shadow: 0 10px 30px rgba(15,23,42,0.08); }
    .approval-floating.collapsed { width: 46px; padding: 6px; overflow: visible; }
    .approval-floating.collapsed .d-grid { display: none !important; }
    .approval-floating .badge { font-size: 0.9rem; }
    .approval-floating button#approvalToggle { display:block; }
    @media (max-width: 900px) { .approval-floating { display:none; } }
  `;
  document.head.appendChild(style);

  const collapseLoc = document.getElementById('locationCollapse');
  const collapseEqu = document.getElementById('equipmentCollapse');
  const btnCollapseAll = document.getElementById('btn-collapse-all');
  const btnExpandAll = document.getElementById('btn-expand-all');
  const btnScrollLoc = document.getElementById('btn-scroll-loc');
  const btnScrollEqu = document.getElementById('btn-scroll-equ');

  const panel = document.getElementById('approvalFloating');
  if (panel) {
    panel.style.zIndex = '2050';
    panel.style.transition = 'transform 220ms ease, box-shadow 220ms ease, width 180ms ease';
    panel.animate(
      [
        { transform: 'translateY(6px)', boxShadow: '0 6px 18px rgba(15,23,42,0.06)' },
        { transform: 'translateY(0)', boxShadow: '0 12px 30px rgba(15,23,42,0.10)' }
      ],
      { duration: 420, easing: 'ease-out' }
    );
  }

  function collapse(el) { if (!el) return; const c = bootstrap.Collapse.getOrCreateInstance(el); c.hide(); }
  function expand(el) { if (!el) return; const c = bootstrap.Collapse.getOrCreateInstance(el); c.show(); }

  btnCollapseAll?.addEventListener('click', () => { collapse(collapseLoc); collapse(collapseEqu); });
  btnExpandAll?.addEventListener('click', () => { expand(collapseLoc); expand(collapseEqu); });
  btnScrollLoc?.addEventListener('click', () => { scrollToSection('locationCollapse'); });
  btnScrollEqu?.addEventListener('click', () => { scrollToSection('equipmentCollapse'); });

  const toggle = document.getElementById('approvalToggle');
  const panelBody = document.getElementById('approvalPanelBody');
  function setCollapsed(state) {
    if (!panel) return;
    if (state) {
      panel.classList.add('collapsed');
      panel.setAttribute('aria-expanded', 'false');
      if (toggle) toggle.textContent = '▶';
      if (panelBody) panelBody.style.display = 'none';
    } else {
      panel.classList.remove('collapsed');
      panel.setAttribute('aria-expanded', 'true');
      if (toggle) toggle.textContent = '◀';
      if (panelBody) panelBody.style.display = '';
    }
  }

  setCollapsed(true);
  toggle?.addEventListener('click', function () {
    setCollapsed(panel.classList.contains('collapsed') ? false : true);
  });

  window.collapseAll = () => { collapse(collapseLoc); collapse(collapseEqu); };
  window.expandAll = () => { expand(collapseLoc); expand(collapseEqu); };
  window.scrollToSection = (id) => {
    const target = document.getElementById(id);
    if (!target) return;
    const header = target.previousElementSibling || target;
    header.scrollIntoView({behavior:'smooth', block:'center'});
    expand(target);
  };
});
</script>

<?php if ($toastType): ?>
<script>
window.addEventListener('DOMContentLoaded', function() {
  const toastEl = document.getElementById('formToast');
  if (toastEl) {
    let toast = new bootstrap.Toast(toastEl);
    toast.show();
  }
});
</script>
<?php endif; ?>

<?php include 'footer.php'; ?>
</body>
</html>
