<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>學生名單</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <!-- FontAwesome Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="teacher.css">
</head>

<body>

  <?php include 'sidebar.php'; ?> <!-- 側邊欄 -->
  <div id="content">
    <?php include 'navbar.php'; ?> <!-- 導覽列 -->

    <h2 class="mt-3">🎓 學生名單</h2>
    <!-- 搜尋欄位 (不用先點哪一班) -->
    <input
      type="text"
      id="search-student"
      class="form-control"
      style="max-width: 300px; margin-bottom: 20px;"
      placeholder="🔍 搜尋學生... " />

    <!-- 「查無結果」提示：預設隱藏 -->
    <p id="no-result-message" style="display: none; color: red; font-weight: bold;">
      查無符合的學生資料
    </p>


    <!-- 班級按鈕（可選，保留或移除都行） -->
    <button class="student-class-btn btn btn-secondary" data-class="all">所有班級</button>
    <button class="student-class-btn btn btn-primary" data-class="A班">A班</button>
    <button class="student-class-btn btn btn-primary" data-class="B班">B班</button>
    <button class="student-class-btn btn btn-primary" data-class="C班">C班</button>

    <!-- 「新增學生」按鈕 (打開 Modal) -->
    <button
      class="btn btn-success"
      data-bs-toggle="modal"
      data-bs-target="#addStudentModal"
      style="margin-left: 20px;">
      ➕ 新增學生
    </button>

    <!-- 顯示目前班級的名稱 -->
    <div id="student-class-title" style="margin-top: 20px; font-weight: 700;"></div>

    <!-- 📌 學生表格 -->
    <div class="table-responsive  table-container">
      <table class="table table-striped">
        <thead>
          <tr>
          <th>班級</th>
            <th>學生編號</th>
            <th>姓名</th>
            
            <th>操作</th>
          </tr>
        </thead>
        <tbody id="student-body">
          <tr>
            <td colspan="3">尚未選擇班級</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>


<!-- （1）按鈕：點擊後彈出「新增學生」的 Modal 
<button class="btn btn-success mb-3" id="btn-add-student" data-bs-toggle="modal" data-bs-target="#addStudentModal">
➕ 新增學生
</button>-->

<!-- （2）Modal：讓使用者輸入「班級」+「ID」+「姓名」 -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-labelledby="addStudentModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="addStudentModalLabel">新增學生</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">

        <!-- 學生姓名 -->
        <div class="mb-3">
          <label for="new-student-name" class="form-label">學生姓名：</label>
          <input type="text" id="new-student-name" class="form-control" />
        </div>

        <!-- 選擇班級 -->
        <div class="mb-3">
          <label for="new-student-class" class="form-label">選擇班級：</label>
          <select id="new-student-class" class="form-select">
            <option value="A班">A班</option>
            <option value="B班">B班</option>
            <option value="C班">C班</option>
          </select>
        </div>

        <!-- 指定編號(數字) -->
        <div class="mb-3">
          <label for="new-student-id" class="form-label">學生編號(數字)：</label>
          <input type="number" id="new-student-id" value="1" min="1" class="form-control" placeholder="例如 1, 2, 3..." />
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
        <button type="button" class="btn btn-primary" id="confirm-add-student">確認新增</button>
      </div>
    </div>
  </div>
</div>


<!-- 編輯學生 Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-labelledby="editStudentModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="editStudentModalLabel">編輯學生</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">

        <!-- 班級（下拉選單） -->
        <div class="mb-3">
          <label for="edit-student-class" class="form-label">班級：</label>
          <select id="edit-student-class" class="form-select">
            <option value="A班">A班</option>
            <option value="B班">B班</option>
            <option value="C班">C班</option>
          </select>
        </div>

        <!-- 學生編號(數字) -->
        <div class="mb-3">
          <label for="edit-student-id" class="form-label">學生編號(數字)：</label>
          <input type="number" id="edit-student-id" class="form-control" />
        </div>

        <!-- 學生姓名 -->
        <div class="mb-3">
          <label for="edit-student-name" class="form-label">學生姓名：</label>
          <input type="text" id="edit-student-name" class="form-control" />
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
        <button type="button" class="btn btn-primary" id="confirm-edit-student">確認編輯</button>
      </div>
    </div>
  </div>
</div>


  <?php include 'footer.php'; ?> <!-- 頁尾 -->

 
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <!-- JavaScript -->
 <script src="students.js"></script>
</body>
 
</html>