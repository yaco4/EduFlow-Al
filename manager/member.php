<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_member_data');
?>

<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>會員名單</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <!-- FontAwesome Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teacher.css">
</head>

<body>

  <?php include 'sidebar.php'; ?> <!-- 側邊欄 -->
  <div id="content">
    <?php include 'navbar.php'; ?> <!-- 導覽列 -->

    <h2 class="mt-3">👥 會員名單</h2>
    <!-- 搜尋欄位  -->
    <div class="d-flex align-items-center" style="gap:10px; margin-bottom: 20px;">
      <input
        type="text"
        id="search-member"
        class="form-control"
        style="max-width: 320px;"
        placeholder="🔍 搜尋會員... " />

      <select id="state-filter-member" class="form-select" style="max-width:160px;">
        <option value="">狀態：全部</option>
        <option value="0">✅啟用</option>
        <option value="1">🚫停用</option>
      </select>
    </div>

    <!-- 「查無結果」提示：預設隱藏 -->
    <p id="no-result-message" style="display: none; color: red; font-weight: bold;">
      查無符合的會員資料
    </p>

    <!-- 會員按鈕（可選，保留或移除都行）
    <button class="tracher-class-btn btn btn-secondary" data-class="all">所有會員</button> -->

    <!-- 「新增會員」按鈕 (打開 Modal) -->
    <button
      class="btn btn-success"
      data-bs-toggle="modal"
      data-bs-target="#addMemberModal"
      style="margin-left: 20px;">
      ➕ 新增會員
    </button>

    <!-- 顯示目前班級的名稱 
    <div id="tracher-class-title" style="margin-top: 20px; font-weight: 700;"></div>-->

    <!-- 📌 會員表格 -->
    <div class="table-responsive  table-container">
      <table class="table table-striped">
        <thead>
          <tr>
            <th>會員編號</th>
            <th>學生姓名</th>
            <th>會員姓名(家長)</th>
            <th>性別</th>
            <th>連絡電話</th>
            <th>帳號</th>
            <th>狀態</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody id="member-body">
          <tr>
             <!--<td colspan="3">尚未選擇班級</td> -->
          </tr>
        </tbody>
      </table>
    </div>
  </div>

<!-- 新增會員 Modal -->
<div class="modal fade" id="addMemberModal" tabindex="-1" aria-labelledby="addMemberModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form class="modal-content" id="add-member-form" method="post" action="add_member1_res.php">
        <div class="modal-header">
          <h5 class="modal-title" id="addMemberModalLabel">新增會員</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <div class="mb-3">
              <label for="add-member-student-name" class="form-label">學生姓名 <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="mem_student_name"  required>
            </div>
            <div class="mb-3">
              <label for="add-member-parent-name" class="form-label">家長姓名 <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="mem_parent_name" required>
            </div>
            <div class="mb-3">
              <label for="add-member-gender" class="form-label">性別</label>
              <select class="form-select" id="add-member-gender" name="mem_gender" required>
                <option value="0">男</option>
                <option value="1">女</option>
                <option value="2">其他</option>
              </select>
            </div>
            <div class="mb-3">
              <label for="add-member-contact-number" class="form-label">聯絡電話 <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="mem_contact_number" required>
            </div>
            <div class="mb-3">
              <label for="add-member-account-number" class="form-label">帳號 <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="mem_account_number" required>
            </div>
            <div class="mb-3">
              <label for="add-member-password" class="form-label">密碼 <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="password" class="form-control" id="add-member-password" name="mem_password" required>
                <button type="button" class="btn btn-secondary toggle-password" data-target="add-member-password">👁️</button>
              </div>
            </div>
            <div class="mb-3">
              <label for="add-member-state" class="form-label">狀態 <span class="text-danger">*</span></label>
              <select class="form-select" name="mem_state" required>
                <option value="0">✅啟用</option>
                <option value="1">🚫停用</option>
              </select>
            </div>
          
        </div>
        <div class="modal-footer">
        <button type="submit" class="btn btn-primary">送出</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- 編輯會員 Modal -->
<div class="modal fade" id="editMemberModal" tabindex="-1" aria-labelledby="editMemberModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
  <form class="modal-content" id="edit_member-form" method="post" action="edit_member1.php">
        
        <div class="modal-header">
          <h5 class="modal-title" id="editMemberModalLabel">編輯會員</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
                  <input type="hidden" id="edit-member-id">
            <div class="mb-3">
                    <label for="edit-member-student-name" class="form-label">學生姓名 <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit-member-student-name" required>
            </div>
            <div class="mb-3">
                    <label for="edit-member-parent-name" class="form-label">家長姓名 <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit-member-parent-name" required>
            </div>
            <div class="mb-3">
                    <label for="edit-member-gender" class="form-label">性別 <span class="text-danger">*</span></label>
                    <select class="form-select" id="edit-member-gender" required>
                <option value="0">男</option>
                <option value="1">女</option>
                <option value="2">其他</option>
              </select>
            </div>
            <div class="mb-3">
                    <label for="edit-member-contact-number" class="form-label">聯絡電話 <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit-member-contact-number" required>
            </div>
            <div class="mb-3">
                    <label for="edit-member-account-number" class="form-label">帳號 <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit-member-account-number" required>
            </div>
            <div class="mb-3">
                    <label for="edit-member-password" class="form-label">密碼</label>
                    <div class="input-group">
                      <input type="password" class="form-control" id="edit-member-password">
                      <button type="button" class="btn btn-secondary toggle-password" data-target="edit-member-password">👁️</button>
                    </div>
                  </div>

                  <div class="mb-3">
                    <label for="edit-member-state" class="form-label">狀態 <span class="text-danger">*</span></label>
                    <select class="form-select" id="edit-member-state" required>
                      <option value="0">✅啟用</option>
                      <option value="1">🚫停用</option>
                    </select>
                  </div>
        </div>
        <div class="modal-footer">
        <button type="button" class="btn btn-primary" id="confirm-edit-member">儲存變更</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
        </div>
    </div>
  </div>
</div>



  <?php include 'footer.php'; ?> <!-- 頁尾 -->

 
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <!-- JavaScript -->
 <script src="member.js"></script>
 
</body>
 
</html>



