<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_teacher_list');
?>

<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>老師名單</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="teacher.css">
</head>

<body>
  <?php include 'sidebar.php'; ?>
  <div id="content">
    <?php include 'navbar.php'; ?>

    <h2 class="mt-3">👨‍🏫 老師名單</h2>

    <div class="d-flex align-items-center" style="gap:10px; margin-bottom: 20px;">
      <input type="text" id="search-teacher" class="form-control"
        style="max-width: 320px;" placeholder="🔍 搜尋老師... " />

      <select id="state-filter-teacher" class="form-select" style="max-width:160px;">
        <option value="">狀態：全部</option>
        <option value="0">✅啟用</option>
        <option value="1">🚫停用</option>
      </select>
    </div>

    <p id="no-result-message" style="display: none; color: red; font-weight: bold;">
      查無符合的老師資料
    </p>

    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addTeacherModal" style="margin-left: 20px;">
      ➕ 新增老師
    </button>

    <div class="table-responsive table-container mt-3">
      <table class="table table-striped align-middle">
        <thead class="table-light">
          <tr>
            <th>老師編號</th>
            <th>頭像</th>
            <th>老師姓名</th>
            <th>性別</th>
            <th>介紹</th>
            <th>連絡電話</th>
            <th>LINE ID</th>
            <th>帳號</th>
            <th>狀態</th>
            <th>入職日期</th>
            <th>離職日期</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody id="teacher-body">
        </tbody>
      </table>
    </div>
  </div>

  <!-- 新增老師 Modal -->
  <div class="modal fade" id="addTeacherModal" tabindex="-1" aria-labelledby="addTeacherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <form id="add-teacher-form" enctype="multipart/form-data">
          <div class="modal-header">
            <h5 class="modal-title" id="addTeacherModalLabel">新增老師</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">姓名 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="cname" required>
              </div>

              <div class="col-md-6 mb-3">
                <label class="form-label">性別</label>
                <select class="form-select" id="gender" name="gender">
                  <option value="0">男</option>
                  <option value="1">女</option>
                  <option value="2">其他</option>
                </select>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">老師介紹</label>
              <textarea class="form-control" name="bio" rows="3" placeholder="輸入老師簡介..."></textarea>
            </div>

            <div class="mb-3">
              <label class="form-label">老師頭像</label>
              <input type="file" class="form-control" name="photo" accept="image/*">
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">聯絡電話 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="phone" required>
              </div>

              <div class="col-md-6 mb-3">
                <label class="form-label">LINE ID</label>
                <input type="text" class="form-control" name="lineid">
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">帳號 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="acc" required>
              </div>

              <div class="col-md-6 mb-3">
                <label class="form-label">密碼 <span class="text-danger">*</span></label>
                <div class="input-group">
                  <input type="password" class="form-control" id="add-teacher-pass" name="pass" required>
                  <button type="button" class="btn btn-secondary toggle-password" data-target="add-teacher-pass">👁️</button>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">狀態</label>
                <select class="form-select" name="state">
                  <option value="0">✅啟用</option>
                  <option value="1">🚫停用</option>
                </select>
              </div>

              <div class="col-md-6 mb-3">
                <label class="form-label">入職日期 <span class="text-danger">*</span></label>
                <input type="date" class="form-control" name="joiningdate" required>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">離職日期</label>
              <input type="date" class="form-control" name="resignationdate">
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

  <!-- 編輯老師 Modal -->
  <div class="modal fade" id="editTeacherModal" tabindex="-1" aria-labelledby="editTeacherModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <form id="edit-teacher-form" enctype="multipart/form-data">
          <input type="hidden" name="tea_id" id="edit-teacher-hidden-id">

          <div class="modal-header">
            <h5 class="modal-title" id="editTeacherModalLabel">編輯老師資料</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <div class="modal-body">
            <div class="mb-3">
              <label for="edit-teacher-id" class="form-label">老師 ID</label>
              <input type="text" class="form-control" id="edit-teacher-id" readonly>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="edit-teacher-name" class="form-label">老師姓名 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="edit-teacher-name" required>
              </div>

              <div class="col-md-6 mb-3">
                <label for="edit-teacher-gender" class="form-label">性別</label>
                <select class="form-select" id="edit-teacher-gender">
                  <option value="0">男</option>
                  <option value="1">女</option>
                  <option value="2">其他</option>
                </select>
              </div>
            </div>

            <div class="mb-3">
              <label for="edit-teacher-bio" class="form-label">老師介紹</label>
              <textarea class="form-control" id="edit-teacher-bio" rows="3"></textarea>
            </div>

            <div class="mb-3">
              <label for="edit-teacher-photo" class="form-label">老師頭像</label>
              <input type="file" class="form-control" id="edit-teacher-photo" name="tea_image" accept="image/*">
              <img id="current-teacher-photo" src="" alt="目前頭像" class="img-thumbnail mt-2" style="max-width: 120px;">
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="edit-teacher-phone" class="form-label">電話 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="edit-teacher-phone" required>
              </div>

              <div class="col-md-6 mb-3">
                <label for="edit-teacher-lineid" class="form-label">LINE ID</label>
                <input type="text" class="form-control" id="edit-teacher-lineid">
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="edit-teacher-acc" class="form-label">帳號 <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="edit-teacher-acc" required>
              </div>

              <div class="col-md-6 mb-3">
                <label for="edit-teacher-pass" class="form-label">密碼</label>
                <div class="input-group">
                  <input type="password" class="form-control" id="edit-teacher-pass" name="tea_password">
                  <button type="button" class="btn btn-secondary toggle-password" data-target="edit-teacher-pass">👁️</button>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="edit-teacher-state" class="form-label">狀態</label>
                <select class="form-select" id="edit-teacher-state">
                  <option value="0">✅啟用</option>
                  <option value="1">🚫停用</option>
                </select>
              </div>

              <div class="col-md-6 mb-3">
                <label for="edit-teacher-joiningdate" class="form-label">加入日期 <span class="text-danger">*</span></label>
                <input type="date" class="form-control" id="edit-teacher-joiningdate" required>
              </div>
            </div>

            <div class="mb-3">
              <label for="edit-teacher-resignationdate" class="form-label">離職日期</label>
              <input type="date" class="form-control" id="edit-teacher-resignationdate">
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-primary" id="confirm-edit-teacher">儲存變更</button>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <?php include 'footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="teachers.js"></script>
</body>
</html>
