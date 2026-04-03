<title>編輯課程</title>

<div class="container">
<h2 class="edit-title">編輯課程</h2>

<div class="table-wrapper">
    <table id="course-table">
        <!-- 表格內容 -->
    </table>
</div>

<div class="edit-button-container">
</div>

<?php
//header('Content-Type: application/json');
echo '<link rel="stylesheet" href="course_mod_table_styles.css">';

require_once("db_connect.php");

if ($conn->connect_error) {
    die(json_encode(["error" => "資料庫連線失敗：" . $conn->connect_error]));
}

$id = $_GET["id"]; 
 
$sql_c = "SELECT * FROM course where cour_id = $id "  ;
 
$result_c = $conn->query($sql_c);


while ($row_c = $result_c->fetch_assoc()) {
    $pla_id = $row_c['pla_id'];
    $tea_id  = $row_c['tea_id'];
    $cour_name  = $row_c['cour_name'];
    $cour_price  = $row_c['cour_price'];
    $cour_week  = $row_c['cour_week'];
    $cour_start_time  = $row_c['cour_start_time'];
    $cour_end_time  = $row_c['cour_end_time']; 
    $cour_state  = $row_c['cour_state'];

   
}

//echo $tea_id; 



//echo json_encode($teachers, JSON_UNESCAPED_UNICODE);
 
?>


<table id="course-table">
        <thead>
            <tr>
                <th>編號</th>  <td>  <?php echo $id ; ?>
              <tr> <th>課程名稱</th> <td> <input type="text"  id="modal-course-name" value = "<?php echo $cour_name ; ?>"> </td>
              <tr> <th>價格</th><td>  <input type="number" id="modal-price" value = "<?php echo $cour_price ; ?>"> </td>
              <tr>  <th>地點</th> <td>
                
                    <select id="modal-place" class="searchable-select">
                         
                         <?php
                            $sql = "SELECT pla_id, pla_pace_name FROM place "  ;
                            $result = $conn->query($sql);
                             
                             while ($row = $result->fetch_assoc()) {
                                 $p_id = $row['pla_id'];
                                 $place_name = $row['pla_pace_name'];
                                 
                             
                                 echo "<option value = '$p_id' "; 
 
                                 if ($p_id == $pla_id)
                                     echo " selected ";  
                                 echo ">". $place_name ."($p_id)"."</option>";
 
                             }
                         ?>        
                         
                     </select>
                </td>

              <tr> <th>老師</th> <td>
                
                    <select id="modal-teacher" class="searchable-select">
                         
                        <?php
                           $sql = "SELECT tea_id, tea_name FROM teacher "  ;
                           $result = $conn->query($sql);
                            
                            while ($row = $result->fetch_assoc()) {
                                $t_id = $row['tea_id'];
                                $teacher_name = $row['tea_name'];
                                
                            
                                echo "<option value = '$t_id' "; 

                                if ($t_id == $tea_id)
                                    echo " selected ";  
                                echo ">". $teacher_name ."($t_id)"."</option>";


                            }
                        ?>        
                        
                    </select>
            </td>

            <tr> 
            <th>上課日期(週)</th>
            <td> 
                <!-- 顯示選擇的上課日期（自動更新） -->
                <input type="text" id="modal-cour-week" value="<?php echo htmlspecialchars($cour_week); ?>" readonly>  
                
                <!-- 星期選項（排成一行） -->
                <div class="course-days"> 
                    <label><input type="checkbox" value="1" class="day-checkbox"> 星期一</label>
                    <label><input type="checkbox" value="2" class="day-checkbox"> 星期二</label>
                    <label><input type="checkbox" value="3" class="day-checkbox"> 星期三</label>
                    <label><input type="checkbox" value="4" class="day-checkbox"> 星期四</label>
                    <label><input type="checkbox" value="5" class="day-checkbox"> 星期五</label>
                    <label><input type="checkbox" value="6" class="day-checkbox"> 星期六</label>
                    <label><input type="checkbox" value="7" class="day-checkbox"> 星期日</label>
                </div>
            </td>
        </tr>

        <script>
            document.addEventListener("DOMContentLoaded", function () {
                let courWeekInput = document.getElementById("modal-cour-week");
                let checkboxes = document.querySelectorAll(".day-checkbox");

                // 讀取原本存的 cour_week，並用逗號拆開
                let savedDays = courWeekInput.value.split(",").map(day => day.trim());

                // 預先勾選已存的上課日期
                checkboxes.forEach(checkbox => {
                    if (savedDays.includes(checkbox.value)) {
                        checkbox.checked = true;
                    }
                });

                // 當勾選狀態變更時，更新 input 的值
                checkboxes.forEach(checkbox => {
                    checkbox.addEventListener("change", function () {
                        let selectedValues = Array.from(checkboxes)
                            .filter(chk => chk.checked)
                            .map(chk => chk.value)
                            .join(",");
                        courWeekInput.value = selectedValues;
                    });
                });
            });
        </script>
              <tr> <th>上課開始時間</th><td> <input type="time" id="modal-start-time" value = "<?php echo $cour_start_time ; ?>"  > </td>
              <tr> <th>上課結束時間</th><td> <input type="time" id="modal-end-time" value = "<?php echo $cour_end_time ; ?>"  > </td>
              <tr> <th>狀態</th><td> <select id="modal-course-state">
            <option value="0" <?php echo ($cour_state == "0") ? "selected" : ""; ?>>✅開課中</option>
            <option value="1" <?php echo ($cour_state == "1") ? "selected" : ""; ?>>🚫停課中</option>
            <option value="2" <?php echo ($cour_state == "2") ? "selected" : ""; ?>>❌已刪除</option>
        </select> </td>

        </thead>
        <tbody id="course-list">
            <!-- 課程資料將顯示在這裡 -->
        </tbody>

    </table>


            <button id="save-button" class="button" type="button" onclick="updateCoursee()">
                <span id="save-button-text">確定編輯</span>
            </button>
            


<script>
document.getElementById("save-button").addEventListener("click", function () {
    const courseId = new URLSearchParams(window.location.search).get("id");
    const name = document.getElementById("modal-course-name").value.trim();
    const price = Number(document.getElementById("modal-price").value.trim());
    const place = document.getElementById("modal-place").value;
    const teacher = document.getElementById("modal-teacher").value;
    const startTime = document.getElementById("modal-start-time").value;
    const endTime = document.getElementById("modal-end-time").value;
    const status = document.getElementById("modal-course-state").value;

    const courseDays = Array.from(document.querySelectorAll('.course-days input:checked'))
                            .map(checkbox => checkbox.value);

    if (!name || isNaN(price) || price <= 0 || !place || !teacher || !startTime || !endTime || !status || courseDays.length === 0) {
        alert("請填寫完整資料");
        return;
    }

    const data = {
        cour_id: courseId,
        cour_name: name,
        cour_price: price,
        pla_id: place,
        tea_id: teacher,
        cour_start_time: startTime,
        cour_end_time: endTime,
        cour_state: status,
        cour_week: courseDays
    };

    fetch("update_course.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            alert("✅ 更新成功！");
            window.location.href = "course.php"; // 回首頁
        } else {
            alert("❌ 更新失敗：" + result.error);
        }
    })
    .catch(error => {
        console.error("錯誤：", error);
        alert("❌ 發生錯誤");
    });
});
</script>


        </div>
    </div>
</div>
