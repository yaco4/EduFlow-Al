<!DOCTYPE html>
<html lang="zh">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>優惠券管理</title>
    <style>
        /* 基本樣式 */
        body {
            font-family: Arial, sans-serif;
            background-color: #f3e8dd; /* 奶茶色背景 */
            margin: 0;
            padding: 20px;
            text-align: center;
        }

        .title {
            font-size: 28px;
            font-weight: bold;
            margin-bottom: 20px;
            color: #8b5e3c; /* 深棕色 */
        }

        .button-container {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .button-container button {
            background-color: #c8a27c; /* 奶茶色 */
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: 0.3s;
            font-size: 16px;
        }

        .button-container button:hover {
            background-color: #a37856; /* 深奶茶色 */
        }

        #addCouponBtn {
            background-color: #b68d67; /* 焦糖色 */
        }

        #addCouponBtn:hover {
            background-color: #8b5e3c; /* 深棕色 */
        }

        /* 彈出視窗樣式 */
        .modal {
            display: none; /* 預設隱藏 */
            position: fixed;
            z-index: 1;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5); /* 半透明背景 */
            padding-top: 60px;
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 10px;
            width: 80%;
            max-width: 500px;
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }

        .close:hover,
        .close:focus {
            color: black;
            text-decoration: none;
            cursor: pointer;
        }
        /* 表格樣式 */
        .table-container {
            width: 100%;
            overflow-x: auto; /* 如果表格內容過寬，則顯示水平捲動條 */
            margin-top: 20px;
        }

        #couponTable {
            width: 100%;
            border-collapse: collapse; /* 合併表格邊框 */
            border: 1px solid #ddd; /* 表格邊框顏色 */
        }

        #couponTable th,
        #couponTable td {
            border: 1px solid #ddd; /* 單元格邊框顏色 */
            padding: 8px;
            text-align: left; /* 文字靠左對齊 */
        }

        #couponTable th {
            background-color: #f2f2f2; /* 表頭背景顏色 */
            font-weight: bold; /* 表頭文字加粗 */
        }

        /* 斑馬線效果 */
        #couponTable tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }
    </style>
</head>
    
