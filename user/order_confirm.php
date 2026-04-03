<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 登入檢查
if (empty($_SESSION['mem_id'])) {
    header('Location: index.php');
    exit;
}

$mem_id = (int)$_SESSION['mem_id'];

/** 產生訂單編號：ORD + 年月日時分秒 + 3 碼亂數 */
function generate_order_number(): string {
    return 'ORD' . date('YmdHis') . mt_rand(100, 999);
}

// 本頁產生的訂單編號（之後送到後端）
$orderNumber = generate_order_number();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8">
  <title>訂單確認｜一課搞定</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    body{
      font-family:system-ui,-apple-system,"Noto Sans TC",Segoe UI,Roboto;
      margin:0;
      background:#f3f4f6;
      color:#111827;
    }
    .wrap{
      max-width:820px;
      margin:60px auto;
      padding:24px 28px 32px;
      background:#fff;
      border-radius:18px;
      box-shadow:0 10px 30px rgba(15,23,42,.12);
    }
    h1{
      margin:0 0 6px;
      font-size:1.6rem;
    }
    .muted{color:#6b7280;font-size:.95rem;}
    .section-title{
      margin-top:20px;
      margin-bottom:4px;
      font-weight:700;
      font-size:1rem;
    }
    .list{
      margin-top:8px;
      border-top:1px dashed #e5e7eb;
      padding-top:10px;
    }
    .row{
      display:flex;
      justify-content:space-between;
      padding:6px 0;
      font-size:.95rem;
    }
    .sum{
      font-weight:800;
      margin-top:10px;
      font-size:1.05rem;
    }
    .info-line{
      margin-top:4px;
      font-size:.9rem;
      color:#4b5563;
    }
    .info-line strong{color:#111827;}
    .tag{
      display:inline-block;
      margin-left:6px;
      padding:2px 8px;
      border-radius:999px;
      background:#e5e7eb;
      font-size:.8rem;
      color:#374151;
    }
    .btn{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      margin-top:20px;
      padding:10px 20px;
      border-radius:999px;
      background:#4f46e5;
      color:#fff;
      text-decoration:none;
      font-weight:700;
      border:none;
      cursor:pointer;
      font-size:.95rem;
    }
    .btn[disabled]{
      opacity:.6;
      cursor:not-allowed;
    }
    .btn:focus-visible{
      outline:2px solid #1d4ed8;
      outline-offset:2px;
    }
    .status-line{
      margin-top:12px;
      font-size:.95rem;
      color:#16a34a;
      font-weight:600;
    }
    .error-line{
      margin-top:12px;
      font-size:.9rem;
      color:#b91c1c;
      font-weight:600;
    }
    .survey-summary{
      margin-top:8px;
      border-radius:12px;
      border:1px solid #e5e7eb;
      background:#f9fafb;
      padding:10px 12px;
      max-height:260px;
      overflow-y:auto;
      font-size:.9rem;
    }
    .survey-item{
      margin-bottom:8px;
    }
    .survey-q{
      font-weight:600;
      color:#374151;
    }
    .survey-a{
      margin-left:6px;
      color:#111827;
    }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>購買明細</h1>
    <p class="info-line">
      <strong>訂單編號：</strong>
      <span id="ordId"><?php echo htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8'); ?></span>
    </p>
    <p class="muted">請再次確認課程與付款資訊，若無誤即可送出訂單與問卷。</p>

    <div class="section-title">一、課程清單</div>
    <div id="cartView" class="list"></div>

    <div class="sum">
      應付金額：<span id="sum">NT$ 0</span>
      <span id="couponTag" class="tag" style="display:none;">已套用優惠券</span>
    </div>
    <div id="couponInfo" class="info-line"></div>

    <div class="section-title">二、付款方式</div>
    <div id="payInfo" class="info-line">尚未選擇付款方式</div>

    <div class="section-title">三、問卷摘要</div>
    <div id="surveyInfo" class="info-line"></div>
    <div id="surveySummary" class="survey-summary" style="display:none;"></div>

    <div id="statusMsg" class="status-line" style="display:none;"></div>
    <div id="errorMsg"  class="error-line"  style="display:none;"></div>

    <button class="btn" id="btnSubmit" type="button">
      確認送出訂單與問卷（示範）
    </button>
  </div>

  <script>
    const API_URL = 'api/submit_voice_order.php';
    const ORDER_NUMBER = <?php echo json_encode($orderNumber, JSON_UNESCAPED_UNICODE); ?>;

    function money(n){ return 'NT$ ' + (n||0).toLocaleString('zh-TW'); }

    function speak(text, onend){
      if(!('speechSynthesis' in window)){
        console.warn('此瀏覽器不支援語音合成');
        onend && onend();
        return;
      }
      if(!text || typeof text !== 'string'){
        onend && onend();
        return;
      }
      const u = new SpeechSynthesisUtterance(text);
      u.lang  = 'zh-TW';
      u.rate  = 1.0;
      u.pitch = 1.0;
      if(onend) u.onend = onend;
      speechSynthesis.cancel();
      speechSynthesis.speak(u);
    }

    function listenOnce(onText){
      const Cls = window.SpeechRecognition || window.webkitSpeechRecognition;
      if(!Cls){
        alert('此瀏覽器不支援語音辨識，請改用按鈕送出訂單。');
        return;
      }
      const r = new Cls();
      r.lang = 'zh-TW';
      r.interimResults = false;
      r.maxAlternatives = 1;
      r.onresult = e => {
        const t = e.results[0][0].transcript.trim();
        console.log('[order_confirm] user said:', t);
        onText && onText(t);
      };
      r.onerror = e => {
        console.error('語音辨識錯誤：', e);
        speak('不好意思，剛剛沒有聽清楚。若要送出訂單，可以按下畫面中的確認送出按鈕。');
      };
      r.start();
    }

    const cart         = JSON.parse(localStorage.getItem('cartData') || '[]');
    const couponStored = JSON.parse(localStorage.getItem('voice_selected_coupon') || 'null');
    const payMethodStr = localStorage.getItem('voice_pay_method') || '';
    const surveyStored = JSON.parse(localStorage.getItem('voice_survey_answers') || 'null');

    const cartView      = document.getElementById('cartView');
    const sumEl         = document.getElementById('sum');
    const couponTagEl   = document.getElementById('couponTag');
    const couponInfoEl  = document.getElementById('couponInfo');
    const payInfoEl     = document.getElementById('payInfo');
    const surveyInfoEl  = document.getElementById('surveyInfo');
    const surveySummary = document.getElementById('surveySummary');
    const statusMsgEl   = document.getElementById('statusMsg');
    const errorMsgEl    = document.getElementById('errorMsg');
    const btnSubmit     = document.getElementById('btnSubmit');

    let originalTotal   = 0;
    let finalTotal      = 0;
    let orderSubmitted  = false;

    // 只有「真的有使用」的優惠券才會被視為有效
    let effectiveCoupon = null;

    function renderCart(){
      let total = 0;
      cartView.innerHTML = '';
      if(!cart.length){
        cartView.innerHTML = '<div class="row"><div>購物車目前為空，請回前頁重新選課。</div></div>';
        return;
      }
      for(const it of cart){
        const sub = (it.price||0)*(it.qty||1);
        total += sub;
        const row = document.createElement('div');
        row.className = 'row';
        row.innerHTML =
          `<div>${it.name} x${it.qty}</div>
           <div>${money(it.price||0)}</div>`;
        cartView.appendChild(row);
      }
      originalTotal = total;
    }

    function applyCouponInfo(){
      let total = originalTotal;
      effectiveCoupon = null;

      if(couponStored && couponStored.used){
        couponTagEl.style.display = 'inline-block';

        const discount = Number(couponStored.discount || 0);
        if(couponStored.final_total){
          total = Number(couponStored.final_total);
        }else{
          total = Math.max(0, total - discount);
        }

        couponInfoEl.innerHTML =
          `已套用優惠券 <strong>${couponStored.name || ''}</strong>，折抵 <strong>${money(discount)}</strong>。`;

        effectiveCoupon = {
          id      : couponStored.coupon_id || null,
          code    : couponStored.name || '',
          discount: discount
        };
      }else{
        couponTagEl.style.display = 'none';
        couponInfoEl.textContent  = '本次未使用優惠券。';
      }

      finalTotal = total;
      sumEl.textContent = money(finalTotal);
    }

    function renderPayMethod(){
      let text = '尚未選擇付款方式';
      if(payMethodStr === 'LINE_PAY'){
        text = '您選擇的付款方式為：LINE Pay（示範）。';
      }else if(payMethodStr === 'TRANSFER'){
        text = '您選擇的付款方式為：轉帳匯款（示範）。';
      }
      payInfoEl.textContent = text;
    }

    function renderSurveySummary(){
      if(!surveyStored || !Array.isArray(surveyStored.questions) || !Array.isArray(surveyStored.answers)){
        surveyInfoEl.textContent = '目前沒有問卷資料。';
        surveySummary.style.display = 'none';
        return;
      }
      const qs = surveyStored.questions;
      const ans = surveyStored.answers;
      if(!qs.length){
        surveyInfoEl.textContent = '目前沒有問卷資料。';
        surveySummary.style.display = 'none';
        return;
      }

      surveyInfoEl.textContent = '以下為您剛剛填寫的問卷紀錄：';
      surveySummary.innerHTML = '';
      surveySummary.style.display = 'block';

      ans.forEach((item, idx)=>{
        const q = qs.find(x => (x.id || x.que_id || (idx+1)) === item.question_id) || qs[idx] || {};
        const div = document.createElement('div');
        div.className = 'survey-item';
        div.innerHTML =
          `<span class="survey-q">Q${idx+1}：${q.text || ''}</span>
           <span class="survey-a">您的回答：${item.answer || ''}</span>`;
        surveySummary.appendChild(div);
      });
    }

    function buildSurveyPayloadForApi(){
      if(!surveyStored || !Array.isArray(surveyStored.questions) || !Array.isArray(surveyStored.answers)){
        return [];
      }
      const qs  = surveyStored.questions;
      const ans = surveyStored.answers;
      const out = [];
      ans.forEach((item, idx)=>{
        const q = qs.find(x => (x.id || x.que_id || (idx+1)) === item.question_id) || qs[idx] || {};
        const queId = q.que_id || item.que_id || item.question_id || 0;
        const surId = q.sur_id || item.sur_id || 0;
        if(!queId || !surId) return;
        out.push({
          que_id: queId,
          sur_id: surId,
          answer: item.answer
        });
      });
      return out;
    }

    function buildOrderDetailsForApi(){
      return cart.map((it, idx)=>{
        const qty  = Number(it.qty || 1);
        const price = Number(it.price || 0);
        const subtotal = qty * price;
        return {
          id      : String(it.cour_id || (idx+1)),
          cour_id : it.cour_id || null,
          name    : it.name || '',
          time    : it.time || '',
          price   : price,
          quantity: qty,
          subtotal: subtotal
        };
      });
    }

    function getOrderSummaryText(){
      if(!cart.length){
        return '目前沒有任何課程在訂單中。';
      }
      const count = cart.length;
      const total = finalTotal || originalTotal || 0;
      const payText = (payMethodStr === 'LINE_PAY')
        ? '付款方式為 LINE Pay。'
        : (payMethodStr === 'TRANSFER'
            ? '付款方式為轉帳匯款。'
            : '付款方式尚未選擇（示範假設已選擇）。');

      const itemsText = cart.map((item, i)=>{
        const sub = (item.price||0)*(item.qty||1);
        return `第 ${i+1} 門課：${item.name}，數量 ${item.qty}，小計 ${sub} 元。`;
      }).join(' ');

      const surveyText = (surveyStored && surveyStored.answers && surveyStored.answers.length)
        ? '您已完成相關課程問卷。'
        : '本次無問卷資料。';

      return `訂單編號為 ${ORDER_NUMBER}。目前訂單共有 ${count} 門課程，應付金額為新台幣 ${total} 元。${payText}${surveyText}${itemsText}`;
    }

    function askSubmitOrder(){
      const askText = '若以上內容都沒有問題，請問要送出訂單與問卷審核嗎？您可以說：確認送出，或是說：先不要。';
      speak(askText, () => {
        listenOnce(handleSubmitVoice);
      });
    }

    function handleSubmitVoice(text){
      if(orderSubmitted) return;
      const t = text.replace(/\s/g,'').toLowerCase();

      if(t.includes('確認') || t.includes('送出') || t.includes('沒問題') || t.includes('要') || t.includes('是')){
        submitOrder(true);
        return;
      }

      if(t.includes('不要') || t.includes('先不要') || t.includes('取消') || t.includes('等一下')){
        speak('好的，本次尚未送出訂單。若之後要送出，可以按下畫面中的確認送出按鈕。');
        return;
      }

      speak('不好意思，沒有聽清楚您的意思。若要送出訂單，可以按下確認送出訂單與問卷的按鈕。');
    }

    async function submitOrder(fromVoice){
      if(orderSubmitted) return;
      if(!cart.length){
        alert('目前沒有任何課程，無法送出訂單。');
        return;
      }

      orderSubmitted = true;
      btnSubmit.disabled = true;
      errorMsgEl.style.display = 'none';
      statusMsgEl.style.display = 'none';

      let paymentMethod = 'transfer';
      if(payMethodStr === 'LINE_PAY'){
        paymentMethod = 'linepay';
      }

      const surveyPayload = buildSurveyPayloadForApi();
      const orderDetails  = buildOrderDetailsForApi();

      const couponCode  = effectiveCoupon ? (effectiveCoupon.code || '') : '';
      const discount    = effectiveCoupon ? Number(effectiveCoupon.discount || 0) : 0;
      const couponId    = effectiveCoupon && effectiveCoupon.id ? Number(effectiveCoupon.id) : null;
      const finalAmount = finalTotal || originalTotal || 0;

      const orderData = {
        orderNumber  : ORDER_NUMBER,
        paymentMethod: paymentMethod,
        orderDetails : orderDetails,
        couponCode   : couponCode,
        discount     : discount,
        finalAmount  : finalAmount,
        couponId     : couponId
      };

      const payload = {
        answers  : surveyPayload,
        orderData: orderData
      };

      try{
        const res = await fetch(API_URL, {
          method:'POST',
          headers:{'Content-Type':'application/json'},
          body: JSON.stringify(payload)
        });
        const text = await res.text();
        let data;
        try{
          data = JSON.parse(text);
        }catch(e){
          throw new Error('回傳內容不是合法 JSON：' + text);
        }

        if(!data || !data.success){
          throw new Error(data.message || '未知錯誤');
        }

        const ordId = data.mem_ord_id || ORDER_NUMBER;

        statusMsgEl.style.display = 'block';
        statusMsgEl.textContent   = '訂單與問卷已送出審核，訂單編號：' + ordId;

        localStorage.removeItem('cartData');
        // 視需求決定是否在此清除 voice_selected_coupon 等

        const speakText = fromVoice
          ? `已為您送出訂單與問卷審核，訂單送出成功，訂單編號為 ${ordId}，感謝您的預約。`
          : `訂單與問卷已送出審核，訂單送出成功，訂單編號為 ${ordId}，感謝您的預約。`;

        speak(speakText);

      }catch(e){
        console.error('[submitOrder] error', e);
        orderSubmitted = false;
        btnSubmit.disabled = false;
        errorMsgEl.style.display = 'block';
        errorMsgEl.textContent   = '訂單送出失敗：' + e.message;
        speak('很抱歉，訂單送出時發生問題，請稍後再試。');
      }
    }

    function init(){
      renderCart();
      applyCouponInfo();
      renderPayMethod();
      renderSurveySummary();

      if(!cart.length){
        speak('目前沒有任何課程在訂單中，請回到課程頁重新選課。');
        btnSubmit.disabled = true;
        return;
      }

      const summary = getOrderSummaryText();
      speak(summary, askSubmitOrder);
    }

    btnSubmit.addEventListener('click', () => {
      submitOrder(false);
    });

    init();
  </script>
</body>
</html>
