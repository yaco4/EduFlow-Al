<?php
// 建議開發階段先打開錯誤顯示
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
$teacherAccount = $_SESSION['username'] ?? '';
$toastType      = $_SESSION['toastType'] ?? '';
$toastMessage   = $_SESSION['toastMessage'] ?? '';
$formData       = $_SESSION['formData'] ?? [];
unset($_SESSION['formData']);

// 統一用 db_connect.php 建立 $conn
require_once __DIR__ . '/db_connect.php';
if ($conn->connect_error) {
    die("資料庫連線失敗：" . $conn->connect_error);
}

/* 取得教師姓名 */
$sql = "SELECT tea_name 
        FROM teacher 
        WHERE tea_account_number = '" . $conn->real_escape_string($teacherAccount) . "'";
$result = $conn->query($sql);
$teacherName = ($result && $result->num_rows > 0)
    ? $result->fetch_assoc()['tea_name']
    : $teacherAccount;

/* 獲取所有可借用的地點（包含使用中的地點） */
$locations = [];
$sql = "SELECT pla_pace_name, pla_capacity, pla_state 
        FROM place 
        WHERE pla_state IN (0, 2)";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $locations[] = $row;
    }
}

/* 獲取所有可用設備 */
$equipmentList = [];
$sql = "SELECT equ_name, equ_available_quantity 
        FROM equipment 
        WHERE equ_status = 0 
          AND equ_available_quantity > 0";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $equipmentList[] = $row;
    }
}

// 清除 session 中的 toast 訊息
unset($_SESSION['toastType'], $_SESSION['toastMessage']);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<title>地點及設備申請</title>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="common.css">

<style>
/* ==========================  
   修正：消除透明覆蓋層  
   ========================== */
.modal-backdrop,
.offcanvas-backdrop,
.overlay,
.page-overlay,
.loading-overlay {
    pointer-events: none !important;
    opacity: 0 !important;
}

/* 確保主內容位於最上層 */
#content {
    position: relative;
    z-index: 50 !important;
}

/* 其他樣式 */
.location-status, .equipment-status {
  font-size: 0.9rem;
  margin-left: 10px;
}
.location-capacity, .equipment-quantity {
  color: #6c757d;
  font-size: 0.8rem;
}
.time-input-group {
  display: flex;
  align-items: center;
  gap: 10px;
}
.time-input-group .form-control {
  flex: 1;
}
.time-separator {
  font-weight: bold;
}
.availability-status {
  font-size: 0.8rem;
  margin-top: 5px;
}
.weekday-btn.active {
  background-color: #0d6efd;
  color: white;
}
.location-option-unavailable {
  color: #dc3545;
}
.location-option-available {
  color: #28a745;
}
.btn-group .btn {
  cursor: pointer;
}
.btn-outline-primary {
  transition: all 0.3s ease;
}
.btn-outline-primary:hover {
  background-color: #0d6efd;
  color: white;
}
</style>

</head>
<body>

<?php include 'sidebar.php'; ?>

<div id="content">
<?php include 'navbar.php'; ?>

<h2 class="mt-3">🏢🛠️地點及設備申請</h2>

<!-- 申請按鈕 -->
<div class="text-center mb-4">
  <button type="button" class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#locationModal">
    <i class="fa-solid fa-map-location-dot"></i> 申請地點
  </button>
  <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#equipmentModal">
    <i class="fa-solid fa-computer"></i> 申請設備
  </button>