<body>
<div class="title">優惠券管理</div>
    <div class="button-container">
        <button id="addCouponBtn">新增優惠券</button>
        <button id="allCouponsBtn">全部</button>
        <button id="fixedCouponsBtn">固定發放特定優惠券</button>
        <button id="limitedCouponsBtn">限量領取優惠券</button>
        <button id="amountOffCouponsBtn">滿額折扣</button>
        <button id="productCouponsBtn">商品專屬折扣</button>
        <button id="groupCouponsBtn">組合折扣</button>
        <button id="flashCouponsBtn">限時快閃優惠</button>
    </div>
    <div class="table-container">
        <table id="couponTable">
            <thead>
                <tr id="tableHeader">
                </tr>
            </thead>
            <tbody id="couponTableBody"></tbody>
        </table>
    </div>

    <div id="couponModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>新增優惠券</h2>
            <label>選擇優惠券類型：</label>
            <select id="couponType">
                <option value="">請選擇</option>
                <option value="固定發放特定優惠券">固定發放特定優惠券</option>
                <option value="限量領取優惠券">限量領取優惠券</option>
                <option value="滿額折扣">滿額折扣</option>
                <option value="商品專屬折扣">商品專屬折扣</option>
                <option value="組合折扣">組合折扣</option>
                <option value="限時快閃優惠">限時快閃優惠</option>
            </select>
            <div id="couponFields">
                </div>
            <div style="text-align: right; margin-top: 20px;">
                <button id="confirmBtn" style="background-color: #b68d67; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; transition: 0.3s; font-size: 16px;">確定</button>
                <button id="cancelBtn" style="background-color: #c8a27c; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; transition: 0.3s; font-size: 16px;">取消</button>
            </div>
        </div>
    </div>
    <div class="table-container">
        <table id="couponTable">
            <thead>
                <tr id="tableHeader">
                </tr>
            </thead>
            <tbody id="couponTableBody"></tbody>
        </table>
    </div>
    <script>
        // 彈出視窗控制
        var modal = document.getElementById("couponModal");
        var btn = document.getElementById("addCouponBtn");
        var span = document.getElementsByClassName("close")[0];

        // 按下「新增優惠券」按鈕時顯示彈出視窗
        btn.onclick = function() {
            modal.style.display = "block";
        }

        // 按下關閉按鈕時關閉彈出視窗
        span.onclick = function() {
            modal.style.display = "none";
        }

        // 點擊視窗外部時關閉彈出視窗
        window.onclick = function(event) {
            if (event.target == modal) {
                modal.style.display = "none";
            }
        }
        // 取得確定和取消按鈕元素
        var confirmBtn = document.getElementById("confirmBtn");
        var cancelBtn = document.getElementById("cancelBtn");

        // 按下「確定」按鈕時的處理邏輯
        confirmBtn.onclick = function() {
            var selectedCouponType = document.getElementById("couponType").value;
            if (selectedCouponType) {
                // 在這裡處理選擇的優惠券類型，例如：
                console.log("選擇的優惠券類型：", selectedCouponType);
                modal.style.display = "none"; // 關閉彈出視窗
            } else {
                alert("請選擇優惠券類型！");
            }
        };

        // 按下「取消」按鈕時關閉彈出視窗
        cancelBtn.onclick = function() {
            modal.style.display = "none";
        };
        var tableHeader = document.getElementById("tableHeader");

        // 定義每個按鈕對應的表格欄位
        var couponFields = {
            allCoupons: ["編號", "名稱", "說明", "類型", "折扣方式", "折扣數值", "發放方式", "發放總數量", "每個用戶使用次數", "生效時間", "過期時間", "適用對象", "可與其他優惠並用", "最低消費金額", "適用商品", "適用商品組合", "限時頻率", "狀態", "操作"],
            fixedCoupons: ["編號", "名稱", "說明", "類型", "折扣方式", "折扣數值", "發放方式", "發放總數量", "每個用戶使用次數", "生效時間", "過期時間", "適用對象", "可與其他優惠並用", "最低消費金額", "狀態", "操作"],
            limitedCoupons: ["編號", "名稱", "折扣數值", "發放總數量", "狀態", "操作"],
            amountOffCoupons: ["編號", "名稱", "折扣數值", "最低消費金額", "狀態", "操作"],
            productCoupons: ["編號", "名稱", "折扣數值", "適用商品", "狀態", "操作"],
            groupCoupons: ["編號", "名稱", "折扣數值", "適用商品組合", "狀態", "操作"],
            flashCoupons: ["編號", "名稱", "折扣數值", "生效時間", "過期時間", "限時頻率", "狀態", "操作"],
        };

        // 為每個按鈕添加點擊事件監聽器
        document.getElementById("allCouponsBtn").addEventListener("click", function() {
            updateTableHeader("allCoupons");
        });

        document.getElementById("fixedCouponsBtn").addEventListener("click", function() {
            updateTableHeader("fixedCoupons");
        });

        document.getElementById("limitedCouponsBtn").addEventListener("click", function() {
            updateTableHeader("limitedCoupons");
        });

        document.getElementById("amountOffCouponsBtn").addEventListener("click", function() {
            updateTableHeader("amountOffCoupons");
        });

        document.getElementById("productCouponsBtn").addEventListener("click", function() {
            updateTableHeader("productCoupons");
        });

        document.getElementById("groupCouponsBtn").addEventListener("click", function() {
            updateTableHeader("groupCoupons");
        });

        document.getElementById("flashCouponsBtn").addEventListener("click", function() {
            updateTableHeader("flashCoupons");
        });

        // 更新表格表頭的函式
        function updateTableHeader(couponType) {
            tableHeader.innerHTML = ""; // 清空之前的表頭

            couponFields[couponType].forEach(function(field) {
                var th = document.createElement("th");
                th.textContent = field;
                tableHeader.appendChild(th);
            });
        }
        var couponTypeSelect = document.getElementById("couponType");
var couponFieldsDiv = document.getElementById("couponFields");
var couponTableBody = document.getElementById("couponTableBody"); // 取得表格主體元素
var tableHeader = document.getElementById("tableHeader"); // 取得表格標頭元素

// 全域變數，用於儲存優惠券資料
var coupons = [];
var couponIdCounter = 1; // 優惠券編號計數器
var editingCouponId = null; // 儲存正在編輯的優惠券 ID

