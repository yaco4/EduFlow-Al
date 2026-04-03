<?php
session_start();

// 確認是否為管理員，這裡你可以加權限判斷
require_once("db_connect.php");
$mysqli = $conn;
$mysqli->set_charset("utf8");

// 新增項目
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $name   = $_POST['item_name'];
    $points = intval($_POST['item_points_required']);
    $value  = floatval($_POST['item_value']);
    $imagePath = null;

    if (!empty($_FILES['item_image']['name'])) {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/images/redeem_items/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $ext         = strtolower(pathinfo($_FILES['item_image']['name'], PATHINFO_EXTENSION));
        $newFileName = uniqid("item_", true) . "." . $ext;
        $targetPath  = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['item_image']['tmp_name'], $targetPath)) {
            $imagePath = "/images/redeem_items/" . $newFileName;
        }
    }

    $stmt = $mysqli->prepare("INSERT INTO redeem_items (item_name, item_points_required, item_value, item_image) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("sids", $name, $points, $value, $imagePath);
    $stmt->execute();
    $stmt->close();

    header("Location: points.php");
    exit;
}

// 編輯項目
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_item'])) {
    $item_id = intval($_POST['item_id']);
    $name    = $_POST['item_name'];
    $points  = intval($_POST['item_points_required']);
    $value   = floatval($_POST['item_value']);
    $imagePath = null;

    // 抓舊圖片
    $stmt = $mysqli->prepare("SELECT item_image FROM redeem_items WHERE item_id=?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $stmt->bind_result($oldImage);
    $stmt->fetch();
    $stmt->close();

    if (!empty($_FILES['item_image']['name'])) {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/images/redeem_items/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $ext         = strtolower(pathinfo($_FILES['item_image']['name'], PATHINFO_EXTENSION));
        $newFileName = uniqid("item_", true) . "." . $ext;
        $targetPath  = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['item_image']['tmp_name'], $targetPath)) {
            $imagePath = "/images/redeem_items/" . $newFileName;

            if ($oldImage) {
                $oldFilePath = $_SERVER['DOCUMENT_ROOT'] . $oldImage;
                if (file_exists($oldFilePath)) unlink($oldFilePath);
            }
        }
    } else {
        $imagePath = $oldImage;
    }

    $stmt = $mysqli->prepare("UPDATE redeem_items SET item_name=?, item_points_required=?, item_value=?, item_image=? WHERE item_id=?");
    $stmt->bind_param("sidsi", $name, $points, $value, $imagePath, $item_id);
    $stmt->execute();
    $stmt->close();

    header("Location: points.php");
    exit;
}

