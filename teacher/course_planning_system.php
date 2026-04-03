<?php
// 資料庫連接
require_once 'db_connect.php';

// 啟動 session
session_start();

// 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = isset($_POST['form_action']) ? $_POST['form_action'] : '';
    $course_id   = isset($_POST['course_id']) ? intval($_POST['course_id']) : 0;
    $features    = isset($_POST['features']) ? $conn->real_escape_string($_POST['features']) : '';
    $total_weeks = isset($_POST['total_weeks']) ? intval($_POST['total_weeks']) : 0;

    if ($course_id > 0) {
        // 新增操作
        if ($action === 'add') {
            // 檢查是否已有規劃
            $check_sql = "SELECT id FROM course_plans WHERE course_id = $course_id";
            $result    = $conn->query($check_sql);

            if ($result && $result->num_rows > 0) {
                $_SESSION['error_message'] = "此課程已有規劃，請使用編輯功能";
            } else {
                // 檢查所有週內容是否都已填寫
                $all_weeks_filled = true;
                for ($i = 1; $i <= $total_weeks; $i++) {
                    if (empty($_POST["week$i"])) {
                        $all_weeks_filled = false;
                        break;
                    }
                }

                if (!$all_weeks_filled) {
                    $_SESSION['error_message'] = "請填寫所有週的授課內容";
                    header("Location: course_planning_system.php");
                    exit();
                }

                $sql = "INSERT INTO course_plans (course_id, features, total_weeks) 
                        VALUES ($course_id, '$features', $total_weeks)";
                if ($conn->query($sql)) {
                    $plan_id = $conn->insert_id;

                    // 保存每週內容
                    for ($i = 1; $i <= $total_weeks; $i++) {
                        $week_content = isset($_POST["week$i"]) ? $conn->real_escape_string($_POST["week$i"]) : '';

                        if (!empty($week_content)) {
                            $week_sql = "INSERT INTO weekly_plans (plan_id, week_number, content) 
                                         VALUES ($plan_id, $i, '$week_content')";
                            $conn->query($week_sql);
                        }
                    }

                    // 處理圖片上傳
                    if (!empty($_FILES['images']['name'][0])) {
                        $upload_dir = 'uploads/course_images/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }

                        foreach ($_FILES['images']['name'] as $key => $name) {
                            if ($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                                $tmp_name    = $_FILES['images']['tmp_name'][$key];
                                $ext         = pathinfo($name, PATHINFO_EXTENSION);
                                $new_name    = uniqid() . '.' . $ext;
                                $upload_path = $upload_dir . $new_name;

                                if (move_uploaded_file($tmp_name, $upload_path)) {
                                    $caption = isset($_POST['image_captions'][$key]) ? $conn->real_escape_string($_POST['image_captions'][$key]) : '';
                                    $img_sql = "INSERT INTO course_images (course_id, image_path, caption) 
                                                VALUES ($course_id, '$upload_path', '$caption')";
                                    $conn->query($img_sql);
                                }
                            }
                        }
                    }

                    $_SESSION['success_message'] = "課程規劃已成功新增！";
                    header("Location: course_planning_system.php");
                    exit();
                } else {
                    $_SESSION['error_message'] = "新增失敗: " . $conn->error;
                }
            }
        }
        // 編輯操作
        elseif ($action === 'edit') {
            // 檢查所有週內容是否都已填寫
            $all_weeks_filled = true;
            for ($i = 1; $i <= $total_weeks; $i++) {
                if (empty($_POST["week$i"])) {
                    $all_weeks_filled = false;
                    break;
                }
            }

            if (!$all_weeks_filled) {
                $_SESSION['error_message'] = "請填寫所有週的授課內容";
                header("Location: course_planning_system.php");
                exit();
            }

            // 獲取現有的規劃ID
            $check_sql = "SELECT id FROM course_plans WHERE course_id = $course_id";
            $result    = $conn->query($check_sql);

            if ($result && $result->num_rows > 0) {
                $plan_id = $result->fetch_assoc()['id'];

                // 更新課程特色和總週數
                $sql = "UPDATE course_plans 
                        SET features = '$features', total_weeks = $total_weeks 
                        WHERE course_id = $course_id";
                if ($conn->query($sql)) {

                    // 先全部設為非活躍
                    $mark_inactive_sql = "UPDATE weekly_plans SET is_active = 0 WHERE plan_id = $plan_id";
                    $conn->query($mark_inactive_sql);

                    // 更新或插入每週內容
                    for ($i = 1; $i <= $total_weeks; $i++) {
                        $week_content = isset($_POST["week$i"]) ? $conn->real_escape_string($_POST["week$i"]) : '';

                        if (!empty($week_content)) {
                            // 檢查是否已有該週內容
                            $check_week_sql = "SELECT id FROM weekly_plans 
                                               WHERE plan_id = $plan_id AND week_number = $i";
                            $week_result    = $conn->query($check_week_sql);

                            if ($week_result && $week_result->num_rows > 0) {
                                $week_id  = $week_result->fetch_assoc()['id'];
                                $week_sql = "UPDATE weekly_plans 
                                             SET content = '$week_content', is_active = 1 
                                             WHERE id = $week_id";
                            } else {
                                $week_sql = "INSERT INTO weekly_plans (plan_id, week_number, content, is_active) 
                                             VALUES ($plan_id, $i, '$week_content', 1)";
                            }

                            if (!$conn->query($week_sql)) {
                                $_SESSION['error_message'] = "更新第 $i 週內容失敗: " . $conn->error;
                                header("Location: course_planning_system.php");
                                exit();
                            }
                        }
                    }

                    // 將超過新週數的內容標記為非活躍
                    $mark_inactive_sql = "UPDATE weekly_plans 
                                          SET is_active = 0 
                                          WHERE plan_id = $plan_id AND week_number > $total_weeks";
                    $conn->query($mark_inactive_sql);

                    // 處理圖片上傳（與新增操作相同）
                    if (!empty($_FILES['images']['name'][0])) {
                        $upload_dir = 'uploads/course_images/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }

                        foreach ($_FILES['images']['name'] as $key => $name) {
                            if ($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                                $tmp_name    = $_FILES['images']['tmp_name'][$key];
                                $ext         = pathinfo($name, PATHINFO_EXTENSION);
                                $new_name    = uniqid() . '.' . $ext;
                                $upload_path = $upload_dir . $new_name;

                                if (move_uploaded_file($tmp_name, $upload_path)) {
                                    $caption = isset($_POST['image_captions'][$key]) ? $conn->real_escape_string($_POST['image_captions'][$key]) : '';
                                    $img_sql = "INSERT INTO course_images (course_id, image_path, caption) 
                                                VALUES ($course_id, '$upload_path', '$caption')";
                                    $conn->query($img_sql);
                                }
                            }
                        }
                    }

                    $_SESSION['success_message'] = "課程規劃已成功更新！";
                    header("Location: course_planning_system.php");
                    exit();
                } else {
                    $_SESSION['error_message'] = "更新失敗: " . $conn->error;
                }
            } else {
                $_SESSION['error_message'] = "找不到該課程的規劃記錄";
            }
        }
    }
}