couponTypeSelect.addEventListener("change", function() {
    var selectedCouponType = couponTypeSelect.value;
    couponFieldsDiv.innerHTML = ""; // 清空之前的欄位

    if (selectedCouponType === "固定發放特定優惠券") {
        // 在這裡加入「固定發放特定優惠券」的欄位
        couponFieldsDiv.innerHTML = `
            <label>名稱：</label>
            <input type="text" id="couponName"><br>
            <label>說明：</label>
            <input type="text" id="couponDescription"><br>
            <label>類型：</label>
            <input type="text" id="couponTypeInput" value="固定發放特定優惠券" disabled><br>
            <label>折扣方式：</label>
            <select id="discountType">
                <option value="金額">金額</option>
                <option value="百分比">百分比</option>
            </select><br>
            <label>折扣數值：</label>
            <input type="number" id="discountValue"><br>
            <label>發放方式：</label>
            <input type="text" id="distributionType" value="預設 (系統自動發放)" disabled><br>
            <label>發放總數量：</label>
            <input type="number" id="totalQuantity"><br>
            <label>不限量：</label>
            <input type="checkbox" id="unlimited"><br>
            <label>每個用戶使用次數：</label>
            <input type="number" id="userUsageLimit"><br>
            <label>生效時間：</label>
            <input type="datetime-local" id="startTime"><br>
            <label>過期時間：</label>
            <input type="datetime-local" id="endTime"><br>
            <label>適用對象：</label>
            <select id="applicableUsers">
                <option value="所有用戶">所有用戶</option>
                <option value="新會員">新會員</option>
                <option value="一般會員">一般會員</option>
                <option value="VIP會員">VIP會員</option>
            </select><br>
            <label>可與其他優惠並用：</label>
            <input type="checkbox" id="combinable"><br>
            <label>最低消費金額：</label>
            <input type="number" id="minSpend"><br>
            `;

        // 不限量 checkbox 的事件處理
        document.getElementById("unlimited").addEventListener("change", function() {
            document.getElementById("totalQuantity").disabled = this.checked;
        });
    }
});

confirmBtn.onclick = function() {
    var selectedCouponType = couponTypeSelect.value;
    if (selectedCouponType === "固定發放特定優惠券") {
        // 取得欄位值
        var couponName = document.getElementById("couponName").value;
        var couponDescription = document.getElementById("couponDescription").value;
        var discountType = document.getElementById("discountType").value;
        var discountValue = document.getElementById("discountValue").value;
        var totalQuantity = document.getElementById("totalQuantity").value;
        var unlimited = document.getElementById("unlimited").checked;
        var userUsageLimit = document.getElementById("userUsageLimit").value;
        var startTime = document.getElementById("startTime").value;
        var endTime = document.getElementById("endTime").value;
        var applicableUsers = document.getElementById("applicableUsers").value;
        var combinable = document.getElementById("combinable").checked;
        var minSpend = document.getElementById("minSpend").value;

        // 驗證
        if (!unlimited && userUsageLimit > totalQuantity) {
            alert("每個用戶使用次數不能大於發放總數量！");
            return;
        }

        if (endTime <= startTime) {
            alert("過期時間不能早於或等於生效時間！");
            return;
        }

        if (editingCouponId) {
            // 更新現有優惠券
            var coupon = coupons.find(coupon => coupon.id === editingCouponId);
            if (coupon) {
                coupon.name = couponName;
                coupon.description = couponDescription;
                coupon.discountType = discountType;
                coupon.discountValue = discountValue;
                coupon.totalQuantity = unlimited ? "不限量" : totalQuantity;
                coupon.userUsageLimit = userUsageLimit;
                coupon.startTime = startTime;
                coupon.endTime = endTime;
                coupon.applicableUsers = applicableUsers;
                coupon.combinable = combinable;
                coupon.minSpend = minSpend;
                coupon.status = getCouponStatus(startTime, endTime);
            }
            editingCouponId = null; // 清除編輯狀態
        } else {
            // 建立新優惠券
            var coupon = {
                id: couponIdCounter++,
                name: couponName,
                description: couponDescription,
                type: "固定發放特定優惠券",
                discountType: discountType,
                discountValue: discountValue,
                distributionType: "預設 (系統自動發放)",
                totalQuantity: unlimited ? "不限量" : totalQuantity,
                userUsageLimit: userUsageLimit,
                startTime: startTime,
                endTime: endTime,
                applicableUsers: applicableUsers,
                combinable: combinable,
                minSpend: minSpend,
                status: getCouponStatus(startTime, endTime),
            };
            coupons.push(coupon);
        }

        // 更新表格
        updateCouponTable();

        // 清除表單資料
        couponFieldsDiv.innerHTML = "";
        couponTypeSelect.value = "";
        modal.style.display = "none"; // 關閉彈出視窗
    }

    // 切換到「全部」欄位
    updateTableHeader("allCoupons");
};

