<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_equipment');

// 資料庫連接
require_once('db_connect.php');
$conn = $conn;

// 處理新增設備
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_equipment'])) {
        $name = $conn->real_escape_string($_POST['name']);
        $quantity = intval($_POST['quantity']);
        
        $sql = "INSERT INTO equipment (equ_name, equ_total_quantity, equ_available_quantity) 
                VALUES ('$name', $quantity, $quantity)";
        $conn->query($sql);
    }
    
    // 處理更新設備
    if (isset($_POST['update_equipment'])) {
        $id = intval($_POST['id']);
        $name = $conn->real_escape_string($_POST['name']);
        $quantity = intval($_POST['quantity']);
        $status = intval($_POST['status']);
        
        $sql = "UPDATE equipment SET 
                equ_name = '$name',
                equ_total_quantity = $quantity,
                equ_available_quantity = $quantity,
                equ_status = $status
                WHERE equ_id = $id";
        $conn->query($sql);
    }
    
    // 刷新頁面
    header("Location: equipment_management.php");
    exit();
}

// 處理刪除設備
if (isset($_GET['delete_equipment'])) {
    $id = intval($_GET['id']);
    
    // 先確認設備存在
    $check_sql = "SELECT * FROM equipment WHERE equ_id = $id";
    $result = $conn->query($check_sql);
    
    if ($result->num_rows > 0) {
        $sql = "DELETE FROM equipment WHERE equ_id = $id";
        $conn->query($sql);
    }
    
    // 刷新頁面
    header("Location: equipment_management.php");
    exit();
}

// 獲取所有設備
$equipment = [];
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$sql = "SELECT * FROM equipment WHERE equ_name LIKE '%$search%' ORDER BY equ_name";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $equipment[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>設備管理</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="common.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <style>
        #content {
            padding: 20px;
            margin-left: 250px; /* 與側邊欄寬度一致 */
        }

        .table-container {
            width: 90%;
            margin-top: 20px;
            /* 當資料過多時允許區塊內捲動，避免頁面整體無法看到下方審核項目 */
            max-height: calc(100vh - 320px);
            overflow: auto;
            padding-right: 8px; /* 給予滾動條空間 */
        }

        /* ⭐ 表頭與表格內容全部置中 ⭐ */
        .table th,
        .table td {
            text-align: center;
            vertical-align: middle;
        }

        .status-available {
            color: #28a745;
        }
        .status-maintenance {
            color: #ffc107;
        }
        .status-scrapped {
            color: #dc3545;
        }
        .search-container {
            margin-bottom: 20px;
            display: flex;
        }
        .search-container input {
            width: 300px;
            margin-right: 10px;
        }
        .action-buttons {
            white-space: nowrap;
        }
        .edit-form {
            display: none;
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-top: 10px;
        }
    </style>
</head>

