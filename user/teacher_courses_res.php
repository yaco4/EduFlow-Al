<?php
require_once __DIR__ . '/db_connect.php';

$keyword = isset($_GET['keyword']) ? $_GET['keyword'] : '';

$where = '';
if ($keyword !== '') {
    // 用LIKE模糊搜尋課程名稱或問題
    $keyword_esc = $conn->real_escape_string($keyword);
    $where = "WHERE c.cour_name LIKE '%$keyword_esc%' OR q.que_text LIKE '%$keyword_esc%'";
}

// 改成不限定課程ID，取全部課程的問卷
$sql = "
SELECT 
    s.cour_id,
    c.cour_name,
    q.que_id,
    q.que_text,
    q.que_type,
    o.opt_id,
    o.opt_text
FROM 
    Surveys s
JOIN 
    course c ON s.cour_id = c.cour_id
JOIN 
    Questions q ON s.sur_id = q.sur_id
LEFT JOIN 
    Options o ON q.que_id = o.que_id
$where
ORDER BY s.cour_id, q.que_id, o.opt_id
";

$result = $conn->query($sql);
if (!$result) {
    die("查詢失敗：" . $conn->error);
}

// 建立一個結構來先整理資料，方便呈現
$data = [];
while ($row = $result->fetch_assoc()) {
    $course_id = $row['cour_id'];
    $course_name = $row['cour_name'];
    $que_id = $row['que_id'];
    $opt_text = $row['opt_text'];

    if (!isset($data[$course_id])) {
        $data[$course_id] = [
            'course_name' => $course_name,
            'questions' => []
        ];
    }

    // 為避免重複加入相同問題
    if (!isset($data[$course_id]['questions'][$que_id])) {
        $data[$course_id]['questions'][$que_id] = [
            'que_id' => $que_id,
            'que_text' => $row['que_text'],
            'que_type' => $row['que_type'],
            'options' => []
        ];
    }

    // 避免重複加入同一選項（選項表有重複資料時會導致畫面混亂）
    if ($opt_text !== null && !in_array($opt_text, $data[$course_id]['questions'][$que_id]['options'])) {
        $data[$course_id]['questions'][$que_id]['options'][] = $opt_text;
    }
}
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>全部問卷結果</title>
    <style>
        body {
            font-family: 'Microsoft JhengHei', sans-serif;
            background-color: #f8f9fa;
            padding: 30px;
            color: #333;
        }
        h2 {
            color: #007bff;
            text-align: center;
            margin-bottom: 40px;
        }
        h3 {
            color: #0056b3;
            margin-top: 40px;
            border-bottom: 2px solid #007bff;
            padding-bottom: 5px;
        }
        table {
            border-collapse: collapse;
            width: 100%;
            background-color: #fff;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            margin-bottom: 40px;
        }
        th, td {
            padding: 12px;
            border: 1px solid #ddd;
            vertical-align: top;
        }
        th {
            background-color: #007bff;
            color: white;
        }
        td ul {
            list-style-type: disc;
            padding-left: 20px;
            margin: 0;
        }
        td li {
            margin-bottom: 5px;
            word-break: break-word; /* 保證長字也能換行 */
        }
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
    </style>
</head>
<body>

<h2>所有課程問卷內容</h2>
<form method="get" action="" style="text-align:center; margin-bottom:30px;">
    <input type="text" name="keyword" placeholder="輸入課程名稱或問題搜尋" 
           value="<?= isset($_GET['keyword']) ? htmlspecialchars($_GET['keyword']) : '' ?>" 
           style="padding:8px; width:300px; font-size:16px;">
    <button type="submit" style="padding:8px 15px; font-size:16px;">搜尋</button>
</form>

<!-- 新增問卷按鈕 -->
<p style="text-align:center; margin-bottom: 30px;">
    <a href="teacher_courses.php" 
       style="display:inline-block; padding:10px 20px; background-color:#007bff; color:#fff; text-decoration:none; border-radius:5px;">
       新增問卷
    </a>
</p>

<?php foreach ($data as $course_id => $course): ?>
    <h3>課程：<?= htmlspecialchars($course['course_name']) ?>（ID：<?= htmlspecialchars($course_id) ?>）</h3>
    <table>
        <thead>
            <tr>
                <th>問題</th>
                <th>類型</th>
                <th>選項</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php 
                $index = 1;
                foreach ($course['questions'] as $q): ?>
                    <tr>
                        <td><?= $index . '. ' . htmlspecialchars($q['que_text']) ?></td>
                        <td>
                            <?php
                                switch ($q['que_type']) {
                                    case 0:
                                        echo '單選';
                                        break;
                                    case 1:
                                        echo '複選';
                                        break;
                                    case 2:
                                        echo '填空';
                                        break;
                                    default:
                                        echo '未知類型';
                                }
                            ?>
                        </td>

                        <td>
                            <?php
                            switch ($q['que_type']) {
                                case 0: // 單選，選項前面加 ●
                                    if (!empty($q['options'])) {
                                        foreach ($q['options'] as $opt) {
                                            echo '● ' . htmlspecialchars($opt) . '<br>';
                                        }
                                    } else {
                                        echo '無選項';
                                    }
                                    break;
                                case 1: // 複選，選項前面加 □
                                    if (!empty($q['options'])) {
                                        foreach ($q['options'] as $opt) {
                                            echo '□ ' . htmlspecialchars($opt) . '<br>';
                                        }
                                    } else {
                                        echo '無選項';
                                    }
                                    break;
                                case 2: // 填空，直接顯示「填空」
                                    echo '填空';
                                    break;
                                default:
                                    echo '未知類型';
                            }
                            ?>
                        </td>

                        <td>
                            <!-- 修改按鈕 -->
                            <a href="edit_question.php?que_id=<?= $q['que_id'] ?>" 
                            style="color:#007bff; text-decoration:none; margin-right:10px;">修改</a>

                            <!-- 刪除按鈕（加上簡單 JS 確認） -->
                            <a href="delete_question.php?que_id=<?= $q['que_id'] ?>" 
                            onclick="return confirm('確定要刪除這筆問卷問題嗎？');" 
                            style="color:#dc3545; text-decoration:none;">刪除</a>
                        </td>
                    </tr>
                <?php $index++; endforeach; ?>
        </tbody>
    </table>
<?php endforeach; ?>

</body>
</html>

<?php
