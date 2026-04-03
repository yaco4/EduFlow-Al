<?php
session_start();
if (!isset($_SESSION['line_id']) || !isset($_SESSION['line_name'])) {
    header("Location: index.php");
    exit;
}
?>
<link rel="stylesheet" href="style.css">

<div class="modal fade show" id="lineRegisterModal" tabindex="-1" aria-modal="true" role="dialog" style="display:block;">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content custom-modal-content">
      <div class="modal-header custom-modal-header">
        <h5 class="modal-title">LINE 快速註冊</h5>
      </div>
      <div class="modal-body custom-modal-body">
        <form action="line_register_save.php" method="post">
          <!-- 家長姓名 (LINE displayName) -->
          <div class="mb-3">
            <label class="form-label">家長姓名</label>
            <input type="text" class="form-control" name="mem_parent_name" 
                   value="<?= htmlspecialchars($_SESSION['line_name']) ?>" readonly>
          </div>

          <!-- 學生姓名 -->
          <div class="mb-3">
            <label class="form-label">學生姓名</label>
            <input type="text" name="mem_student_name" class="form-control" required>
          </div>

          <!-- 聯絡電話 -->
          <div class="mb-3">
            <label class="form-label">聯絡電話</label>
            <input type="text" name="mem_contact_number" class="form-control" required>
          </div>

          <!-- 使用者帳號 (對應 DB 的 mem_account_number) -->
            <div class="mb-3">
            <label class="form-label">使用者帳號</label>
            <input type="text" name="mem_account_number" class="form-control" required>
            </div>

            <!-- 密碼 -->
            <div class="mb-3">
            <label class="form-label">密碼</label>
            <input type="password" name="mem_password" class="form-control" required>
            </div>

          <!-- 身分證字號 -->
          <div class="mb-3">
            <label class="form-label">身分證字號</label>
            <input type="text" name="mem_ID_card" class="form-control" required>
          </div>

          <!-- 性別 -->
          <div class="mb-3">
            <label class="form-label">性別</label><br>
            <label><input type="radio" name="mem_gender" value="0" required> 男</label>
            <label><input type="radio" name="mem_gender" value="1"> 女</label>
            <label><input type="radio" name="mem_gender" value="2"> 其他</label>
          </div>

          <!-- 出生年月日 -->
          <div class="mb-3">
            <label class="form-label">出生年月日</label>
            <input type="date" name="mem_date_of_birth" class="form-control" required>
          </div>

          <!-- LINE userId -->
          <input type="hidden" name="mem_line_id" value="<?= htmlspecialchars($_SESSION['line_id']) ?>">

          <button type="submit" class="btn btn-success w-100">註冊並登入</button>
        </form>
      </div>
    </div>
  </div>
</div>