// ===================== 資料讀取區 ===================== //

// 獲取老師的課程列表（改用 course_time 反查）
$teacher_id = isset($_SESSION['teacher_id']) ? (int)$_SESSION['teacher_id'] : 0;
$courses    = [];

if ($teacher_id > 0) {
    $sql = "
        SELECT 
            c.cour_id, 
            c.cour_name
        FROM course AS c
        INNER JOIN course_time AS ct 
            ON ct.cour_id = c.cour_id
        WHERE 
            ct.tea_id = $teacher_id
            AND c.cour_state = 0   -- 只抓開課中課程
        GROUP BY 
            c.cour_id, c.cour_name
        ORDER BY 
            c.cour_name
    ";

    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $courses[] = $row;
        }
    }
}

// 獲取選定課程的規劃數據
$selected_course_id = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;
$plan_data          = null;
$course_images      = [];

if ($selected_course_id > 0) {
    // 獲取課程規劃基本信息
    $sql    = "SELECT id, features, total_weeks FROM course_plans WHERE course_id = $selected_course_id";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $plan        = $result->fetch_assoc();
        $plan_id     = $plan['id'];
        $total_weeks = $plan['total_weeks'];

        // 獲取每週內容
        $weekly_sql    = "SELECT week_number, content FROM weekly_plans 
                          WHERE plan_id = $plan_id AND is_active = 1 
                          ORDER BY week_number";
        $weekly_result = $conn->query($weekly_sql);

        $plan_data = [
            'features'    => $plan['features'],
            'total_weeks' => $total_weeks
        ];

        if ($weekly_result) {
            while ($row = $weekly_result->fetch_assoc()) {
                $plan_data['week' . $row['week_number']] = $row['content'];
            }
        }

        // 獲取課程圖片
        $images_sql    = "SELECT image_path, caption FROM course_images WHERE course_id = $selected_course_id";
        $images_result = $conn->query($images_sql);
        if ($images_result && $images_result->num_rows > 0) {
            while ($row = $images_result->fetch_assoc()) {
                $course_images[] = $row;
            }
        }
    }
}