// 刪除項目
if (isset($_GET['delete'])) {
    $item_id = intval($_GET['delete']);

    $stmt = $mysqli->prepare("SELECT item_image FROM redeem_items WHERE item_id=?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $stmt->bind_result($imgPath);
    if ($stmt->fetch() && $imgPath && file_exists($_SERVER['DOCUMENT_ROOT'] . $imgPath)) {
        unlink($_SERVER['DOCUMENT_ROOT'] . $imgPath);
    }
    $stmt->close();

    $stmt = $mysqli->prepare("DELETE FROM redeem_items WHERE item_id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $stmt->close();

    header("Location: points.php");
    exit;
}

// 抓全部兌換項目
$result = $mysqli->query("SELECT * FROM redeem_items ORDER BY created_at DESC");
$items  = $result->fetch_all(MYSQLI_ASSOC);

// 讀取目前規則
$ruleResult = $mysqli->query("SELECT * FROM points_rule LIMIT 1");
$rule       = $ruleResult->fetch_assoc();

// 更新規則
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rule'])) {
    $base_amount = floatval($_POST['pr_base_amount']);
    $points      = intval($_POST['pr_points']);
    $stmt = $mysqli->prepare("UPDATE points_rule 
                              SET pr_base_amount=?, pr_points=?, pr_updated_at=NOW() 
                              WHERE pr_id=?");
    $stmt->bind_param("dii", $base_amount, $points, $rule['pr_id']); 
    $stmt->execute();
    $stmt->close();
    header("Location: points.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>點數管理</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
</head>

<body>
  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
      <!-- 頁面標題 -->
      <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0"><i class="fa-solid fa-coins"></i> 點數管理</h2>
      </div>

      <!-- 點數規則 -->
      <div class="card mb-4 shadow-sm">
        <div class="card-body d-flex justify-content-between align-items-center">
          <div>
            <h5 class="card-title mb-2"><i class="fa-solid fa-scale-balanced text-primary"></i> 點數計算規則</h5>
            <p class="mb-0 text-muted">
              目前設定：消費 <strong><?= $rule['pr_base_amount'] ?> 元</strong> = <strong><?= $rule['pr_points'] ?> 點</strong>
            </p>
            <p class="mb-0 text-muted small">
              最後更新時間：<?= $rule['pr_updated_at'] ?>
            </p>
          </div>
          <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editRuleModal">
            <i class="fa fa-edit"></i> 修改規則
          </button>
        </div>
      </div>

      <!-- 搜尋與篩選（與新增項目同一行） -->
      <div class="mb-3 d-flex align-items-center" style="gap:10px;">
        <input id="points-search" type="text" class="form-control" style="max-width:520px;" placeholder="🔍 搜尋項目名稱 / 所需點數">
        <select id="points-range-filter" class="form-select" style="width:220px;">
          <option value="">所有點數</option>
          <option value="lte100">小於等於 100 點</option>
          <option value="lte500">小於等於 500 點</option>
          <option value="gt500">大於 500 點</option>
        </select>
        <button class="btn btn-success ms-3" data-bs-toggle="modal" data-bs-target="#addItemModal">
          <i class="fa fa-plus"></i> 新增項目
        </button>
      </div>

      <!-- 修改規則 Modal -->
      <div class="modal fade" id="editRuleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content shadow-lg">
            <form method="POST">
              <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fa fa-pen"></i> 修改點數計算規則</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="mb-3">
                  <label class="form-label">消費金額 (元)</label>
                  <input type="number" name="pr_base_amount" step="1" class="form-control" 
                         value="<?= $rule['pr_base_amount'] ?>" required>
                </div>
                <div class="mb-3">
                  <label class="form-label">可得點數</label>
                  <input type="number" name="pr_points" class="form-control" 
                         value="<?= $rule['pr_points'] ?>" required>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                <button type="submit" name="update_rule" class="btn btn-primary">更新規則</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- 兌換項目清單 -->
      <div class="row g-3">
        <?php foreach ($items as $item): ?>
          <div class="col-md-4">
            <div class="card shadow-sm h-100">
              <?php if ($item['item_image']): ?>
                <img src="<?= htmlspecialchars($item['item_image']) ?>" 
                     class="card-img-top" 
                     alt="item"
                     style="height: 200px; object-fit: cover; border-radius: 0.5rem 0.5rem 0 0;">
              <?php endif; ?>

              <!-- ★ 卡片文字全部置中區塊 ★ -->
              <div class="card-body text-center" style="text-align:center !important; width:100%;">

                <!-- 優惠卷名稱 -->
                <h5 class="card-title fw-bold" style="text-align:center !important;">
                  <?= htmlspecialchars($item['item_name']) ?>
                </h5>

                <!-- 需要點數 -->
                <p class="card-text mb-1 text-muted" style="text-align:center !important;">
                  需要 <strong><?= $item['item_points_required'] ?> 點</strong>
                </p>

                <!-- 折扣金額 -->
                <p class="card-text" style="text-align:center !important;">
                  折扣金額：<strong><?= number_format($item['item_value'], 0) ?> 元</strong>
                </p>

                <!-- 按鈕也置中 -->
                <div class="d-flex justify-content-center gap-2 mt-3" style="width:100%; text-align:center !important;">
                  <button class="btn btn-warning btn-sm"
                          data-bs-toggle="modal"
                          data-bs-target="#editItemModal<?= $item['item_id'] ?>">
                    <i class="fa fa-edit"></i> 編輯
                  </button>
                  <a href="points.php?delete=<?= $item['item_id'] ?>"
                     class="btn btn-danger btn-sm"
                     onclick="return confirm('確定刪除？')">
                    <i class="fa fa-trash"></i> 刪除
                  </a>
                </div>
              </div>
            </div>
          </div>

          <!-- 新增項目 Modal -->
          <div class="modal fade" id="addItemModal" tabindex="-1" aria-labelledby="addItemModalLabel" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                  <div class="modal-header">
                    <h5 class="modal-title" id="addItemModalLabel">新增兌換項目</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                  </div>
                  <div class="modal-body">
                    <div class="mb-3">
                      <label class="form-label">項目名稱</label>
                      <input type="text" name="item_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">折扣金額</label>
                      <input type="number" name="item_value" class="form-control" step="0.01" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">需要點數</label>
                      <input type="number" name="item_points_required" class="form-control" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">上傳圖片</label>
                      <input type="file" name="item_image" class="form-control" accept="image/*">
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="submit" name="add_item" class="btn btn-primary">新增</button>
                  </div>
                </form>
              </div>
            </div>
          </div>

          <!-- 編輯 Modal -->
          <div class="modal fade" id="editItemModal<?= $item['item_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                  <input type="hidden" name="item_id" value="<?= $item['item_id'] ?>">
                  <div class="modal-header">
                    <h5 class="modal-title">編輯項目</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                  </div>
                  <div class="modal-body">
                    <div class="mb-3">
                      <label class="form-label">項目名稱</label>
                      <input type="text" name="item_name" class="form-control" value="<?= htmlspecialchars($item['item_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">折扣金額</label>
                      <input type="number" name="item_value" class="form-control" step="0.01"
                             value="<?= $item['item_value'] ?>" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">需要點數</label>
                      <input type="number" name="item_points_required" class="form-control" value="<?= $item['item_points_required'] ?>" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">目前圖片</label><br>
                      <?php if ($item['item_image']): ?>
                        <img src="<?= htmlspecialchars($item['item_image']) ?>" alt="item" class="img-thumbnail mb-2" style="max-height:100px;">
                      <?php else: ?>
                        <p class="text-muted">無圖片</p>
                      <?php endif; ?>
                      <input type="file" name="item_image" class="form-control" accept="image/*">
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="submit" name="edit_item" class="btn btn-primary">更新</button>
                  </div>
                </form>
              </div>
            </div>
          </div>

        <?php endforeach; ?>
      </div>
    </div>

    <?php include 'footer.php'; ?>
  </div>

  <script>
    // 搜尋與篩選點數兌換項目（client-side）
    document.addEventListener('DOMContentLoaded', function () {
      const input = document.getElementById('points-search');
      const sel   = document.getElementById('points-range-filter');
      if (!input) return;

      function applyPointsFilter() {
        const kw    = (input.value || '').trim().toLowerCase();
        const range = sel ? sel.value : '';
        const cols  = document.querySelectorAll('.row.g-3 .col-md-4');
        cols.forEach(col => {
          const card  = col.querySelector('.card');
          const title = (card?.querySelector('.card-title')?.textContent || '').toLowerCase();
          let points = 0;
          try {
            const bodyText = (card?.querySelector('.card-body')?.innerText || '');
            const m = bodyText.match(/(\d+)\s*點/);
            if (m) points = parseInt(m[1], 10);
          } catch (e) { points = 0; }

          const allText = ((card?.innerText) || '').toLowerCase();
          let match = true;
          if (kw) match = title.includes(kw) || allText.includes(kw) || String(points).includes(kw);
          if (match && range) {
            if (range === 'lte100') match = points <= 100;
            if (range === 'lte500') match = points <= 500;
            if (range === 'gt500')  match = points > 500;
          }
          col.style.display = match ? '' : 'none';
        });
      }

      input.addEventListener('input', applyPointsFilter);
      if (sel) sel.addEventListener('change', applyPointsFilter);
      applyPointsFilter();
    });
  </script>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