// 將優惠券資料新增到表格的函式
function addCouponToTable(coupon) {
    var newRow = couponTableBody.insertRow();
    var cell1 = newRow.insertCell(0);
    var cell2 = newRow.insertCell(1);
    var cell3 = newRow.insertCell(2);
    var cell4 = newRow.insertCell(3);
    var cell5 = newRow.insertCell(4);
    var cell6 = newRow.insertCell(5);
    var cell7 = newRow.insertCell(6);
    var cell8 = newRow.insertCell(7);
    var cell9 = newRow.insertCell(8);
    var cell10 = newRow.insertCell(9);
    var cell11 = newRow.insertCell(10);
    var cell12 = newRow.insertCell(11);
    var cell13 = newRow.insertCell(12);
    var cell14 = newRow.insertCell(13);
    var cell15 = newRow.insertCell(14);
    var cell16 = newRow.insertCell(15);
    var cell17 = newRow.insertCell(16);
    var cell18 = newRow.insertCell(17);
    var cell19 = newRow.insertCell(18);

    cell1.textContent = coupon.id;
    cell2.textContent = coupon.name;
    cell3.textContent = coupon.description;
    cell4.textContent = coupon.type;
    cell5.textContent = coupon.discountType;
    cell6.textContent = formatDiscountValue(coupon.discountType, coupon.discountValue);
    cell7.textContent = coupon.distributionType;
    cell8.textContent = coupon.totalQuantity;
    cell9.textContent = coupon.userUsageLimit;
    cell10.textContent = coupon.startTime;
    cell11.textContent = coupon.endTime;
    cell12.textContent = coupon.applicableUsers;
    cell13.textContent = coupon.combinable ? "是" : "否";
    cell14.textContent = coupon.minSpend;
    cell15.textContent = ""; // 適用商品 (留空)
    cell16.textContent = ""; // 適用商品組合 (留空)
    cell17.textContent = ""; // 限時頻率 (留空)
    cell18.textContent = coupon.status;
    cell19.innerHTML = `<button onclick="editCoupon(${coupon.id})">修改</button> <button onclick="generateCouponCode(${coupon.id})">優惠碼</button> <button onclick="deleteCoupon(${coupon.id})">刪除</button>`;
}

// 格式化折扣數值的函式
function formatDiscountValue(discountType, discountValue) {
    if (discountType === "金額") {
        return "NT$" + discountValue;
    } else if (discountType === "百分比") {
        return discountValue + "%";
    } else {
        return discountValue;
    }
}

// 取得優惠券狀態的函式
function getCouponStatus(startTime, endTime) {
    var now = new Date().toISOString().slice(0, 16);
    if (now < startTime) {
        return "未生效";
    } else if (now >= startTime && now < endTime) {
        return "啟用";
    } else {
        return "停用";
    }
}


// 修改優惠券資料的函式
function editCoupon(couponId) {
    var coupon = coupons.find(coupon => coupon.id === couponId);
    if (coupon) {
        editingCouponId = couponId; // 設定編輯狀態
        couponTypeSelect.value = "固定發放特定優惠券";
        couponTypeSelect.dispatchEvent(new Event("change")); // 觸發 change 事件，顯示表單
        document.getElementById("couponName").value = coupon.name;
        document.getElementById("couponDescription").value = coupon.description;
        document.getElementById("discountType").value = coupon.discountType;
        document.getElementById("discountValue").value = coupon.discountValue;
        document.getElementById("totalQuantity").value = coupon.totalQuantity === "不限量" ? "" : coupon.totalQuantity;
        document.getElementById("unlimited").checked = coupon.totalQuantity === "不限量";
        document.getElementById("userUsageLimit").value = coupon.userUsageLimit;
        document.getElementById("startTime").value = coupon.startTime;
        document.getElementById("endTime").value = coupon.endTime;
        document.getElementById("applicableUsers").value = coupon.applicableUsers;
        document.getElementById("combinable").checked = coupon.combinable;
        document.getElementById("minSpend").value = coupon.minSpend;
        modal.style.display = "block"; // 顯示彈出視窗
    }
}

// 生成優惠碼的函式
function generateCouponCode(couponId) {
    var coupon = coupons.find(coupon => coupon.id === couponId);
    if (coupon && coupon.totalQuantity !== "不限量") {
        var couponCodes = [];
        for (var i = 0; i < coupon.totalQuantity; i++) {
            couponCodes.push(generateRandomCode(10));
        }
        alert("優惠碼：\n" + couponCodes.join("\n"));
    } else {
        alert("不限量優惠券沒有優惠碼！");
    }
}

// 生成隨機優惠碼的函式
function generateRandomCode(length) {
    var result = "";
    var characters = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789";
    var charactersLength = characters.length;
    for (var i = 0; i < length; i++) {
        result += characters.charAt(Math.floor(Math.random() * charactersLength));
    }
    return result;
}

// 刪除優惠券資料的函式
function deleteCoupon(couponId) {
    coupons = coupons.filter(coupon => coupon.id !== couponId);
    updateCouponTable(); // 更新表格
}
// 更新優惠券表格的函式
function updateCouponTable() {
    couponTableBody.innerHTML = ""; // 清空表格
    coupons.forEach(function(coupon) {
        addCouponToTable(coupon);
    });
}

    </script> 
</body>

</html>