<body>
    <?php include 'sidebar.php'; ?>
    <?php include 'navbar.php'; ?>

    <div id="content">
        <h2><i class="fas fa-cogs"></i>設備管理</h2>
        
        <!-- 搜索和新增按鈕 -->
        <div class="search-container">
            <div class="d-flex w-100 align-items-center gap-2">
                <input id="equipment-search" type="text" name="search" class="form-control"
                       placeholder="🔍 搜尋設備名稱 / 狀態..." 
                       value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
                <select id="equipment-status-filter" class="form-select" style="width:160px;">
                    <option value="">全部狀態</option>
                    <option value="0">可使用</option>
                    <option value="1">維修中</option>
                    <option value="2">已報廢</option>
                </select>
                <button id="equipment-search-clear" type="button" class="btn btn-outline-secondary">清除</button>
                <button id="showFormBtn" class="btn btn-success ms-auto">
                    <i class="fas fa-plus"></i> 新增設備
                </button>
            </div>
        </div>
        
        <!-- 新增設備表單 (預設隱藏) -->
        <div id="equipmentForm" class="card mb-4" style="display: none;">
            <div class="card-header">
                <h4>新增設備</h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label>設備名稱</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>總數量</label>
                        <input type="number" name="quantity" class="form-control" min="1" required>
                    </div>
                    <button type="submit" name="add_equipment" class="btn btn-success">新增設備</button>
                    <button type="button" id="cancelFormBtn" class="btn btn-secondary">取消</button>
                </form>
            </div>
        </div>
        
        <!-- 設備列表 -->
        <div class="table-container">
            <table class="table table-bordered table-hover">
                <thead class="table-light">
                    <tr>
                        <th>編號</th>
                        <th>設備名稱</th>
                        <th>總數量</th>
                        <th>可用數量</th>
                        <th>狀態</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($equipment as $item): ?>
                    <tr>
                        <td><?= $item['equ_id'] ?></td>
                        <td><?= htmlspecialchars($item['equ_name']) ?></td>
                        <td><?= $item['equ_total_quantity'] ?></td>
                        <td><?= $item['equ_available_quantity'] ?></td>
                        <td>
                            <?php 
                            switch($item['equ_status']) {
                                case 0: echo '<span class="status-available">● 可使用</span>'; break;
                                case 1: echo '<span class="status-maintenance">▲ 維修中</span>'; break;
                                case 2: echo '<span class="status-scrapped">■ 已報廢</span>'; break;
                            }
                            ?>
                        </td>
                        <td class="action-buttons">
                            <button class="btn btn-sm btn-primary edit-btn" data-id="<?= $item['equ_id'] ?>">
                                <i class="fas fa-edit"></i> 編輯
                            </button>
                            <button class="btn btn-sm btn-danger delete-btn" 
                                    data-id="<?= $item['equ_id'] ?>" 
                                    data-name="<?= htmlspecialchars($item['equ_name']) ?>">
                                <i class="fas fa-trash"></i> 刪除
                            </button>
                        </td>
                    </tr>
                    <tr id="edit-form-<?= $item['equ_id'] ?>" class="edit-form">
                        <td colspan="6">
                            <form method="POST" class="row g-3">
                                <input type="hidden" name="id" value="<?= $item['equ_id'] ?>">
                                <div class="col-md-3">
                                    <label>設備名稱</label>
                                    <input type="text" name="name" class="form-control" 
                                           value="<?= htmlspecialchars($item['equ_name']) ?>" required>
                                </div>
                                <div class="col-md-2">
                                    <label>總數量</label>
                                    <input type="number" name="quantity" class="form-control" min="1" 
                                           value="<?= $item['equ_total_quantity'] ?>" required>
                                </div>
                                <div class="col-md-2">
                                    <label>狀態</label>
                                    <select name="status" class="form-select">
                                        <option value="0" <?= $item['equ_status'] == 0 ? 'selected' : '' ?>>可使用</option>
                                        <option value="1" <?= $item['equ_status'] == 1 ? 'selected' : '' ?>>維修中</option>
                                        <option value="2" <?= $item['equ_status'] == 2 ? 'selected' : '' ?>>已報廢</option>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" name="update_equipment" class="btn btn-success me-2">
                                        <i class="fas fa-save"></i> 儲存
                                    </button>
                                    <button type="button" class="btn btn-secondary cancel-edit-btn" 
                                            data-id="<?= $item['equ_id'] ?>">
                                        取消
                                    </button>
                                </div>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php include 'footer.php'; ?>  <!-- 頁尾 -->
    </div>

    <!-- 刪除確認模態框 -->
    <div class="modal fade" id="deleteModal" tabindex="-1" 
         aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">確認刪除</h5>
                    <button type="button" class="btn-close" 
                            data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>您確定要刪除設備 "<span id="equipment-name"></span>" 嗎？此操作無法撤銷。</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" 
                            data-bs-dismiss="modal">取消</button>
                    <a id="confirm-delete" href="#" class="btn btn-danger">確認刪除</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // 顯示/隱藏新增設備表單
        document.getElementById('showFormBtn').addEventListener('click', function() {
            document.getElementById('equipmentForm').style.display = 'block';
        });
        
        document.getElementById('cancelFormBtn').addEventListener('click', function() {
            document.getElementById('equipmentForm').style.display = 'none';
        });

        // 編輯按鈕點擊事件
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                // 隱藏所有編輯表單
                document.querySelectorAll('.edit-form').forEach(form => {
                    form.style.display = 'none';
                });
                // 顯示當前編輯表單
                document.getElementById(`edit-form-${id}`).style.display = 'table-row';
            });
        });

        // 取消編輯按鈕點擊事件
        document.querySelectorAll('.cancel-edit-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                document.getElementById(`edit-form-${id}`).style.display = 'none';
            });
        });

        // 刪除按鈕點擊事件
        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                
                // 設置模態框內容
                document.getElementById('equipment-name').textContent = name;
                document.getElementById('confirm-delete').href = `equipment_management.php?delete_equipment&id=${id}`;
                
                // 顯示模態框
                const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
                modal.show();
            });
        });
    </script>

    <script>
        // 即時搜尋（client-side）
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.getElementById('equipment-search');
            const clearBtn = document.getElementById('equipment-search-clear');
            if (!input) return;
            const statusSel = document.getElementById('equipment-status-filter');

            function doFilter() {
                const kw = input.value.trim().toLowerCase();
                const status = statusSel?.value;
                const tbody = document.querySelector('.table-container table tbody');
                if (!tbody) return;
                const rows = Array.from(tbody.querySelectorAll('tr'));
                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    if (row.classList.contains('edit-form')) continue;
                    const nameCell = row.cells[1];
                    const statusCell = row.cells[4];
                    const nameText = (nameCell?.textContent || '').toLowerCase();
                    const statusText = (statusCell?.textContent || '').toLowerCase();
                    let match = true;
                    if (kw) {
                        match = (
                            nameText.includes(kw) || 
                            statusText.includes(kw) || 
                            row.textContent.toLowerCase().includes(kw)
                        );
                    }
                    if (match && status !== '') {
                        match = String(
                            row.cells[4]?.textContent || ''
                        ).toLowerCase().includes(
                            (status === '0' ? '可使用' : (status === '1' ? '維修' : '報廢')).toLowerCase()
                        );
                        if (!match) {
                            const dataState = row.getAttribute('data-state');
                            if (dataState !== null) match = String(dataState) === String(status);
                        }
                    }
                    row.style.display = match ? '' : 'none';
                    const next = row.nextElementSibling;
                    if (next && next.classList.contains('edit-form')) {
                        next.style.display = match ? 'table-row' : 'none';
                    }
                }
            }

            input.addEventListener('input', doFilter);
            statusSel?.addEventListener('change', doFilter);
            clearBtn?.addEventListener('click', function () {
                input.value = '';
                if (statusSel) statusSel.value = '';
                doFilter();
            });
        });
    </script>
</body>
</html>
