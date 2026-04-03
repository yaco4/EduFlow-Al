<!DOCTYPE html>
<html lang="zh">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>優惠券管理</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 20px;
            text-align: center;
        }

        .title {
            font-size: 28px;
            font-weight: bold;
            margin-bottom: 20px;
        }

        .button-container button {
            background-color: #5a5a5a;
            color: white;
            border: none;
            padding: 12px 18px;
            margin: 5px;
            cursor: pointer;
            border-radius: 8px;
            transition: background 0.3s, transform 0.2s;
        }

        .button-container button:hover {
            background-color: #444;
            transform: scale(1.05);
        }

        .table-container {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0px 0px 15px rgba(0, 0, 0, 0.1);
            max-height: 400px;
            /* 設定最大高度 */
            overflow-y: auto;
            /* 垂直滾動條 */
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        th,
        td {
            padding: 10px;
            border: 1px solid #ddd;
        }

        th {
            background-color: #6c757d;
            color: white;
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            justify-content: center;
            align-items: center;
        }

        .modal {
            background: white;
            padding: 25px;
            border-radius: 12px;
            width: 40%;
            position: relative;
            max-height: 80vh;
            /* 限制最大高度 */
            overflow-y: auto;
            /* 允許垂直滾動 */
        }

        .close-btn {
            position: absolute;
            top: 10px;
            right: 15px;
            font-size: 22px;
            cursor: pointer;
        }

        label {
            display: block;
            margin-top: 10px;
            font-weight: bold;
        }

        input,
        select {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        .hidden {
            display: none;
        }

        #modalOverlay {
            display: none;
            visibility: hidden;
        }
    </style>
</head>

<body>
    <!-- 優惠券管理按鈕 -->
    <div class="title">優惠券管理</div>
    <div class="button-container">
        <button id="addCouponBtn">新增優惠券</button>
        <button>全部</button>
        <button>固定發放特定優惠券</button>
        <button>限量領取優惠券</button>
        <button>滿額折扣</button>
        <button>商品專屬折扣</button>
        <button>組合折扣</button>
        <button>限時快閃優惠</button>
    </div>
    <!-- 優惠券資料表 -->
    <div class="table-container">
        <table id="couponTable">
            <thead>
                <tr>
                    <th>編號</th>
                    <th>名稱</th>
                    <th>說明</th>
                    <th>類型</th>
                    <th>折扣方式</th>
                    <th>折扣數值</th>
                    <th>發放方式</th>
                    <th>發放總數量</th>
                    <th>每個用戶使用次數</th>
                    <th>生效時間</th>
                    <th>過期時間</th>
                    <th>適用對象</th>
                    <th>可與其他優惠並用</th>
                    <th>最低消費金額</th>
                    <th>適用商品</th>
                    <th>適用商品組合</th>
                    <th>限時頻率</th>
                    <th>狀態</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody id="couponTableBody"></tbody>
        </table>
    </div>

    <!-- 新增優惠券的 Modal（彈出視窗） -->
    <div class="modal-overlay" id="modalOverlay">
        <div class="modal">
            <span class="close-btn" id="closeModal">&times;</span>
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

            <form id="couponForm">
                <label>名稱：<span style="color: red;">*</span></label>
                <input type="text" id="couponName" name="couponName" placeholder="輸入優惠券名稱" required>

                <label>說明：<span style="color: red;">*</span></label>
                <input type="text" id="couponDescription" name="couponDescription" placeholder="輸入優惠券說明" required>

                <label>折扣方式：<span style="color: red;">*</span></label>
                <select id="discountType" required>
                    <option value="固定金額折扣">固定金額折扣</option>
                    <option value="百分比折扣">百分比折扣</option>
                </select>

                <label>折扣數值：<span style="color: red;">*</span></label>
                <input type="number" id="discountValue" min="1" max="100" required>

                <label>發放總數量：<span style="color: red;">*</span></label>
                <input type="number" id="totalQuantity" min="1" required>
                <label><input type="checkbox" id="unlimitedQuantity"> 不限數量</label>

                <label>每個用戶使用次數：<span style="color: red;">*</span></label>
                <input type="number" id="userLimit" min="1" required>

                <label>生效時間：<span style="color: red;">*</span></label>
                <input type="datetime-local" id="startTime" required>

                <label>過期時間：<span style="color: red;">*</span></label>
                <input type="datetime-local" id="endTime" required>

                <label>適用對象：<span style="color: red;">*</span></label>
                <select id="applicableGroup" required>
                    <option value="所有用戶">所有用戶</option>
                    <option value="新會員">新會員</option>
                    <option value="一般會員">一般會員</option>
                    <option value="VIP會員">VIP會員</option>
                    <option value="購買特定商品用戶">購買特定商品的用戶</option>
                    <option value="購買特定組合的用戶">購買特定組合的用戶</option>
                </select>

                <label>是否可與其他優惠併用：<span style="color: red;">*</span></label>
                <select id="stackable" required>
                    <option value="yes">是</option>
                    <option value="no">否</option>
                </select>


                <!-- Minimum Spend -->
                <div id="minSpendField" class="hidden">
                    <label>最低消費金額：<span style="color: red;">*</span></label>
                    <input type="number" id="minSpend" min="0" required>
                </div>

                <!-- 適用商品 -->
                <div id="applicableProductsField" class="hidden">
                    <label>適用商品：<span style="color: red;">*</span></label>
                    <input type="text" id="applicableProducts" required>
                </div>

                <!-- 適用商品組合 -->
                <div id="applicableBundleField" class="hidden">
                    <label>適用商品組合：<span style="color: red;">*</span></label>
                    <input type="text" id="applicableBundle" required>
                </div>

                <!-- 限時頻率 -->
                <div id="flashFrequencyField" class="hidden">
                    <label>限時頻率設置：<span style="color: red;">*</span></label>
                    <select id="frequencyType" onchange="toggleFrequencyFields()" required>
                        <option value="daily">每日</option>
                        <option value="weekly">每週</option>
                        <option value="monthly">每月</option>
                        <option value="custom">自定義間隔</option>
                    </select>

                    <!-- 自定義間隔欄位 -->
                    <div id="customFrequencyFields" class="hidden">
                        <label>間隔天數：<span style="color: red;">*</span></label>
                        <input type="number" id="intervalDays" min="1" placeholder="輸入間隔天數" required>

                        <label>開始時間：<span style="color: red;">*</span></label>
                        <input type="datetime-local" id="customStartTime" required>

                        <label>結束時間：<span style="color: red;">*</span></label>
                        <input type="datetime-local" id="customEndTime" required>
                    </div>

                    <!-- 每週設置 -->
                    <div id="weeklyFrequencyFields" class="hidden">
                        <label>選擇週幾啟動優惠：<span style="color: red;">*</span></label>
                        <select id="weeklyDay" required>
                            <option value="monday">星期一</option>
                            <option value="tuesday">星期二</option>
                            <option value="wednesday">星期三</option>
                            <option value="thursday">星期四</option>
                            <option value="friday">星期五</option>
                            <option value="saturday">星期六</option>
                            <option value="sunday">星期日</option>
                        </select>
                    </div>

                    <!-- 每月設置 -->
                    <div id="monthlyFrequencyFields" class="hidden">
                        <label>選擇每月哪幾天啟動優惠：<span style="color: red;">*</span></label>
                        <input type="text" id="monthlyDays" placeholder="輸入日期（例如：5, 10, 20）" required>
                    </div>
                </div>

                <button type="button" id="submitCoupon">送出</button>
                <button type="button" id="cancelModal">取消</button>
            </form>
        </div>

    </div>
    <div id="codeModalOverlay" style="display: none;">
        <div class="modal-content">
            <h3>優惠碼列表</h3>
            <div id="couponCodeList"></div>
            <button id="closeCodeModal">關閉</button>
        </div>
    </div>

    <!-- 編輯優惠券 Modal（彈出視窗） -->
    <div class="modal-overlay" id="editModalOverlay">
        <div class="modal">
            <span class="close-btn" id="closeEditModal">&times;</span>
            <h2>編輯優惠券</h2>
            <form id="editCouponForm">
                <label>名稱：</label>
                <input type="text" id="editCouponName">

                <label>說明：</label>
                <input type="text" id="editCouponDescription">

                <label>折扣方式：</label>
                <select id="editDiscountType">
                    <option value="fixed">固定金額折扣</option>
                    <option value="percentage">百分比折扣</option>
                </select>

                <label>折扣數值：</label>
                <input type="number" id="editDiscountValue" min="1" max="100">

                <label>發放方式：</label>
                <select id="editIssueType">
                    <option value="auto">系統發放</option>
                    <option value="manual">用戶手動領取</option>
                </select>

                <label>發放總數量：</label>
                <input type="number" id="editTotalQuantity" min="1">

                <label>每個用戶使用次數：</label>
                <input type="number" id="editUserLimit" min="1">

                <label>生效時間：</label>
                <input type="datetime-local" id="editStartTime">

                <label>過期時間：</label>
                <input type="datetime-local" id="editEndTime">

                <label>適用商品：</label>
                <input type="text" id="editApplicableProducts">

                <label>適用商品組合：</label>
                <input type="text" id="editApplicableBundle">

                <label>是否可與其他優惠併用：</label>
                <select id="editStackable">
                    <option value="yes">是</option>
                    <option value="no">否</option>
                </select>

                <label>最低消費金額：</label>
                <input type="number" id="editMinSpend" min="0">

                <br><br>
                <button type="button" id="saveEditCoupon">儲存</button>
                <button type="button" id="cancelEditModal">取消</button>
            </form>
        </div>
    </div>

    <script>

        // 優惠券數量選擇（不限數量時停用輸入框）
        document.getElementById("unlimitedQuantity").addEventListener("change", function () {
            let totalQuantity = document.getElementById("totalQuantity");
            totalQuantity.disabled = this.checked;
            if (this.checked) {
                totalQuantity.value = "";
            }
        });

        //表單提交與驗證
        document.addEventListener("DOMContentLoaded", function () {
            console.log("📢 DOM 已載入！");

            // 取得 DOM 元素
            const addCouponBtn = document.getElementById("addCouponBtn");
            const modalOverlay = document.getElementById("modalOverlay");
            const closeModalBtn = document.getElementById("closeModal");
            const cancelBtn = document.getElementById("cancelModal");
            const submitBtn = document.getElementById("submitCoupon");
            const couponTableBody = document.getElementById("couponTableBody");

            const couponType = document.getElementById("couponType");
            const issueTypeField = document.getElementById("issueTypeField");
            const totalQuantity = document.getElementById("totalQuantity");
            const unlimitedQuantity = document.getElementById("unlimitedQuantity");
            const minSpendField = document.getElementById("minSpendField");
            const applicableProductsField = document.getElementById("applicableProductsField");
            const applicableBundleField = document.getElementById("applicableBundleField");
            const isFlashSaleField = document.getElementById("isFlashSaleField");
            const flashFrequencyField = document.getElementById("flashFrequencyField");
            const frequencyType = document.getElementById("frequencyType");
            const customFrequencyFields = document.getElementById("customFrequencyFields");
            const weeklyFrequencyFields = document.getElementById("weeklyFrequencyFields");
            const monthlyFrequencyFields = document.getElementById("monthlyFrequencyFields");

            let allCoupons = []; // 優惠券陣列

            // ✅ **顯示 Modal**
            if (addCouponBtn && modalOverlay) {
                addCouponBtn.addEventListener("click", function () {
                    console.log("📢 新增優惠券按鈕被點擊！");
                    modalOverlay.style.display = "flex";
                    modalOverlay.style.visibility = "visible";
                });
            } else {
                console.error("❌ 找不到 `addCouponBtn` 或 `modalOverlay`，請檢查 HTML 結構。");
            }

            // ✅ **關閉 Modal**
            function closeModal() {
                modalOverlay.style.display = "none";
            }
            closeModalBtn?.addEventListener("click", closeModal);
            cancelBtn?.addEventListener("click", closeModal);

            // ✅ **處理優惠券類型變更**
            couponType.addEventListener("change", function () {
                issueTypeField?.classList.add("hidden");
                minSpendField?.classList.add("hidden");
                applicableProductsField?.classList.add("hidden");
                applicableBundleField?.classList.add("hidden");
                isFlashSaleField?.classList.add("hidden");
                flashFrequencyField?.classList.add("hidden");
                customFrequencyFields?.classList.add("hidden");
                weeklyFrequencyFields?.classList.add("hidden");
                monthlyFrequencyFields?.classList.add("hidden");

                switch (couponType.value) {
                    case "固定發放特定優惠券":
                        issueTypeField?.classList.remove("hidden");
                        minSpendField?.classList.remove("hidden");
                        break;
                    case "限量領取優惠券":
                    case "滿額折扣":
                        minSpendField?.classList.remove("hidden");
                        break;
                    case "商品專屬折扣":
                        applicableProductsField?.classList.remove("hidden");
                        break;
                    case "組合折扣":
                        applicableBundleField?.classList.remove("hidden");
                        break;
                    case "限時快閃優惠":
                        isFlashSaleField?.classList.remove("hidden");
                        flashFrequencyField?.classList.remove("hidden");
                        break;
                }
            });

            // ✅ **監聽 `unlimitedQuantity` 變化**
            unlimitedQuantity?.addEventListener("change", function () {
                totalQuantity.disabled = unlimitedQuantity.checked;
                if (unlimitedQuantity.checked) {
                    totalQuantity.value = "";
                }
            });

            // ✅ **提交優惠券**
            submitBtn?.addEventListener("click", function (event) {
                event.preventDefault();  // 阻止表單預設提交行為

                let couponName = document.getElementById("couponName").value.trim();
                let discountValue = parseFloat(document.getElementById("discountValue").value);
                let startTime = document.getElementById("startTime").value;
                let endTime = document.getElementById("endTime").value;

                if (!couponName || isNaN(discountValue) || discountValue <= 0 || discountValue > 10000 || !startTime || !endTime || Date.parse(startTime) >= Date.parse(endTime)) {
                    alert("❌ 請輸入有效資訊");
                    return;
                }

                let totalQuantityValue = unlimitedQuantity.checked ? "不限" : parseInt(totalQuantity.value) || "---";
                let couponCodes = totalQuantityValue === "不限" ? [] : Array.from({ length: totalQuantityValue }, generateCouponCode);

                let newCoupon = {
                    name: couponName,
                    description: (document.getElementById("couponDescription") && document.getElementById("couponDescription").value.trim()) || "---", // 防止 null 或 undefined
                    discountType: (document.getElementById("discountType") && document.getElementById("discountType").value.trim()) || "---", // 防止 null 或 undefined
                    discountValue: discountValue || 0, // 確保有數值
                    totalQuantity: totalQuantityValue || 0, // 確保有數值
                    userLimit: parseInt(document.getElementById("userLimit")?.value) || 1, // 預設為 1
                    startTime: startTime || "無開始時間", // 確保有值
                    endTime: endTime || "無結束時間", // 確保有值
                    stackable: document.getElementById("stackable")?.value || "否", // 預設為「否」
                    minSpend: (document.getElementById("minSpend") && document.getElementById("minSpend").value.trim()) || "---", // 處理 minSpend 為空的情況
                    status: getCouponStatus(startTime, endTime), // 根據 startTime 和 endTime 設定
                    couponCodes: couponCodes || [], // 確保 couponCodes 至少是一個空陣列
                    issueType: (document.getElementById("issueType") && document.getElementById("issueType").value.trim()) || "---", // 如果沒有填寫則用 "---"
                    target: (document.getElementById("target") && document.getElementById("target").value.trim()) || "---", // 如果沒有填寫則用 "---"
                    applicableProducts: (document.getElementById("applicableProducts") && document.getElementById("applicableProducts").value.trim()) || "---", // 如果沒有填寫則用 "---"
                    applicableBundle: (document.getElementById("applicableBundle") && document.getElementById("applicableBundle").value.trim()) || "---", // 如果沒有填寫則用 "---"
                    //flashFrequencyField: (document.getElementById("flashFrequencyField") && document.getElementById("flashFrequencyField").value.trim()) || "---", // 如果沒有填寫則用 "---"
                };

                allCoupons.push(newCoupon);
                renderCoupons();
                document.getElementById("couponForm").reset();
                closeModal();
                alert("✅ 優惠券新增成功！");
            });

            // ✅ **渲染優惠券列表**
            function renderCoupons(coupons = allCoupons) {
                couponTableBody.innerHTML = coupons.length ? "" : `<tr><td colspan="19">❌ 目前沒有優惠券</td></tr>`;

                coupons.forEach((coupon, index) => {
                    let row = document.createElement("tr");
                    row.innerHTML = `
                <td>${index + 1}</td>
                <td>${coupon.name}</td>
                <td>${coupon.description}</td>
                <td>${coupon.type}</td>
                <td>${coupon.discountType}</td>
                <td>${coupon.discountValue}</td>
                <td>${coupon.issueType}</td>
                <td>${coupon.totalQuantity}</td>
                <td>${coupon.userLimit}</td>
                <td>${coupon.startTime}</td>
                <td>${coupon.endTime}</td>
                <td>${coupon.target}</td>
                <td>${coupon.stackable}</td>
                <td>${coupon.minSpend}</td>
                <td>${coupon.applicableProducts}</td>
                <td>${coupon.applicableBundle}</td>
                <td>${coupon.flashFrequencyField}</td>
                <td>${coupon.status}</td>

                <td>
                    <button class="editBtn" data-index="${index}">✏️ 編輯</button>
                    <button class="viewCodesBtn">🔍 優惠碼</button>
                    <button class="deleteBtn" data-index="${index}">🗑️ 刪除</button>
                </td>
            `;


                    row.querySelector(".deleteBtn").addEventListener("click", function () {
                        if (confirm("確定要刪除此優惠券？")) {
                            allCoupons.splice(index, 1);
                            renderCoupons();
                        }
                    });

                    couponTableBody.appendChild(row);
                });
            }

            // ✅ **初始化優惠券**
            renderCoupons();
        });

        // **其他函數**
        function generateCouponCode() {
            return "C" + Math.random().toString(36).substr(2, 8).toUpperCase();
        }

        function getCouponStatus(start, end) {
            let now = new Date();
            let startDate = new Date(start);
            let endDate = new Date(end);

            if (isNaN(startDate) || isNaN(endDate)) return "未知";
            if (now < startDate) return "未開始";
            if (now > endDate) return "已過期";
            return "啟用中";
        }


        // 根據優惠券類型動態顯示相關欄位
        function toggleFields() {
            const couponType = document.getElementById('couponType').value;

            // 隱藏所有額外欄位
            document.getElementById('minSpendField').classList.add('hidden');
            document.getElementById('applicableProductsField').classList.add('hidden');
            document.getElementById('applicableBundleField').classList.add('hidden');
            document.getElementById('isFlashSaleField').classList.add('hidden');
            document.getElementById('flashFrequencyField').classList.add('hidden');

            // 根據選擇顯示對應欄位
            if (couponType === '固定發放特定優惠券' || couponType === '限量領取優惠券' || couponType === '滿額折扣') {
                document.getElementById('minSpendField').classList.remove('hidden');
            }
            if (couponType === '商品專屬折扣') {
                document.getElementById('applicableProductsField').classList.remove('hidden');
            }
            if (couponType === '組合折扣') {
                document.getElementById('applicableBundleField').classList.remove('hidden');
            }
            if (couponType === '限時快閃優惠') {
                document.getElementById('isFlashSaleField').classList.remove('hidden');
                document.getElementById('flashFrequencyField').classList.remove('hidden');
            }
        }

        // 根據選擇的限時頻率顯示自定義頻率設置
        function toggleFrequencyFields() {
            const frequencyType = document.getElementById('frequencyType').value;
            document.getElementById('customFrequencyFields').classList.add('hidden');
            document.getElementById('weeklyFrequencyFields').classList.add('hidden');
            document.getElementById('monthlyFrequencyFields').classList.add('hidden');

            if (frequencyType === 'custom') {
                document.getElementById('customFrequencyFields').classList.remove('hidden');
            } else if (frequencyType === 'weekly') {
                document.getElementById('weeklyFrequencyFields').classList.remove('hidden');
            } else if (frequencyType === 'monthly') {
                document.getElementById('monthlyFrequencyFields').classList.remove('hidden');
            }
        }

        function editCoupon(index) {
            let coupon = allCoupons[index];
            let modalOverlay = document.getElementById("editModalOverlay");
            let saveEditBtn = document.getElementById("saveEditCoupon"); // 使用正確的按鈕

            // **將資料填入 Modal**
            document.getElementById("editCouponName").value = coupon.name;
            document.getElementById("editCouponDescription").value = coupon.description;
            document.getElementById("editDiscountType").value = coupon.discountType;
            document.getElementById("editDiscountValue").value = coupon.discountValue;
            document.getElementById("editIssueType").value = coupon.issueType;
            document.getElementById("editTotalQuantity").value = coupon.totalQuantity;
            document.getElementById("editUserLimit").value = coupon.userLimit;
            document.getElementById("editStartTime").value = coupon.startTime;
            document.getElementById("editEndTime").value = coupon.endTime;
            document.getElementById("editApplicableProducts").value = coupon.applicableProducts;
            document.getElementById("editApplicableBundle").value = coupon.applicableBundle;
            document.getElementById("editStackable").value = coupon.stackable;
            document.getElementById("editMinSpend").value = coupon.minSpend;

            // **開啟 Modal**
            modalOverlay.style.visibility = "visible";
            modalOverlay.style.display = "flex";

            // **先移除之前的事件監聽，避免多次執行**
            saveEditBtn.replaceWith(saveEditBtn.cloneNode(true));
            saveEditBtn = document.getElementById("saveEditCoupon"); // 重新取得按鈕

            saveEditBtn.addEventListener("click", function (event) {
                event.preventDefault(); // 防止表單預設提交行為

                // **更新優惠券資料**
                allCoupons[index] = {
                    ...coupon,  // 保留原本資料
                    name: document.getElementById("editCouponName").value.trim(),
                    description: document.getElementById("editCouponDescription").value.trim(),
                    discountType: document.getElementById("editDiscountType").value.trim(),
                    discountValue: parseFloat(document.getElementById("editDiscountValue").value),
                    issueType: document.getElementById("editIssueType").value.trim(),
                    totalQuantity: parseInt(document.getElementById("editTotalQuantity").value.trim()) || "---",
                    userLimit: parseInt(document.getElementById("editUserLimit").value.trim()) || 1,
                    startTime: document.getElementById("editStartTime").value,
                    endTime: document.getElementById("editEndTime").value,
                    applicableProducts: document.getElementById("editApplicableProducts").value.trim(),
                    applicableBundle: document.getElementById("editApplicableBundle").value.trim(),
                    stackable: document.getElementById("editStackable").value,
                    minSpend: parseFloat(document.getElementById("editMinSpend").value.trim()) || "---",
                    status: coupon.status, // 保留狀態欄位
                    flashFrequencyField: document.getElementById("editFlashFrequencyField").value.trim() || "---", // 假設這是你漏掉的欄位
                    target: document.getElementById("editTarget").value.trim() || "---"  // 假設這是你漏掉的欄位
                };

                // **重新渲染表格**
                renderCoupons();

                // **關閉 Modal**
                modalOverlay.style.visibility = "hidden";
                modalOverlay.style.display = "none";
            });
        }


        // **篩選優惠券**
        buttons.forEach(button => {
            button.addEventListener("click", function () {
                const filterType = button.innerText.trim();
                if (filterType === "全部") {
                    renderCoupons();
                } else {
                    const filteredCoupons = allCoupons.filter(coupon => coupon.type === filterType);
                    renderCoupons(filteredCoupons);
                }
            });
        });


        function deleteRow(index) {
            if (confirm("確定要刪除此優惠券？")) {
                allCoupons.splice(index, 1); // 從陣列刪除
                renderCoupons(); // 重新渲染表格
            }
        }

        // **格式化時間（避免 datetime-local 格式錯誤）**
        function formatDateTime(dateTimeStr) {
            if (!dateTimeStr) return "";
            let date = new Date(dateTimeStr);
            return isNaN(date.getTime()) ? "" : date.toISOString().slice(0, 16);
        }

        // **保存編輯**
        document.getElementById("saveEditCoupon").addEventListener("click", function () {
            if (!editingRow) return;
            let cells = editingRow.getElementsByTagName("td");

            cells[1].innerText = document.getElementById("editCouponName").value;
            cells[2].innerText = document.getElementById("editCouponDescription").value;
            cells[4].innerText = document.getElementById("editDiscountType").value;
            cells[5].innerText = document.getElementById("editDiscountValue").value;
            cells[6].innerText = document.getElementById("editIssueType").value;
            cells[7].innerText = document.getElementById("editTotalQuantity").value;
            cells[8].innerText = document.getElementById("editUserLimit").value;
            cells[9].innerText = document.getElementById("editStartTime").value;
            cells[10].innerText = document.getElementById("editEndTime").value;
            cells[13].innerText = document.getElementById("editApplicableProducts").value;
            cells[14].innerText = document.getElementById("editApplicableBundle").value;
            cells[15].innerText = document.getElementById("editStackable").value;
            cells[16].innerText = document.getElementById("editMinSpend").value;

            closeEditModal();
        });

        // **關閉編輯 Modal**
        document.getElementById("closeEditModal").addEventListener("click", closeEditModal);
        document.getElementById("cancelEditModal").addEventListener("click", closeEditModal);

        function closeEditModal() {
            document.getElementById("editModalOverlay").style.display = "none";
        }

        // **確保「查看優惠碼」按鈕正確綁定**
        document.addEventListener("click", function (event) {
            if (event.target.classList.contains("viewCodesBtn")) {
                let row = event.target.closest("tr");
                let codes = row.dataset.couponCodes ? JSON.parse(row.dataset.couponCodes) : [];

                if (codes.length > 0) {
                    let codeList = codes.map((code, index) => `<li>${index + 1}. ${code}</li>`).join("");
                    document.getElementById("couponCodeList").innerHTML = `<ul>${codeList}</ul>`;
                    document.getElementById("codeModalOverlay").style.display = "flex";
                } else {
                    alert("此優惠券為不限量發放");
                }
            }
        });

    </script>
</body>

</html>