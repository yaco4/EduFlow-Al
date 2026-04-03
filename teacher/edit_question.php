<?php
// 先啟動 session（一定要在任何輸出之前）
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ================= 資料庫連線 =================
require_once 'db_connect.php';

if ($conn->connect_error) {
    die("連線失敗：" . $conn->connect_error);
}

$que_id = isset($_GET['que_id']) ? intval($_GET['que_id']) : 0;
if ($que_id <= 0) {
    die("錯誤：無效的問題ID");
}

// ================= 處理表單送出 =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $que_text = $conn->real_escape_string($_POST['que_text']);
    $que_type = intval($_POST['que_type']);

    $sql = "UPDATE Questions SET que_text='$que_text', que_type=$que_type WHERE que_id=$que_id";
    if ($conn->query($sql) === TRUE) {
        $conn->query("DELETE FROM Options WHERE que_id=$que_id");

        if (!empty($_POST['options']) && is_array($_POST['options'])) {
            foreach ($_POST['options'] as $opt_text) {
                $opt_text = trim($conn->real_escape_string($opt_text));
                if ($opt_text !== '') {
                    $conn->query("INSERT INTO Options (que_id, opt_text) VALUES ($que_id, '$opt_text')");
                }
            }
        }

        echo "<script>alert('修改成功'); window.location.href='teacher_courses_res.php';</script>";
        exit;
    } else {
        echo "更新失敗：" . $conn->error;
    }
} else {
    // ================= 載入問題與選項 =================
    $sql = "SELECT * FROM Questions WHERE que_id=$que_id";
    $result = $conn->query($sql);
    if ($result->num_rows === 0) {
        die("找不到該問題");
    }
    $question = $result->fetch_assoc();

    $options = [];
    if ($question['que_type'] != 2) {
        $res = $conn->query("SELECT * FROM Options WHERE que_id=$que_id ORDER BY opt_id");
        while ($row = $res->fetch_assoc()) {
            $options[] = $row['opt_text'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>編輯問卷問題</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="common.css">
    <link rel="stylesheet" href="teacher_courses_res.css"><!-- 共用同一份樣式 -->

    <style>
       
        #content {
            min-height: 100vh;
            padding: 20px 30px 0 30px;
        }

        .survey-page-title {
            color: #fff;
            font-size: 1.8rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: .5rem;
            margin-bottom: 1.5rem;
        }

        .survey-page-title i {
            font-size: 1.6rem;
        }

        .survey-card-wrapper {
            max-width: 900px;
            margin: 0 auto 40px auto;
        }

        .survey-card {
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 12px 28px rgba(27, 39, 94, 0.20);
            padding: 24px 28px 28px 28px;
        }

        .survey-card h4 {
            font-weight: 600;
            margin-bottom: 20px;
        }

        .option-input {
            display: flex;
            gap: 10px;
            margin-bottom: 8px;
        }
        .option-input input[type="text"] {
            flex-grow: 1;
        }

        .btn-add-option {
            background: #7c83ff;
            border-color: #7c83ff;
        }

        .btn-add-option:hover {
            background: #5f63f2;
            border-color: #5f63f2;
        }

        .btn-save {
            background: #28a745;
            border-color: #28a745;
        }

        .btn-save:hover {
            background: #218838;
            border-color: #1e7e34;
        }

        .btn-cancel-link {
            margin-left: 12px;
            text-decoration: none;
            color: #fff;
        }

        .btn-cancel-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            #content {
                padding: 15px 15px 0 15px;
            }
            .survey-card-wrapper {
                margin-bottom: 20px;
            }
            .survey-card {
                padding: 18px 16px 20px 16px;
            }
        }
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div id="content">
    <?php include 'navbar.php'; ?>

    <div class="survey-card-wrapper">
        <div class="survey-page-title">
            <i class="fa-solid fa-clipboard-question"></i>
            <span>課程問卷 - 編輯問題 (ID: <?= htmlspecialchars($que_id) ?>)</span>
        </div>

        <div class="survey-card">
            <h4 class="mb-3">編輯問題內容</h4>

            <form method="post" action="">
                <div class="mb-3">
                    <label class="form-label">問題文字：</label>
                    <input type="text" name="que_text"
                           class="form-control"
                           value="<?= htmlspecialchars($question['que_text']) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">問題類型：</label>
                    <select name="que_type" id="que_type" class="form-select" onchange="toggleOptions()" required>
                        <option value="0" <?= $question['que_type']==0?'selected':'' ?>>單選</option>
                        <option value="1" <?= $question['que_type']==1?'selected':'' ?>>複選</option>
                        <option value="2" <?= $question['que_type']==2?'selected':'' ?>>填空</option>
                    </select>
                </div>

                <div id="options_section" class="mb-3">
                    <label class="form-label">選項：</label>
                    <div id="options_container">
                        <?php
                        if (!empty($options)) {
                            foreach ($options as $opt) {
                                echo '<div class="option-input">
                                        <input type="text" class="form-control" name="options[]" value="'.htmlspecialchars($opt).'">
                                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeOption(this)">刪除</button>
                                      </div>';
                            }
                        } else {
                            echo '<div class="option-input">
                                    <input type="text" class="form-control" name="options[]" value="">
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeOption(this)">刪除</button>
                                  </div>';
                        }
                        ?>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary btn-add-option mt-2" onclick="addOption()">
                        <i class="fa-solid fa-plus me-1"></i>新增選項
                    </button>
                    <div class="form-text mt-1">填空題無需輸入選項。</div>
                </div>

                <div class="mt-4 d-flex align-items-center">
                    <button type="submit" class="btn btn-success btn-save">
                        <i class="fa-solid fa-floppy-disk me-1"></i>更新
                    </button>
                    <a href="teacher_courses_res.php" class="btn btn-secondary ms-2">
                        返回問卷列表
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php include 'footer.php'; ?>
</div>

<script>
function toggleOptions() {
    const type = document.getElementById('que_type').value;
    const opts = document.getElementById('options_section');
    if (type === '2') {
        opts.style.display = 'none';
    } else {
        opts.style.display = 'block';
    }
}

function addOption() {
    const container = document.getElementById('options_container');
    const div = document.createElement('div');
    div.className = 'option-input';
    div.innerHTML = `
        <input type="text" class="form-control" name="options[]" value="">
        <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeOption(this)">刪除</button>
    `;
    container.appendChild(div);
}

function removeOption(button) {
    button.parentElement.remove();
}

// 初始化顯示狀態
toggleOptions();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $conn->close(); ?>