// 獲取已規劃課程的ID與特色（一次抓好，避免在迴圈中重開連線）
$planned_courses  = [];
$planned_features = [];

if (!empty($courses)) {
    $course_ids = array_column($courses, 'cour_id');
    $ids        = implode(',', array_map('intval', $course_ids));

    $planned_sql    = "SELECT course_id, features FROM course_plans WHERE course_id IN ($ids)";
    $planned_result = $conn->query($planned_sql);

    if ($planned_result) {
        while ($row = $planned_result->fetch_assoc()) {
            $cid                    = (int)$row['course_id'];
            $planned_courses[]      = $cid;
            $planned_features[$cid] = $row['features'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>老師後台 - 課程簡介</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="teacher.css">
    <link rel="stylesheet" href="common.css">
    <style>
        .table-responsive {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .action-buttons .btn {
            margin-right: 5px;
        }

        .week-plan-item {
            margin-bottom: 15px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
        }

        .week-plan-item h5 {
            color: #3498db;
        }

        .course-name-display {
            padding: 0.375rem 0.75rem;
            font-size: 1rem;
            line-height: 1.5;
            color: #212529;
            background-color: #f8f9fa;
            border-radius: 0.25rem;
        }

        .week-plans-form {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }

        .form-required:after {
            content: " *";
            color: red;
        }

        .required-field {
            border-left: 3px solid #dc3545;
        }

        .is-invalid {
            border-color: #dc3545;
            padding-right: calc(1.5em + 0.75rem);
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right calc(0.375em + 0.1875rem) center;
            background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
        }

        .is-invalid:focus {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
        }

        .image-preview {
            max-width: 100%;
            height: auto;
            margin-bottom: 10px;
        }

        .image-thumbnail {
            max-width: 150px;
            max-height: 150px;
            margin-right: 10px;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div id="content">
    <?php include 'navbar.php'; ?>

    <div class="container-fluid mt-4">
        <h2 class="mb-4">📖課程簡介</h2>

        <!-- 顯示成功或錯誤訊息 -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
        <?php endif; ?>

        <!-- 操作按鈕 -->
        <div class="d-flex justify-content-between mb-4">
            <button class="btn btn-primary" onclick="prepareAddForm()">
                <i class="fa-solid fa-plus me-2"></i>新增課程規劃
            </button>
        </div>

        <!-- 課程列表表格 -->
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                <tr>
                    <th width="10%">課程ID</th>
                    <th width="30%">課程名稱</th>
                    <th width="40%">課程特色</th>
                    <th width="20%">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php
                // 只顯示已規劃的課程
                foreach ($courses as $course):
                    if (in_array($course['cour_id'], $planned_courses)):
                        $cid      = (int)$course['cour_id'];
                        $features = $planned_features[$cid] ?? '';
                        ?>
                        <tr>
                            <td><?php echo $course['cour_id']; ?></td>
                            <td><?php echo htmlspecialchars($course['cour_name']); ?></td>
                            <td>
                                <?php if (!empty($features)): ?>
                                    <?php
                                    $short = mb_substr($features, 0, 100, 'UTF-8');
                                    $more  = (mb_strlen($features, 'UTF-8') > 100) ? '...' : '';
                                    echo nl2br(htmlspecialchars($short . $more));
                                    ?>
                                <?php else: ?>
                                    <span class="text-muted">尚未填寫課程特色</span>
                                <?php endif; ?>
                            </td>
                            <td class="action-buttons">
                                <button class="btn btn-sm btn-primary"
                                        onclick="loadCourseData(<?php echo $course['cour_id']; ?>)">
                                    <i class="fa-solid fa-pen-to-square"></i> 編輯
                                </button>
                                <button class="btn btn-sm btn-danger"
                                        onclick="confirmDelete(<?php echo $course['cour_id']; ?>)">
                                    <i class="fa-solid fa-trash"></i> 刪除
                                </button>
                                <a href="?course_id=<?php echo $course['cour_id']; ?>&view=1"
                                   class="btn btn-sm btn-success">
                                    <i class="fa-solid fa-eye"></i> 查看
                                </a>
                            </td>
                        </tr>
                    <?php
                    endif;
                endforeach;
                ?>
                </tbody>
            </table>
        </div>

        <!-- 查看詳細內容 -->
        <?php if ($selected_course_id > 0 && isset($_GET['view']) && $plan_data): ?>
            <div class="card mt-4">
                <div class="card-header bg-primary text-white">
                    <?php
                    $idx = array_search($selected_course_id, array_column($courses, 'cour_id'));
                    $name = ($idx !== false) ? $courses[$idx]['cour_name'] : '';
                    ?>
                    <h4 class="mb-0"><?php echo htmlspecialchars($name); ?></h4>
                </div>
                <div class="card-body">
                    <h5>課程特色</h5>
                    <div class="mb-4 p-3 bg-light rounded">
                        <?php echo isset($plan_data['features']) ? nl2br(htmlspecialchars($plan_data['features'])) : '尚未填寫課程特色'; ?>
                    </div>

                    <!-- 顯示課程圖片 -->
                    <?php if (!empty($course_images)): ?>
                        <h5>課程圖片</h5>
                        <div class="mb-4">
                            <?php foreach ($course_images as $image): ?>
                                <div class="d-inline-block me-3 mb-3">
                                    <img src="<?php echo htmlspecialchars($image['image_path']); ?>"
                                         class="image-thumbnail" alt="課程圖片">
                                    <?php if (!empty($image['caption'])): ?>
                                        <div class="text-center small"><?php echo htmlspecialchars($image['caption']); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <h5>每週授課內容</h5>
                    <div class="week-plans-container">
                        <?php if (isset($plan_data['total_weeks'])): ?>
                            <?php for ($i = 1; $i <= $plan_data['total_weeks']; $i++): ?>
                                <?php if (isset($plan_data["week$i"]) && !empty($plan_data["week$i"])): ?>
                                    <div class="week-plan-item">
                                        <h5>第 <?php echo $i; ?> 週</h5>
                                        <p><?php echo nl2br(htmlspecialchars($plan_data["week$i"])); ?></p>
                                    </div>
                                <?php endif; ?>
                            <?php endfor; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 新增課程規劃模態框 -->
    <div class="modal fade" id="addCoursePlanModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">新增課程規劃</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="addCoursePlanForm" method="post" action="" enctype="multipart/form-data">
                    <input type="hidden" name="form_action" value="add">
                    <div class="modal-body">
                        <input type="hidden" name="course_id" id="addCourseId" value="">

                        <div class="mb-3">
                            <label class="form-label form-required">課程名稱</label>
                            <select class="form-select required-field" id="addCourseSelect" required>
                                <option value="">請選擇課程</option>
                                <?php foreach ($courses as $course):
                                    if (!in_array($course['cour_id'], $planned_courses)): ?>
                                        <option value="<?php echo $course['cour_id']; ?>">
                                            <?php echo htmlspecialchars($course['cour_name']); ?>
                                        </option>
                                    <?php endif;
                                endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="addFeatures" class="form-label form-required">課程特色</label>
                            <textarea class="form-control required-field" id="addFeatures" name="features" rows="5" required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">課程圖片</label>
                            <input type="file" class="form-control" name="images[]" multiple accept="image/*">
                            <small class="text-muted">可上傳多張圖片</small>
                            <div id="addImagePreviewContainer" class="mt-2"></div>
                        </div>

                        <div class="mb-3">
                            <label for="addTotalWeeks" class="form-label form-required">課程週數</label>
                            <input type="number" class="form-control required-field" id="addTotalWeeks" name="total_weeks" min="1" max="52" required>
                        </div>

                        <h5 class="mt-4">每週授課內容 <small class="text-danger">(請填寫所有週內容)</small></h5>
                        <div class="week-plans-form" id="addWeeklyPlansContainer">
                            <!-- 動態生成的週數輸入框將放在這裡 -->
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-primary">確認新增</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- 編輯課程規劃模態框 -->
    <div class="modal fade" id="editCoursePlanModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">編輯課程規劃</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editCoursePlanForm" method="post" action="" enctype="multipart/form-data">
                    <input type="hidden" name="form_action" value="edit">
                    <input type="hidden" id="editCourseId" name="course_id" value="">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">課程名稱</label>
                            <div id="editCourseNameDisplay" class="course-name-display"></div>
                        </div>

                        <div class="mb-3">
                            <label for="editFeatures" class="form-label form-required">課程特色</label>
                            <textarea class="form-control required-field" id="editFeatures" name="features" rows="5" required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">課程圖片</label>
                            <input type="file" class="form-control" name="images[]" multiple accept="image/*">
                            <small class="text-muted">可上傳多張圖片</small>
                            <div id="editImagePreviewContainer" class="mt-2">
                                <!-- 現有圖片預覽將放在這裡 -->
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="editTotalWeeks" class="form-label form-required">課程週數</label>
                            <input type="number" class="form-control required-field" id="editTotalWeeks" name="total_weeks" min="1" max="52" required>
                        </div>

                        <h5 class="mt-4">每週授課內容 <small class="text-danger">(請填寫所有週內容)</small></h5>
                        <div class="week-plans-form" id="editWeeklyPlansContainer">
                            <!-- 動態生成的週數輸入框將放在這裡 -->
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-primary">確認更新</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // 新增表單處理
    document.getElementById('addCourseSelect').addEventListener('change', function() {
        document.getElementById('addCourseId').value = this.value;
    });

    // 動態生成週數輸入框 - 新增表單
    document.getElementById('addTotalWeeks').addEventListener('change', function() {
        const totalWeeks = parseInt(this.value);
        const container = document.getElementById('addWeeklyPlansContainer');
        container.innerHTML = '';

        if (totalWeeks > 0) {
            for (let i = 1; i <= totalWeeks; i++) {
                const div = document.createElement('div');
                div.className = 'mb-3';
                div.innerHTML = `
                    <label for="addWeek${i}" class="form-label">第 ${i} 週</label>
                    <textarea class="form-control week-content" id="addWeek${i}" name="week${i}" rows="3"></textarea>
                `;
                container.appendChild(div);
            }
        }
    });

    // 動態生成週數輸入框 - 編輯表單
    document.getElementById('editTotalWeeks').addEventListener('change', function() {
        const totalWeeks = parseInt(this.value);
        const container = document.getElementById('editWeeklyPlansContainer');
        container.innerHTML = '';

        if (totalWeeks > 0) {
            for (let i = 1; i <= totalWeeks; i++) {
                const div = document.createElement('div');
                div.className = 'mb-3';
                div.innerHTML = `
                    <label for="editWeek${i}" class="form-label">第 ${i} 週</label>
                    <textarea class="form-control week-content" id="editWeek${i}" name="week${i}" rows="3"></textarea>
                `;
                container.appendChild(div);
            }

            // 重新載入不超過新週數的內容
            const courseId = document.getElementById('editCourseId').value;
            if (courseId) {
                fetch(`get_course_data.php?course_id=${courseId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            for (let i = 1; i <= totalWeeks; i++) {
                                const weekContent = document.getElementById(`editWeek${i}`);
                                if (weekContent && data[`week${i}`]) {
                                    weekContent.value = data[`week${i}`];
                                }
                            }
                        }
                    });
            }
        }
    });

    // 圖片預覽功能 - 新增表單
    document.querySelector('#addCoursePlanForm input[name="images[]"]').addEventListener('change', function(e) {
        const previewContainer = document.getElementById('addImagePreviewContainer');
        previewContainer.innerHTML = '';

        for (let i = 0; i < this.files.length; i++) {
            const file = this.files[i];
            if (file.type.match('image.*')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const previewDiv = document.createElement('div');
                    previewDiv.className = 'd-inline-block me-2 mb-2';
                    previewDiv.innerHTML = `
                        <img src="${e.target.result}" class="img-thumbnail" style="height: 100px;">
                        <input type="text" class="form-control mt-1" name="image_captions[]" placeholder="圖片說明">
                    `;
                    previewContainer.appendChild(previewDiv);
                }
                reader.readAsDataURL(file);
            }
        }
    });

    // 圖片預覽功能 - 編輯表單
    document.querySelector('#editCoursePlanForm input[name="images[]"]').addEventListener('change', function(e) {
        const previewContainer = document.getElementById('editImagePreviewContainer');
        const existingPreviews = previewContainer.innerHTML;
        previewContainer.innerHTML = existingPreviews;

        for (let i = 0; i < this.files.length; i++) {
            const file = this.files[i];
            if (file.type.match('image.*')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const previewDiv = document.createElement('div');
                    previewDiv.className = 'd-inline-block me-2 mb-2';
                    previewDiv.innerHTML = `
                        <img src="${e.target.result}" class="img-thumbnail" style="height: 100px;">
                        <input type="text" class="form-control mt-1" name="image_captions[]" placeholder="圖片說明">
                    `;
                    previewContainer.appendChild(previewDiv);
                }
                reader.readAsDataURL(file);
            }
        }
    });

    // 確認刪除
    function confirmDelete(courseId) {
        if (confirm('確定要刪除此課程的規劃嗎？此操作無法復原！')) {
            deleteCoursePlan(courseId);
        }
    }

    // 刪除課程規劃
    function deleteCoursePlan(courseId) {
        fetch('delete_course_plan.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `course_id=${courseId}`
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error('刪除失敗，狀態碼: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    alert('課程規劃已成功刪除！');
                    window.location.href = "course_planning_system.php";
                } else {
                    alert('刪除失敗: ' + (data.message || '未知錯誤'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('刪除課程規劃時發生錯誤: ' + error.message);
            });
    }

    // 載入課程數據到編輯模態框
    function loadCourseData(courseId) {
        // 設置課程ID
        document.getElementById('editCourseId').value = courseId;

        // 顯示課程名稱
        <?php foreach ($courses as $course): ?>
        if (<?php echo $course['cour_id']; ?> == courseId) {
            document.getElementById('editCourseNameDisplay').textContent = '<?php echo htmlspecialchars($course['cour_name']); ?>';
        }
        <?php endforeach; ?>

        // 使用AJAX獲取課程數據
        fetch(`get_course_data.php?course_id=${courseId}`)
            .then(response => {
                if (!response.ok) {
                    throw new Error('獲取數據失敗，狀態碼: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // 設置基本資訊
                    document.getElementById('editFeatures').value = data.features || '';

                    // 先設置總週數為當前資料庫中的值
                    const originalTotalWeeks = data.total_weeks || 0;
                    document.getElementById('editTotalWeeks').value = originalTotalWeeks;

                    // 生成週數輸入框
                    const container = document.getElementById('editWeeklyPlansContainer');
                    container.innerHTML = '';

                    // 找出最大的週數（因為可能有非活躍的週數）
                    let maxWeek = originalTotalWeeks;
                    for (let key in data) {
                        if (key.startsWith('week')) {
                            const weekNum = parseInt(key.replace('week', ''));
                            if (weekNum > maxWeek) {
                                maxWeek = weekNum;
                            }
                        }
                    }

                    // 生成所有週數的輸入框
                    for (let i = 1; i <= maxWeek; i++) {
                        const div = document.createElement('div');
                        div.className = 'mb-3';
                        div.innerHTML = `
                            <label for="editWeek${i}" class="form-label">第 ${i} 週</label>
                            <textarea class="form-control week-content" id="editWeek${i}" name="week${i}" rows="3">${data[`week${i}`] || ''}</textarea>
                        `;
                        container.appendChild(div);
                    }

                    // 更新總週數輸入框的值為最大週數
                    document.getElementById('editTotalWeeks').value = maxWeek;

                    // 顯示現有圖片（如果有）
                    const previewContainer = document.getElementById('editImagePreviewContainer');
                    previewContainer.innerHTML = '';

                    if (data.images && data.images.length > 0) {
                        data.images.forEach(image => {
                            const previewDiv = document.createElement('div');
                            previewDiv.className = 'd-inline-block me-2 mb-2';
                            previewDiv.innerHTML = `
                                <img src="${image.image_path}" class="img-thumbnail" style="height: 100px;">
                                <div class="text-center small">${image.caption || ''}</div>
                            `;
                            previewContainer.appendChild(previewDiv);
                        });
                    }

                    // 顯示編輯模態框
                    var editModal = new bootstrap.Modal(document.getElementById('editCoursePlanModal'));
                    editModal.show();
                } else {
                    alert('獲取課程數據失敗: ' + (data.message || '未知錯誤'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('獲取課程數據時發生錯誤: ' + error.message);
            });
    }

    // 準備新增表單
    function prepareAddForm() {
        document.getElementById('addCourseSelect').value = '';
        document.getElementById('addCourseId').value = '';
        document.getElementById('addFeatures').value = '';
        document.getElementById('addTotalWeeks').value = '';
        document.getElementById('addWeeklyPlansContainer').innerHTML = '';
        document.getElementById('addImagePreviewContainer').innerHTML = '';

        // 顯示新增模態框
        var addModal = new bootstrap.Modal(document.getElementById('addCoursePlanModal'));
        addModal.show();
    }

    // 檢查所有週內容是否都已填寫
    function allWeeksFilled(formId) {
        const form       = document.getElementById(formId);
        const totalWeeks = parseInt(form.querySelector(`#${formId === 'addCoursePlanForm' ? 'add' : 'edit'}TotalWeeks`).value);

        for (let i = 1; i <= totalWeeks; i++) {
            const weekContent = form.querySelector(`#${formId === 'addCoursePlanForm' ? 'add' : 'edit'}Week${i}`);
            if (!weekContent || !weekContent.value.trim()) {
                if (weekContent) weekContent.classList.add('is-invalid');
                return false;
            }
            if (weekContent) weekContent.classList.remove('is-invalid');
        }
        return true;
    }

    // 表單提交處理 - 新增
    document.getElementById('addCoursePlanForm').addEventListener('submit', function(e) {
        const courseId   = document.getElementById('addCourseId').value;
        const features   = document.getElementById('addFeatures').value;
        const totalWeeks = document.getElementById('addTotalWeeks').value;

        if (!courseId) {
            alert('請選擇課程');
            e.preventDefault();
            return;
        }

        if (!features) {
            alert('請填寫課程特色');
            e.preventDefault();
            return;
        }

        if (!totalWeeks || totalWeeks < 1) {
            alert('請輸入有效的課程週數');
            e.preventDefault();
            return;
        }

        if (!allWeeksFilled('addCoursePlanForm')) {
            alert('請填寫所有週的授課內容');
            e.preventDefault();
            return;
        }
    });

    // 表單提交處理 - 編輯
    document.getElementById('editCoursePlanForm').addEventListener('submit', function(e) {
        const features   = document.getElementById('editFeatures').value;
        const totalWeeks = document.getElementById('editTotalWeeks').value;

        if (!features) {
            alert('請填寫課程特色');
            e.preventDefault();
            return;
        }

        if (!totalWeeks || totalWeeks < 1) {
            alert('請輸入有效的課程週數');
            e.preventDefault();
            return;
        }

        if (!allWeeksFilled('editCoursePlanForm')) {
            alert('請填寫所有週的授課內容');
            e.preventDefault();
            return;
        }
    });

    // 為必填字段添加視覺提示
    document.querySelectorAll('[required]').forEach(element => {
        element.classList.add('required-field');
    });
</script>
</body>
</html>
<?php
// 最後關閉連線（如果需要）
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
