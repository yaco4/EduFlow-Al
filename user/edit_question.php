<?php
require_once __DIR__ . '/db_connect.php';

$que_id = isset($_GET['que_id']) ? intval($_GET['que_id']) : 0;
if ($que_id <= 0) {
    die("錯誤：無效的問題ID");
}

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
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background-color: #f9f9f9;
        }
        form {
            background-color: #fff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            width: 600px;
        }
        label {
            display: block;
            margin-bottom: 10px;
        }
        input[type="text"], select {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            margin-bottom: 20px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }
        .option-input {
            display: flex;
            gap: 10px;
            margin-bottom: 8px;
        }
        .option-input input[type="text"] {
            flex-grow: 1;
        }
        .option-input button {
            padding: 6px 10px;
        }
        button[type="submit"] {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
        }
        a {
            margin-left: 15px;
            color: #007bff;
            text-decoration: none;
        }
    </style>
</head>
<body>

<h2>編輯問題 (ID: <?= htmlspecialchars($que_id) ?>)</h2>

<form method="post" action="">
    <label>問題文字：<br>
        <input type="text" name="que_text" value="<?= htmlspecialchars($question['que_text']) ?>" required>
    </label>

    <label>問題類型：
        <select name="que_type" id="que_type" onchange="toggleOptions()" required>
            <option value="0" <?= $question['que_type']==0?'selected':'' ?>>單選</option>
            <option value="1" <?= $question['que_type']==1?'selected':'' ?>>複選</option>
            <option value="2" <?= $question['que_type']==2?'selected':'' ?>>填空</option>
        </select>
    </label>

    <div id="options_section">
        <label>選項：</label>
        <div id="options_container">
            <?php
            if (!empty($options)) {
                foreach ($options as $opt) {
                    echo '<div class="option-input">
                            <input type="text" name="options[]" value="'.htmlspecialchars($opt).'">
                            <button type="button" onclick="removeOption(this)">刪除</button>
                          </div>';
                }
            } else {
                echo '<div class="option-input">
                        <input type="text" name="options[]" value="">
                        <button type="button" onclick="removeOption(this)">刪除</button>
                      </div>';
            }
            ?>
        </div>
        <button type="button" onclick="addOption()">新增選項</button>
        <br>
        <small>填空題無需輸入選項</small>
    </div>

    <br>
    <button type="submit">更新</button>
    <a href="teacher_courses_res.php">取消</a>
</form>

<script>
function toggleOptions() {
    const type = document.getElementById('que_type').value;
    const opts = document.getElementById('options_section');
    if (type == '2') {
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
        <input type="text" name="options[]" value="">
        <button type="button" onclick="removeOption(this)">刪除</button>
    `;
    container.appendChild(div);
}

function removeOption(button) {
    button.parentElement.remove();
}

toggleOptions(); // 初始化顯示/隱藏
</script>

</body>
</html>
