<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_places');
?>

<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>地點</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="place_styles.css">
  <link rel="stylesheet" href="common.css">

  <style>
        /* 表格外層滾動區 */
        .table-wrapper {
            max-height: calc(100vh - 300px);
            overflow: auto;
            margin-top: 12px;
            padding-right: 8px;
        }

        #location-table { width: 100%; }
        #location-table thead th {
            position: sticky;
            top: 0;
            background: #fff;
            z-index: 1;
        }

        /* ⭐⭐ 表格置中（th + td 全部置中）⭐⭐ */
        #location-table th,
        #location-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
  </style>
</head>

<body>

  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <h2><i class="fas fa-map-marker-alt"></i>地點管理</h2>

    <button class="button" onclick="openModal('location-modal')">新增地點</button>

    <input type="text" id="search-input" class="form-control" placeholder="搜尋地點..."
           style="width: 220px; display: inline-block; margin-left: 20px;">

    <select id="location-status-filter" class="form-select"
            style="width:160px; display:inline-block; margin-left:10px;">
        <option value="">全部狀態</option>
        <option value="0">🟢 可借用</option>
        <option value="1">⚠️ 維修中</option>
        <option value="2">🔴 使用中</option>
    </select>

    <div class="table-wrapper">
        <table id="location-table" class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>編號</th>
                    <th>地點名稱</th>
                    <th>容納人數</th>
                    <th>狀態</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody id="location-tbody">
                <!-- JS 動態載入地點資料 -->
            </tbody>
        </table>
    </div>

    <!-- 地點新增 Modal -->
    <div id="location-modal" class="modal" style="display:none;">
        <div class="modal-container">
            <span class="close" onclick="closeModal('location-modal')">&times;</span>
            <h2>新增地點</h2>

            <div class="modal-input-group">
                <label for="modal-location-name"><span style="color:red">*</span>地點名稱：</label>
                <input type="text" id="modal-location-name" required>
            </div>

            <div class="modal-input-group">
                <label for="modal-capacity"><span style="color:red">*</span>容納人數：</label>
                <input type="number" id="modal-capacity" min="1" required>
            </div>

            <div class="modal-input-group">
                <label for="modal-location-status"><span style="color:red">*</span>狀態：</label>
                <select id="modal-location-status" required>
                    <option value="0">🟢可借用</option>
                    <option value="1">⚠️維修中</option>
                    <option value="2">🔴使用中</option>
                </select>
            </div>

            <button class="button" type="button" onclick="addLocation()">確定</button>
        </div>
    </div>

    <?php include 'footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="place.js"></script>

</body>
</html>