</div>
<!-- 申請記錄表格 -->
<div class="card mt-4">
  <div class="card-header">
    <h4>申請記錄</h4>
  </div>
  <div class="card-body">
    <ul class="nav nav-tabs" id="myTab" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" id="location-tab" data-bs-toggle="tab"
                data-bs-target="#location-tab-pane" type="button" role="tab">
          地點申請
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="equipment-tab" data-bs-toggle="tab"
                data-bs-target="#equipment-tab-pane" type="button" role="tab">
          設備申請
        </button>
      </li>
    </ul>

    <div class="tab-content p-3 border border-top-0 rounded-bottom" id="myTabContent">
      <div class="tab-pane fade show active" id="location-tab-pane" role="tabpanel">
        <?php include 'fetch_location_applications.php'; ?>
      </div>

      <div class="tab-pane fade" id="equipment-tab-pane" role="tabpanel">
        <?php include 'fetch_equipment_applications.php'; ?>
      </div>
    </div>
  </div>
</div>


<!-- ================================
     地點申請 Modal
================================ -->
<div class="modal fade" id="locationModal" tabindex="-1" aria-labelledby="locationModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
    
      <div class="modal-header">
        <h5 class="modal-title" id="locationModalLabel">地點申請表單</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <form method="POST" action="apply_resource.php" id="locationForm">

          <div class="mb-3">
            <label class="form-label">姓名 <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="name"
                   value="<?= htmlspecialchars($formData['name'] ?? $teacherName) ?>"
                   required readonly>
          </div>

          <!-- 重複模式 -->
          <div class="mb-3">
            <label class="form-label">重複模式 <span class="text-danger">*</span></label>
            <div class="btn-group w-100" id="repeatModeButtons">
              <button type="button" class="btn btn-outline-primary <?= empty($formData['selected_days']) ? 'active' : '' ?>"
                      data-mode="single">單次</button>
              <button type="button" class="btn btn-outline-primary <?= !empty($formData['selected_days']) ? 'active' : '' ?>"
                      data-mode="weekly">每週重複</button>
            </div>
          </div>

          <!-- 單次日期 -->
          <div id="single-date-section" class="mb-3"
               style="<?= !empty($formData['selected_days']) ? 'display:none;' : '' ?>">
            <label class="form-label">使用日期 <span class="text-danger">*</span></label>
            <input type="date" class="form-control" name="single_date" id="singleDate"
                   min="<?= date('Y-m-d') ?>"
                   value="<?= htmlspecialchars($formData['single_date'] ?? '') ?>">
          </div>

          <!-- 每週日期 -->
          <div id="weekly-repeat-section"
               class="mb-3"
               style="<?= empty($formData['selected_days']) ? 'display:none;' : '' ?>">

            <div class="row mb-3">
              <div class="col-md-6">
                <label class="form-label">開始日期 <span class="text-danger">*</span></label>
                <input type="date" class="form-control" name="start_date" id="startDate"
                       min="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($formData['start_date'] ?? '') ?>">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">重複星期 <span class="text-danger">*</span></label>
              <div class="btn-group d-flex flex-wrap" id="weekdayButtons">
                <?php
                $weekdays = ['日','一','二','三','四','五','六'];
                $selectedDays = isset($formData['selected_days']) ? explode(',', $formData['selected_days']) : [];
                for ($i=0; $i<7; $i++):
                ?>
                <button type="button"
                        class="btn btn-outline-primary flex-fill weekday-btn <?= in_array($i, $selectedDays) ? 'active' : '' ?>"
                        data-day="<?= $i ?>"><?= $weekdays[$i] ?></button>
                <?php endfor; ?>
              </div>

              <input type="hidden" name="selected_days" id="selected_days"
                     value="<?= htmlspecialchars($formData['selected_days'] ?? '') ?>">
            </div>

            <div class="mb-3">
              <label class="form-label">重複間隔 <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="number" class="form-control" name="repeat_interval"
                       min="1" max="52"
                       value="<?= htmlspecialchars($formData['repeat_interval'] ?? 1) ?>">
                <span class="input-group-text">週</span>
              </div>
            </div>
          </div>


          <!-- 時間 -->
          <div class="mb-3">
            <label class="form-label">使用時間 <span class="text-danger">*</span></label>
            <div class="time-input-group">
              <input type="time" class="form-control" name="start_time" id="startTime"
                     value="<?= htmlspecialchars($formData['start_time'] ?? '') ?>" required>
              <span class="time-separator">~</span>
              <input type="time" class="form-control" name="end_time" id="endTime"
                     value="<?= htmlspecialchars($formData['end_time'] ?? '') ?>" required>
            </div>
            <div id="availabilityStatus" class="availability-status"></div>
          </div>


          <!-- 地點 -->
          <div class="mb-3">
            <label class="form-label">地點名稱 <span class="text-danger">*</span></label>
            <select class="form-select" name="location_name" id="locationSelect" required>
              <option value="" disabled selected>請選擇地點</option>

              <?php foreach ($locations as $location): ?>
              <option value="<?= htmlspecialchars($location['pla_pace_name']) ?>"
                      data-capacity="<?= $location['pla_capacity'] ?>"
                      data-state="<?= $location['pla_state'] ?>"
                      class="<?= $location['pla_state']==0 ? 'location-option-available':'location-option-unavailable' ?>"
                      <?= (isset($formData['location_name']) && $formData['location_name']==$location['pla_pace_name']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($location['pla_pace_name']) ?> (容納 <?= $location['pla_capacity'] ?>)
              </option>
              <?php endforeach; ?>
            </select>
            <div id="locationStatus" class="location-status"></div>
          </div>


          <div class="mb-3">
            <label class="form-label">電話 <span class="text-danger">*</span></label>
            <input type="tel" class="form-control" name="phone"
                   pattern="[0-9]{10}"
                   value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label">聯絡人 <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="contact_person"
                   value="<?= htmlspecialchars($formData['contact_person'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label">用途說明 <span class="text-danger">*</span></label>
            <textarea class="form-control" rows="3" name="reason" required><?= htmlspecialchars($formData['reason'] ?? '') ?></textarea>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
            <button type="submit" name="submit_location" class="btn btn-primary">確認申請</button>
          </div>

        </form>
      </div>
    </div>
  </div>
</div>

<!-- ================================
     設備申請 Modal
================================ -->
<div class="modal fade" id="equipmentModal" tabindex="-1" aria-labelledby="equipmentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
    
      <div class="modal-header">
        <h5 class="modal-title" id="equipmentModalLabel">設備申請表單</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <form method="POST" action="apply_resource.php">

          <div class="mb-3">
            <label class="form-label">姓名 <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="name"
                   value="<?= htmlspecialchars($teacherName); ?>" readonly required>
          </div>

          <div class="mb-3">
            <label class="form-label">設備名稱 <span class="text-danger">*</span></label>
            <select class="form-select" name="equipment_name" id="equipmentSelect" required>
              <option selected disabled>請選擇設備</option>
              <?php foreach ($equipmentList as $e): ?>
              <option value="<?= htmlspecialchars($e['equ_name']) ?>"
                      data-quantity="<?= $e['equ_available_quantity'] ?>">
                <?= htmlspecialchars($e['equ_name']) ?>（剩餘 <?= $e['equ_available_quantity'] ?> 台）
              </option>
              <?php endforeach; ?>
            </select>
            <div id="equipmentStatus" class="equipment-status"></div>
          </div>

          <div class="mb-3">
            <label class="form-label">申請數量 <span class="text-danger">*</span></label>
            <input type="number" class="form-control" name="equipment_quantity"
                   id="equipmentQuantity" min="1" value="1" required>
            <small class="text-muted" id="maxQuantityHint">請輸入申請數量</small>
          </div>

          <!-- 重複模式 -->
          <div class="mb-3">
            <label class="form-label">重複模式</label>
            <div class="btn-group w-100" id="equipmentRepeatButtons">
              <button type="button" class="btn btn-outline-primary active" data-mode="single">單次</button>
              <button type="button" class="btn btn-outline-primary" data-mode="weekly">每週重複</button>
            </div>
          </div>

          <!-- 單次 -->
          <div id="equipment-single-date-section" class="mb-3">
            <label class="form-label">使用日期 <span class="text-danger">*</span></label>
            <input type="date" class="form-control" name="single_date" min="<?= date('Y-m-d') ?>" required>
          </div>

          <!-- 每週 -->
          <div id="equipment-weekly-repeat-section" class="mb-3" style="display:none;">
            <div class="row mb-3">
              <div class="col-md-6">
                <label class="form-label">開始日期 <span class="text-danger">*</span></label>
                <input type="date" class="form-control" name="start_date" min="<?= date('Y-m-d') ?>">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">重複星期 <span class="text-danger">*</span></label>
              <div class="btn-group d-flex flex-wrap" id="equipmentWeekdayButtons">
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="0">日</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="1">一</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="2">二</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="3">三</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="4">四</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="5">五</button>
                <button type="button" class="btn btn-outline-primary flex-fill weekday-btn" data-day="6">六</button>
              </div>

              <input type="hidden" name="selected_days" id="equipment_selected_days">
            </div>

            <div class="mb-3">
              <label class="form-label">重複間隔</label>
              <div class="input-group">
                <input type="number" class="form-control" name="repeat_interval" value="1" min="1" max="52">
                <span class="input-group-text">週</span>
              </div>
            </div>
          </div>


          <div class="mb-3">
            <label class="form-label">使用時間 <span class="text-danger">*</span></label>
            <div class="time-input-group">
              <input type="time" class="form-control" name="start_time" required>
              <span class="time-separator">~</span>
              <input type="time" class="form-control" name="end_time" required>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">電話 <span class="text-danger">*</span></label>
            <input type="tel" class="form-control" name="phone" pattern="[0-9]{10}" required>
          </div>

          <div class="mb-3">
            <label class="form-label">聯絡人 <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="contact_person" required>
          </div>

          <div class="mb-3">
            <label class="form-label">用途說明 <span class="text-danger">*</span></label>
            <textarea class="form-control" name="reason" rows="3" required></textarea>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
            <button type="submit" name="submit_equipment" class="btn btn-success">確認申請</button>
          </div>

        </form>
      </div>
    </div>
  </div>
</div>
<!-- Toast 提示區 -->
<div class="toast-container position-fixed bottom-0 end-0 p-3">
  <div id="formToast"
       class="toast align-items-center text-white
       <?php echo ($toastType === 'success') ? 'bg-success' : (($toastType === 'error') ? 'bg-danger' : ''); ?>
       border-0"
       role="alert" aria-live="assertive" aria-atomic="true"
       style="<?php echo (!$toastType) ? 'display:none;' : ''; ?>">
    <div class="d-flex">
      <div class="toast-body">
        <?php echo htmlspecialchars($toastMessage); ?>
      </div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto"
              data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
  </div>
</div>

</div><!-- /#content -->

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ============================
// 共用函式區
// ============================

// 地點：重複模式切換
function setupRepeatModeToggle() {
  const modeButtons   = document.querySelectorAll('#repeatModeButtons [data-mode]');
  const singleSection = document.getElementById('single-date-section');
  const weeklySection = document.getElementById('weekly-repeat-section');
  if (!modeButtons.length || !singleSection || !weeklySection) return;

  modeButtons.forEach(btn => {
    btn.addEventListener('click', function () {
      modeButtons.forEach(b => b.classList.remove('active'));
      this.classList.add('active');

      const mode = this.getAttribute('data-mode');
      const singleDateInput = document.querySelector('#locationModal input[name="single_date"]');
      const startDateInput  = document.querySelector('#locationModal input[name="start_date"]');
      const repeatInput     = document.querySelector('#locationModal input[name="repeat_interval"]');
      const daysInput       = document.querySelector('#locationModal input[name="selected_days"]');

      if (mode === 'single') {
        singleSection.style.display = 'block';
        weeklySection.style.display = 'none';
        if (singleDateInput) singleDateInput.required = true;
        if (startDateInput)  startDateInput.required  = false;
        if (repeatInput)     repeatInput.required     = false;
        if (daysInput)       daysInput.required       = false;
      } else {
        singleSection.style.display = 'none';
        weeklySection.style.display = 'block';
        if (singleDateInput) singleDateInput.required = false;
        if (startDateInput)  startDateInput.required  = true;
        if (repeatInput)     repeatInput.required     = true;
        if (daysInput)       daysInput.required       = true;
      }
    });
  });
}

// 地點：星期按鈕
function setupWeekdayButtons() {
  const weekdayButtons   = document.querySelectorAll('#weekdayButtons .weekday-btn');
  const selectedDaysInput = document.getElementById('selected_days');
  if (!weekdayButtons.length || !selectedDaysInput) return;

  let selectedDays = selectedDaysInput.value ? selectedDaysInput.value.split(',') : [];

  weekdayButtons.forEach(btn => {
    const day = btn.getAttribute('data-day');
    if (selectedDays.includes(day)) {
      btn.classList.add('active');
    }
    btn.addEventListener('click', function () {
      if (this.classList.contains('active')) {
        this.classList.remove('active');
        selectedDays = selectedDays.filter(d => d !== day);
      } else {
        this.classList.add('active');
        selectedDays.push(day);
      }
      selectedDaysInput.value = selectedDays.join(',');
    });
  });
}

// 地點：檢查可用地點
function checkAvailableLocations() {
  const singleDateEl   = document.getElementById('singleDate');
  const startDateEl    = document.getElementById('startDate');
  const daysInput      = document.getElementById('selected_days');
  const repeatInput    = document.querySelector('input[name="repeat_interval"]');
  const startTimeEl    = document.getElementById('startTime');
  const endTimeEl      = document.getElementById('endTime');
  const locationSelect = document.getElementById('locationSelect');
  const availabilityStatus = document.getElementById('availabilityStatus');

  if (!locationSelect || !availabilityStatus || !startTimeEl || !endTimeEl) return;

  const singleDate     = singleDateEl ? singleDateEl.value : '';
  const startDate      = startDateEl ? startDateEl.value : '';
  const selectedDays   = daysInput ? daysInput.value : '';
  const repeatInterval = repeatInput ? (repeatInput.value || 1) : 1;
  const startTime      = startTimeEl.value;
  const endTime        = endTimeEl.value;

  if ((!singleDate && (!startDate || !selectedDays)) || !startTime || !endTime) return;

  locationSelect.disabled = true;
  availabilityStatus.innerHTML = '<span class="text-info">檢查地點可用性中...</span>';

  const formData = new FormData();
  if (singleDate) {
    formData.append('date', singleDate);
  } else {
    formData.append('start_date', startDate);
    formData.append('selected_days', selectedDays);
    formData.append('repeat_interval', repeatInterval);
  }
  formData.append('start_time', startTime);
  formData.append('end_time', endTime);

  fetch('check_available_locations.php', {
    method: 'POST',
    body: formData
  })
  .then(r => r.json())
  .then(data => {
    while (locationSelect.options.length > 1) {
      locationSelect.remove(1);
    }

    if (data.availableLocations && data.availableLocations.length > 0) {
      data.availableLocations.forEach(loc => {
        const opt = document.createElement('option');
        opt.value = loc.pla_pace_name;
        opt.textContent = `${loc.pla_pace_name} (容納 ${loc.pla_capacity})`;
        opt.className = 'location-option-available';
        opt.dataset.capacity = loc.pla_capacity;
        opt.dataset.state = 0;
        locationSelect.appendChild(opt);
      });
      availabilityStatus.innerHTML =
        `<span class="text-success">找到 ${data.availableLocations.length} 個可用地點</span>`;
    } else {
      availabilityStatus.innerHTML =
        '<span class="text-danger">目前沒有可用的地點，請調整時間</span>';
    }
  })
  .catch(err => {
    console.error(err);
    availabilityStatus.innerHTML =
      '<span class="text-danger">檢查可用地點時發生錯誤</span>';
  })
  .finally(() => {
    locationSelect.disabled = false;
  });
}

// 設備：重複模式與星期
function setupEquipmentWeeklyRepeat() {
  const modeButtons       = document.querySelectorAll('#equipmentRepeatButtons [data-mode]');
  const singleSection     = document.getElementById('equipment-single-date-section');
  const weeklySection     = document.getElementById('equipment-weekly-repeat-section');
  const selectedDaysInput = document.getElementById('equipment_selected_days');
  const dayButtons        = document.querySelectorAll('#equipmentWeekdayButtons [data-day]');

  if (!modeButtons.length || !singleSection || !weeklySection) return;

  let selectedDays = selectedDaysInput && selectedDaysInput.value
    ? selectedDaysInput.value.split(',')
    : [];

  dayButtons.forEach(btn => {
    const day = btn.getAttribute('data-day');
    if (selectedDays.includes(day)) {
      btn.classList.add('active');
    }
    btn.addEventListener('click', function () {
      if (this.classList.contains('active')) {
        this.classList.remove('active');
        selectedDays = selectedDays.filter(d => d !== day);
      } else {
        this.classList.add('active');
        selectedDays.push(day);
      }
      if (selectedDaysInput) {
        selectedDaysInput.value = selectedDays.join(',');
      }
    });
  });

  modeButtons.forEach(btn => {
    btn.addEventListener('click', function () {
      const mode = this.getAttribute('data-mode');
      modeButtons.forEach(b => b.classList.remove('active'));
      this.classList.add('active');

      const singleDateInput = document.querySelector('#equipmentModal input[name="single_date"]');
      const startDateInput  = document.querySelector('#equipmentModal input[name="start_date"]');
      const repeatInput     = document.querySelector('#equipmentModal input[name="repeat_interval"]');
      const daysHiddenInput = document.querySelector('#equipmentModal input[name="selected_days"]');

      if (mode === 'single') {
        singleSection.style.display = 'block';
        weeklySection.style.display = 'none';
        if (singleDateInput) singleDateInput.required = true;
        if (startDateInput)  startDateInput.required  = false;
        if (repeatInput)     repeatInput.required     = false;
        if (daysHiddenInput) daysHiddenInput.required = false;
      } else {
        singleSection.style.display = 'none';
        weeklySection.style.display = 'block';
        if (singleDateInput) singleDateInput.required = false;
        if (startDateInput)  startDateInput.required  = true;
        if (repeatInput)     repeatInput.required     = true;
        if (daysHiddenInput) daysHiddenInput.required = true;
      }
    });
  });
}

// ============================
// DOMContentLoaded
// ============================
document.addEventListener('DOMContentLoaded', function () {
  // Toast
  <?php if ($toastType): ?>
  (function() {
    const toastEl = document.getElementById('formToast');
    if (toastEl && typeof bootstrap !== 'undefined') {
      const t = new bootstrap.Toast(toastEl);
      t.show();
    }

    <?php if ($toastType === 'error' && strpos($toastMessage, '時間衝突') !== false): ?>
    const locModalEl = document.getElementById('locationModal');
    if (locModalEl && typeof bootstrap !== 'undefined') {
      const m = new bootstrap.Modal(locModalEl);
      m.show();
      setTimeout(checkAvailableLocations, 500);
    }
    <?php endif; ?>
  })();
  <?php endif; ?>

  // 地點可用性事件綁定
  const singleDateEl = document.getElementById('singleDate');
  if (singleDateEl) singleDateEl.addEventListener('change', checkAvailableLocations);
  const startDateEl = document.getElementById('startDate');
  if (startDateEl) startDateEl.addEventListener('change', checkAvailableLocations);
  const daysInput = document.getElementById('selected_days');
  if (daysInput) daysInput.addEventListener('change', checkAvailableLocations);
  const repeatInput = document.querySelector('input[name="repeat_interval"]');
  if (repeatInput) repeatInput.addEventListener('change', checkAvailableLocations);
  const startTimeEl = document.getElementById('startTime');
  if (startTimeEl) startTimeEl.addEventListener('change', checkAvailableLocations);
  const endTimeEl = document.getElementById('endTime');
  if (endTimeEl) endTimeEl.addEventListener('change', checkAvailableLocations);

  // 地點選擇狀態文字
  const locationSelect = document.getElementById('locationSelect');
  if (locationSelect) {
    locationSelect.addEventListener('change', function () {
      const opt = this.options[this.selectedIndex];
      const state = opt.dataset.state;
      const statusEl = document.getElementById('locationStatus');
      if (!statusEl) return;

      if (state === '0') {
        statusEl.innerHTML = '<span class="text-success">此地點目前可借用</span>';
      } else if (state === '1') {
        statusEl.innerHTML = '<span class="text-danger">此地點維修中，無法借用</span>';
      } else if (state === '2') {
        statusEl.innerHTML = '<span class="text-warning">此地點目前使用中，但仍可申請</span>';
      } else {
        statusEl.innerHTML = '';
      }
    });
  }

  // 設備數量提示
  const equipmentSelect = document.getElementById('equipmentSelect');
  if (equipmentSelect) {
    equipmentSelect.addEventListener('change', function () {
      const opt = this.options[this.selectedIndex];
      const available = opt.dataset.quantity || 0;
      const statusEl = document.getElementById('equipmentStatus');
      const hintEl   = document.getElementById('maxQuantityHint');
      const qtyInput = document.getElementById('equipmentQuantity');
      if (statusEl) statusEl.innerHTML = `可用數量：${available}`;
      if (hintEl)   hintEl.innerHTML   = `最多可申請 ${available} 台`;
      if (qtyInput) qtyInput.max       = available;
    });
  }

  // 初始化模式/星期按鈕
  setupRepeatModeToggle();
  setupWeekdayButtons();
  setupEquipmentWeeklyRepeat();

  // 時間驗證：結束時間必須大於開始時間
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function (e) {
      const startTime = form.querySelector('input[name="start_time"]');
      const endTime   = form.querySelector('input[name="end_time"]');
      if (startTime && endTime && startTime.value && endTime.value && startTime.value >= endTime.value) {
        e.preventDefault();
        alert('結束時間必須大於開始時間');
      }
    });
  });

  // 如已有資料，初始檢查可用地點
  checkAvailableLocations();

  // ============================
  // 自動偵測並關閉覆蓋整頁的遮罩層
  // ============================
  (function() {
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const candidates = [];

    document.querySelectorAll('body *').forEach(el => {
      const rect = el.getBoundingClientRect();
      if (
        rect.width  >= vw * 0.9 &&
        rect.height >= vh * 0.9 &&
        window.getComputedStyle(el).pointerEvents !== 'none'
      ) {
        // 排除真正的內容區與側邊欄
        if (!el.closest('#content') && !el.closest('.sidebar')) {
          candidates.push(el);
        }
      }
    });

    candidates.forEach(el => {
      console.log('遮罩疑似元素已關閉：', el.tagName, 'id=', el.id, 'class=', el.className);
      el.style.pointerEvents = 'none';
      el.style.opacity = '0';
      el.style.zIndex = '0';
    });
  })();
});

// 點擊偵測（方便 Debug）
document.addEventListener('click', function(e) {
  const el = document.elementFromPoint(e.clientX, e.clientY);
  console.log('點擊到元素：', el && el.tagName, 'id=', el && el.id, 'class=', el && el.className);
});
</script>
</body>
</html>
