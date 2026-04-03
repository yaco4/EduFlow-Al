<!-- checkout.php -->
<!DOCTYPE html>
<html lang="zh-TW">
<head>
  <meta charset="UTF-8" />
  <title>確認結帳</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <style>
    body {
      background: linear-gradient(to right, #f3f4f6, #e2e8f0);
      font-family: "Segoe UI", "Helvetica Neue", sans-serif;
      color: #333;
      padding: 2rem;
    }
    h3 { font-weight: 700; margin-bottom: 1.5rem; color: #2c3e50; }
    .required { color: #e74c3c; font-weight: bold; }

    #cartList {
      background: #fff;
      border-radius: 12px;
      padding: 1.5rem;
      box-shadow: 0 4px 10px rgba(0, 0, 0, 0.08);
      margin-bottom: 2rem;
    }
    .cart-item {
      border-bottom: 1px dashed #ccc;
      padding: 1rem 0;
      display: flex;
      justify-content: space-between;
      gap: 12px;
    }
    .cart-item:last-child { border-bottom: none; }

    form {
      background: #ffffff;
      padding: 2rem;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }
    label { font-weight: 600; margin-bottom: 0.5rem; }
    .form-control, .form-select {
      border-radius: 8px;
      border: 1px solid #ced4da;
      padding: 0.6rem;
      font-size: 1rem;
      transition: border-color 0.3s;
    }
    .form-control:focus, .form-select:focus {
      border-color: #3498db;
      box-shadow: 0 0 0 0.15rem rgba(52, 152, 219, 0.2);
    }
    .btn {
      padding: 0.7rem 1.4rem;
      border-radius: 8px;
      font-weight: 600;
      font-size: 1rem;
    }
    .btn-primary { background-color: #3498db; border-color: #3498db; }
    .btn-primary:hover { background-color: #2980b9; }
    .btn-secondary { background-color: #95a5a6; border-color: #95a5a6; }
    .btn-secondary:hover { background-color: #7f8c8d; }

    .text-end strong { font-size: 1.1rem; display: inline-block; margin-bottom: 0.3rem; }
    #orderId { font-weight: bold; color: #3498db; font-size: 1.1rem; }
    .muted-tip { color: #6b7280; font-size: 0.9rem; }
  </style>
</head>

<body class="p-4">
  <h3>購買明細</h3>
  <p>訂單編號：<span id="orderId"></span></p>

  <div id="cartList"></div>

  <hr />

  <form id="checkoutForm">
    <div class="mb-3">
      <label>優惠券</label>
      <select class="form-select" name="coupon" id="couponSelect">
        <option value="">請選擇優惠券</option>
      </select>
      <div class="muted-tip mt-1">系統只會顯示「未使用、啟用中、有效期內、符合最低消費」的優惠券。</div>
    </div>

    <div class="mb-3">
      <label>訂購人姓名 <span class="required">*必填</span></label>
      <input type="text" class="form-control" name="name" required />
    </div>

    <div class="mb-3">
      <label>訂購人 E-mail <span class="required">*必填</span></label>
      <input type="email" class="form-control" name="email" required />
    </div>

    <div class="mb-3">
      <label>選擇付款方式：<span class="required">*必填</span></label><br />
      <input type="radio" name="payment" value="bank" required /> 轉帳
      <input type="radio" name="payment" value="linepay" /> LINE Pay
    </div>

    <div class="text-end">
      <strong>原始總金額：<span id="originalAmount">0</span></strong><br />
      <strong>折抵金額：<span id="discountAmount">0</span></strong><br />
      <strong>應付金額：<span id="finalAmount">0</span></strong>
    </div>

    <div class="mt-3 text-end">
      <button type="button" class="btn btn-secondary" id="btnCancel">取消</button>
      <button type="submit" class="btn btn-primary">確認結帳</button>
    </div>
  </form>

  <script>
    // 取購物車資料
    const cart = JSON.parse(localStorage.getItem("cartData") || "[]");

    // 訂單編號
    function generateOrderId() {
      return "ORD" + Date.now();
    }
    function getOrderId() {
      let id = sessionStorage.getItem("orderId");
      if (!id) {
        id = generateOrderId();
        sessionStorage.setItem("orderId", id);
      }
      return id;
    }

    // 計算購物車總額
    function calcCartTotal() {
      return cart.reduce((sum, item) => {
        const quantity = (item.qty !== undefined ? Number(item.qty) : 1);
        const price = Number(item.price || 0);
        return sum + price * quantity;
      }, 0);
    }

    // 依選到的券計算折扣
    function calcDiscount(total) {
      const select = document.getElementById("couponSelect");
      if (!select || !select.value) return 0;

      const opt = select.options[select.selectedIndex];
      const type = (opt?.dataset?.type || "").toLowerCase(); // fixed / percent
      const val  = parseFloat(opt?.dataset?.value || "0") || 0;

      let discount = 0;

      if (type === "fixed") {
        discount = val;
      } else if (type === "percent") {
        discount = Math.round(total * val / 100);
      } else {
        discount = 0;
      }

      // 折扣不得超過總額
      return Math.max(0, Math.min(discount, total));
    }

    // 載入「結帳可用」優惠券（後端已過濾：未使用/啟用/有效期/最低消費等）
    async function loadAvailableCoupons() {
      const couponSelect = document.getElementById("couponSelect");
      if (!couponSelect) return;

      const total = calcCartTotal();

      // 先清空
      couponSelect.innerHTML = `<option value="">請選擇優惠券</option>`;

      try {
        const res = await fetch(`get_available_coupons.php?total=${encodeURIComponent(total)}`, {
          credentials: "include"
        });

        const coupons = await res.json();

        if (!Array.isArray(coupons) || coupons.length === 0) {
          // 沒有可用券
          return;
        }

        coupons.forEach(c => {
          // 這邊建議 value 用 coup_id（後端最好處理）
          // 同時把 coup_random_number 放在 data-code 方便送單/顯示
          const option = document.createElement("option");
          option.value = c.coup_id; // ✅ 用 ID
          option.dataset.code = c.coup_random_number || "";
          option.dataset.type = c.coup_discount_type || "";
          option.dataset.value = c.coup_discount_value || 0;

          const label = `${c.coup_name} (${c.coup_discount_type === 'percent'
            ? (c.coup_discount_value + '% 折扣')
            : ('折 ' + c.coup_discount_value + ' 元')
          })`;

          option.textContent = label;
          couponSelect.appendChild(option);
        });

      } catch (error) {
        console.error("無法取得優惠券：", error);
      }
    }

    // 顯示購物清單與金額（會一起計算折扣）
    function renderCart() {
      const cartList = document.getElementById("cartList");
      const orderId = getOrderId();
      document.getElementById("orderId").textContent = orderId;

      if (!cartList) return;

      if (!Array.isArray(cart) || cart.length === 0) {
        cartList.innerHTML = "<p>購物車是空的</p>";
        document.getElementById("originalAmount").textContent = 0;
        document.getElementById("discountAmount").textContent = 0;
        document.getElementById("finalAmount").textContent = 0;
        return;
      }

      let html = "";
      cart.forEach(item => {
        const quantity = (item.qty !== undefined ? Number(item.qty) : 1);
        const subtotal = Number(item.price || 0) * quantity;

        html += `
          <div class="cart-item">
            <div>
              <strong>${item.name || ""}</strong><br />
              ${item.time || ""} <br />
              單價: NT$${Number(item.price || 0)} × 數量: ${quantity}
            </div>
            <div class="fw-bold">NT$${subtotal}</div>
          </div>
        `;
      });

      cartList.innerHTML = html;

      const total = calcCartTotal();
      const discount = calcDiscount(total);
      const finalAmount = Math.max(0, total - discount);

      document.getElementById("originalAmount").textContent = total;
      document.getElementById("discountAmount").textContent = discount;
      document.getElementById("finalAmount").textContent = finalAmount;
    }

    // 初始化：載券 → render
    (async function init() {
      await loadAvailableCoupons();
      renderCart();
    })();

    // 取消：清空購物車並跳轉
    document.getElementById("btnCancel").addEventListener("click", () => {
      if (confirm("確定要取消並清空購物車嗎？")) {
        localStorage.removeItem("cartData");
        sessionStorage.removeItem("orderId");
        // ✅ 依你實際首頁調整
        window.location.href = "index.php";
      }
    });

    // 選券變更 → 重新計算
    document.getElementById("couponSelect").addEventListener("change", renderCart);

    // 送出表單
    document.getElementById("checkoutForm").addEventListener("submit", async function (e) {
      e.preventDefault();

      if (!Array.isArray(cart) || cart.length === 0) {
        alert("購物車是空的，無法結帳！");
        return;
      }

      const selectedMethod = document.querySelector('input[name="payment"]:checked');
      if (!selectedMethod) {
        alert("請選擇付款方式");
        return;
      }

      const form = new FormData(this);
      const orderId = getOrderId();

      const originalAmount = calcCartTotal();
      const discountAmount = calcDiscount(originalAmount);
      const finalAmount = Math.max(0, originalAmount - discountAmount);

      // 取選到的券資訊
      const couponSelect = document.getElementById("couponSelect");
      let coupon_id = null;
      let coupon_code = "";
      let coupon_type = "";
      let coupon_value = 0;

      if (couponSelect && couponSelect.value) {
        const opt = couponSelect.options[couponSelect.selectedIndex];
        coupon_id = parseInt(couponSelect.value, 10);
        coupon_code = opt?.dataset?.code || "";
        coupon_type = opt?.dataset?.type || "";
        coupon_value = parseFloat(opt?.dataset?.value || "0") || 0;
      }

      const order = {
        orderId,
        name: form.get("name"),
        email: form.get("email"),
        payment: form.get("payment"),

        // ✅ 券資訊：給後端好處理（建議以 coupon_id 為準）
        coupon: {
          coup_id: coupon_id,
          coup_random_number: coupon_code,
          coup_discount_type: coupon_type,
          coup_discount_value: coupon_value
        },

        cart,
        originalAmount,
        discountAmount,
        finalAmount
      };

      try {
        const res = await fetch("submit_order.php", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(order),
          credentials: "include"
        });

        const result = await res.json();

        if (result.success) {
          alert("訂單送出成功！");
          localStorage.removeItem("cartData");
          sessionStorage.removeItem("orderId");
          // ✅ 依你實際成功頁調整
          window.location.href = "thankyou.php";
        } else {
          alert("訂單失敗：" + (result.message || "未知錯誤"));
        }
      } catch (error) {
        alert("送出訂單時發生錯誤：" + error.message);
      }
    });
  </script>
</body>
</html>
