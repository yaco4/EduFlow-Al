<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>老師介紹</title>

    <!-- ✅ 請確定只載一次 Bootstrap（含 Popper） -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

    <!-- 自訂樣式 -->
    <link rel="stylesheet" href="style.css">
</head>

<body class="teacher-page">

    <!-- ✅ 頁首導覽列 -->
    <?php include 'navbar.php'; ?>

    <div class="wrapper">
        <section class="c1 text-center">
            <h1>老師介紹</h1>
            <p>我們的教師團隊由經驗豐富的專業講師組成，致力於提供高品質的教學內容。</p>
            <p>每位老師皆具備紮實的理論基礎與豐富的實務經驗。</p>
            <p>好的老師不僅傳授知識，更能啟發學生的學習熱情與創造力。</p>
        </section>

        <!-- 老師卡片區 -->
        <section class="coach">
            <?php
            require_once __DIR__ . '/db_connect.php';

            $sql = "SELECT tea_name, tea_introduction, tea_image FROM teacher WHERE tea_state = 0";
            $result = $conn->query($sql);

            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $tea_name = $row['tea_name'] ?? '';
                    $tea_introduction = $row['tea_introduction'] ?? '';
                    $tea_image = isset($row['tea_image']) ? trim($row['tea_image']) : '';
                    
                    // 預設圖片為 default.jpg
                    $imgSrc = '../images/default.jpg';
                    
                    if (!empty($tea_image)) {
                        // 資料庫存的是 uploads/teachers/teacher_xxxxx.jpg 的格式
                        // 實際檔案在 manager/uploads/teachers/ 目錄中
                        $filename = basename($tea_image);
                        
                        // 優先查找 manager 目錄（實際存儲位置）
                        $managerPath = '../manager/uploads/teachers/' . $filename;
                        $physicalPath = __DIR__ . '/../manager/uploads/teachers/' . $filename;
                        
                        if (file_exists($physicalPath)) {
                            $imgSrc = $managerPath;
                        }
                        // 如果找不到，保持為 default.jpg
                    }

                    echo '
                        <div class="coach-card text-center">
                            <img src="' . htmlspecialchars($imgSrc) . '" alt="老師圖片">
                            <h3>' . htmlspecialchars($tea_name) . '</h3>
                            <p>' . nl2br(htmlspecialchars($tea_introduction)) . '</p>
                        </div>';
                }

            } else {
                echo '<p>目前沒有可顯示的老師。</p>';
            }
            ?>
        </section>
    </div>

    <!-- ✅ Footer -->
    <?php include 'footer.php'; ?>


    <!-- ✅ 這裡開始是修正重點 -->
    <!-- Bootstrap JS (含 Popper) 必須放在最下面、只放一次 -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    

    <!-- 其他 JS -->
    <script src="main.js"></script>

    <!-- Chatbit (若有需要) -->
    <script>
        window.cbConfig = { chatId: "0b55fe9f-fbe3-4efc-b65d-d0a6abd0a1af" };
    </script>
    <script src="https://app.chatbit.co/embed.min.js" defer></script>
</body>
</html>
