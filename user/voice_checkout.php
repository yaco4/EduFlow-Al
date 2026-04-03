<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 目前登入會員 ID
$mem_id = $_SESSION['mem_id'] ?? 0;

require_once __DIR__ . '/db_config.php';  // 需提供 $conn (mysqli)

$availableCoupons = [];

if ($mem_id && isset($conn) && $conn instanceof mysqli) {

    // 從 coupon_usage + coupon 抓出該會員「可用優惠券」
    $sql = "
        SELECT 
            c.coup_id,
            c.coup_name,
            c.coup_discount_type,
            c.coup_discount_value,
            c.coup_effective_time,
            c.coup_expiration_time
        FROM coupon_usage u
        JOIN coupon c ON c.coup_id = u.coup_id
        WHERE 
            u.mem_id = ?
            AND u.usage_status = 0
            AND c.coup_state = 0
            AND NOW() BETWEEN c.coup_effective_time AND c.coup_expiration_time
        ORDER BY c.coup_expiration_time ASC
    ";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $mem_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $availableCoupons[] = [
                'id'    => (int)$row['coup_id'],
                'name'  => $row['coup_name'],
                'type'  => $row['coup_discount_type'],   // fixed / percent
                'value' => (float)$row['coup_discount_value'],
                'start' => $row['coup_effective_time'],
                'end'   => $row['coup_expiration_time'],
            ];
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>結帳｜一課搞定</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <style>
    body{
      font-family:system-ui,-apple-system,"Noto Sans TC",Segoe UI,Roboto;
      margin:0;
      background:#f8fafc;
      color:#111;
    }
    .wrap{
      max-width:720px;
      margin:60px auto;
      padding:20px;
      background:#fff;
      border-radius:16px;
      box-shadow:0 8px 24px rgba(0,0,0,.08);
    }
    h1{margin:0 0 10px}
    .muted{color:#64748b}
    .list{
      margin-top:12px;
      border-top:1px dashed #e5e7eb;
      padding-top:12px;
    }
    .row{
      display:flex;
      justify-content:space-between;
      padding:6px 0;
    }
    .sum{
      font-weight:800;
      margin-top:10px;
    }
    .info-line{
      margin-top:6px;
      font-size:0.9rem;
      color:#4b5563;
    }
    .info-line strong{color:#111827;}
    .tag{
      display:inline-block;
      margin-left:4px;
      padding:2px 8px;
      border-radius:999px;
      background:#e5e7eb;
      font-size:0.8rem;
      color:#374151;
    }
    .survey-btn{
      margin:4px 6px 0 0;
      padding:6px 10px;
      border-radius:10px;
      border:1px solid #e5e7eb;
      background:#f9fafb;
      cursor:pointer;
      font-size:0.9rem;
    }
    .survey-btn:hover{
      background:#eef2ff;
    }

    /* 問卷聊天紀錄樣式 */
    .survey-log{
      margin-top:12px;
      padding:10px 12px;
      border-radius:12px;
      background:#f9fafb;
      border:1px solid #e5e7eb;
      max-height:260px;
      overflow-y:auto;
      font-size:0.9rem;
    }
    .survey-item{
      margin-bottom:8px;
    }
    .survey-q,
    .survey-a{
      display:inline-block;
      padding:6px 10px;
      border-radius:999px;
    }
    .survey-q{
      background:#e5e7eb;
      margin-right:4px;
    }
    .survey-a{
      background:#4f46e5;
      color:#fff;
      margin-top:2px;
    }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>結帳</h1>
    <!-- ✅ 新增：訂單編號顯示 -->
    <p class="info-line">
      <strong>訂單編號：</strong><span id="orderNo"></span>
    </p>

    <p class="muted">以下為您選購的課程清單：</p>

    <div id="cartView" class="list"></div>

    <div class="sum">
      合計：<span id="sum">NT$ 0</span>
      <span id="couponTag" class="tag" style="display:none;">已套用優惠券</span>
    </div>

    <div id="couponInfo" class="info-line"></div>
    <div id="payInfo" class="info-line"></div>

    <!-- 問卷聊天紀錄區 -->
    <div id="surveyLog" class="survey-log" style="display:none;"></div>

    <!-- 目前這一題顯示區 -->
    <div id="surveyArea" class="info-line" style="margin-top:12px;"></div>
    <div id="surveyOptions" class="list" style="border-top:none;padding-top:4px;"></div>
  </div>

  <script>
    // 從 PHP 注入該會員可用優惠券清單
    const MEMBER_COUPONS = <?php echo json_encode($availableCoupons, JSON_UNESCAPED_UNICODE); ?> || [];
    console.log('[MEMBER_COUPONS]', MEMBER_COUPONS);

    function money(n){ return 'NT$ ' + (n||0).toLocaleString('zh-TW'); }

    // 從 localStorage 撈購物車資料
    const cart = JSON.parse(localStorage.getItem('cartData') || '[]');

    const list = document.getElementById('cartView');
    const sumEl = document.getElementById('sum');
    const couponInfoEl = document.getElementById('couponInfo');
    const payInfoEl = document.getElementById('payInfo');
    const couponTagEl = document.getElementById('couponTag');

    const surveyLog     = document.getElementById('surveyLog');
    const surveyArea    = document.getElementById('surveyArea');
    const surveyOptions = document.getElementById('surveyOptions');

    const orderNoEl     = document.getElementById('orderNo'); // ✅ 新增

    let originalTotal = 0;
    let finalTotal    = 0;
    let usedCoupon    = false;
    let appliedCoupon = null;
    let payMethod     = '';  // 'line' or 'transfer'

    // 問卷相關狀態
    let surveyQuestions = [];
    let surveyIndex = 0;
    let surveyAnswers = [];
    let surveyFinished = false;

    // =====================================================================
    // ✅ 訂單編號產生：方案 A（ORD + yyyyMMddHHmmss）
    // =====================================================================
    function generateOrderNumber() {
      const now = new Date();
      const pad2 = n => String(n).padStart(2, '0');

      const yyyy = now.getFullYear();
      const MM   = pad2(now.getMonth() + 1);
      const dd   = pad2(now.getDate());
      const hh   = pad2(now.getHours());
      const mm   = pad2(now.getMinutes());
      const ss   = pad2(now.getSeconds());

      return `ORD${yyyy}${MM}${dd}${hh}${mm}${ss}`;
    }

    // ✅ 供後續頁面 / 後端使用的 key
    const LS_ORDER_NO_KEY = 'voice_order_number';

    // 初始化訂單編號：若尚未存在，就產生一個；已存在就沿用
    let currentOrderNo = localStorage.getItem(LS_ORDER_NO_KEY);
    if (!currentOrderNo) {
      currentOrderNo = generateOrderNumber();
      localStorage.setItem(LS_ORDER_NO_KEY, currentOrderNo);
    }
    // 顯示在畫面上
    if (orderNoEl) {
      orderNoEl.textContent = currentOrderNo;
    }
    console.log('[voice_checkout] order number =', currentOrderNo);

    /* ========= 語音工具 ========= */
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
      u.lang = 'zh-TW';
      u.rate = 1.0;
      u.pitch = 1.0;
      if(onend) u.onend = onend;
      speechSynthesis.cancel();
      speechSynthesis.speak(u);
    }

    function listenOnce(onText){
      const Cls = window.SpeechRecognition || window.webkitSpeechRecognition;
      if(!Cls){
        alert('此瀏覽器不支援語音辨識，請改用手動操作。');
        return;
      }
      const r = new Cls();
      r.lang = 'zh-TW';
      r.interimResults = false;
      r.maxAlternatives = 1;

      r.onresult = e => {
        const t = e.results[0][0].transcript.trim();
        console.log('[voice_checkout] user said:', t);
        onText && onText(t);
      };
      r.onerror = e => {
        console.error('語音辨識錯誤：', e);
        speak('不好意思，剛剛沒有聽清楚。', ()=>{});
      };
      r.start();
    }

    /* ========= 購物明細 ========= */
    function renderCart(){
      let total = 0;
      list.innerHTML = '';
      for(const it of cart){
        total += (it.price||0)*(it.qty||1);
        const row = document.createElement('div');
        row.className = 'row';
        row.innerHTML = `<div>${it.name} x${it.qty}</div>
                         <div>${money(it.price||0)}</div>`;
        list.appendChild(row);
      }
      originalTotal = total;
      finalTotal = total;
      sumEl.textContent = money(total);
    }

    function getCartSummaryText(detailLevel = 'simple'){
      if(!cart || cart.length === 0){
        return '目前購物車是空的。';
      }
      const total = originalTotal || 0;
      const count = cart.length;

      if(detailLevel === 'simple'){
        return `目前購物車共有 ${count} 門課程，總金額為新台幣 ${total} 元。`;
      }

      const itemsText = cart.map((item, index) => {
        const idx = index + 1;
        const sub = (item.price||0) * (item.qty||1);
        return `第 ${idx} 門課，課程名稱：${item.name}，數量 ${item.qty}，小計 ${sub} 元。`;
      }).join(' ');

      return `目前購物車共有 ${count} 門課程，總金額為新台幣 ${total} 元。${itemsText}`;
    }

    window.readCartByVoice = function(detailLevel = 'simple'){
      const text = getCartSummaryText(detailLevel);
      speak(text);
    };

    /* ========= 優惠券邏輯 ========= */
    function calcDiscount(coupon, total){
      if(!coupon) return 0;
      const typeRaw = String(coupon.type || '').toLowerCase();
      const val     = Number(coupon.value || 0);
      if(total <= 0 || val <= 0) return 0;

      if(typeRaw === 'percent'){
        if(val > 0 && val < 1){
          return Math.round(total * (1 - val));
        }else if(val >= 1 && val < 100){
          return Math.round(total * (val / 100));
        }else{
          return Math.min(total, val);
        }
      }

      if(typeRaw === 'fixed'){
        return Math.min(total, val);
      }
      return 0;
    }

    function pickBestCoupon(total){
      if(!MEMBER_COUPONS || MEMBER_COUPONS.length === 0) return null;

      let best = null;
      let bestDiscount = -1;
      for(const c of MEMBER_COUPONS){
        const d = calcDiscount(c, total);
        console.log('[calcDiscount]', c, '=>', d);
        if(d > bestDiscount){
          bestDiscount = d;
          best = { coupon: c, discount: d };
        }
      }

      if(best && best.discount <= 0){
        const c = best.coupon;
        const val = Number(c.value || 0);
        best.discount = Math.min(total, Math.max(1, val));
      }
      return best;
    }

    function askUseCoupon(){
      const totalText = money(originalTotal);

      if(!MEMBER_COUPONS || MEMBER_COUPONS.length === 0){
        couponInfoEl.textContent = '目前沒有可用的優惠券。';
        speak(
          `目前沒有可用的優惠券，總金額為 ${totalText}。接下來，請先選擇付款方式，可以說 LINE Pay 或 轉帳。`,
          askPayMethod
        );
        return;
      }

      const count = MEMBER_COUPONS.length;
      const intro = `您目前有 ${count} 張可用優惠券。請問要使用優惠券嗎？可以說：要使用優惠券，或是，不用。`;

      speak(intro, () => {
        listenOnce(handleCouponAnswer);
      });
    }

    function handleCouponAnswer(text){
      const t = text.replace(/\s/g,'');

      if(/(不用|不要|先不要|暫時不要|否|不用優惠|不用優惠券)/.test(t)){
        usedCoupon = false;
        appliedCoupon = null;
        couponInfoEl.textContent = '未使用優惠券。';
        couponTagEl.style.display = 'none';
        speak('好的，不使用優惠券。接下來請先選擇付款方式，可以說 LINE Pay 或 轉帳。', askPayMethod);
        return;
      }

      const best = pickBestCoupon(originalTotal);
      if(!best){
        usedCoupon = false;
        appliedCoupon = null;
        couponInfoEl.textContent = '目前沒有可用的優惠券。';
        couponTagEl.style.display = 'none';
        speak('目前沒有可用的優惠券，將以原價結帳。接下來請先選擇付款方式，可以說 LINE Pay 或 轉帳。', askPayMethod);
        return;
      }

      usedCoupon    = true;
      appliedCoupon = best.coupon;
      const discount = best.discount <= 0 ? 0 : best.discount;
      finalTotal    = originalTotal - discount;
      if(finalTotal < 0) finalTotal = 0;

      sumEl.textContent = money(finalTotal);
      couponTagEl.style.display = 'inline-block';

      const c = appliedCoupon;
      const typeLabel = String(c.type || '').toLowerCase();
      let desc = '';

      if(typeLabel === 'percent'){
        desc = `${c.value} 的百分比優惠券`;
      }else if(typeLabel === 'fixed'){
        desc = `折抵 ${money(c.value)} 的優惠券`;
      }else{
        desc = '優惠券';
      }

      const discountText = money(discount);

      couponInfoEl.innerHTML =
        `已為您套用 <strong>${c.name || desc}</strong>，折抵 <strong>${discountText}</strong>，折扣後金額為 <strong>${money(finalTotal)}</strong>。`;

      localStorage.setItem('voice_selected_coupon', JSON.stringify({
        used: true,
        coupon_id: c.id,
        name: c.name,
        type: c.type,
        value: c.value,
        discount: discount,
        final_total: finalTotal
      }));

      speak(
        `已為您套用 ${c.name || '優惠券'}，折抵 ${discountText}，目前應付金額為 ${money(finalTotal)}。接下來請先選擇付款方式，可以說 LINE Pay 或 轉帳。`,
        askPayMethod
      );
    }

    /* ========= 付款方式 ========= */
    function askPayMethod(){
      listenOnce(handlePayAnswer);
    }

    function handlePayAnswer(text){
      const t = text.toLowerCase().replace(/\s/g,'');

      if(t.includes('line') || t.includes('賴')){
        payMethod = 'line';
        payInfoEl.innerHTML = '您已選擇付款方式：<strong>LINE Pay</strong>（示範）。';
        localStorage.setItem('voice_pay_method', 'LINE_PAY');
        speak('已為您選擇 LINE Pay 付款。接下來，會有幾題與課程相關的小問卷。', startSurveyFlow);
        return;
      }

      if(t.includes('轉帳') || t.includes('匯款')){
        payMethod = 'transfer';
        payInfoEl.innerHTML = '您已選擇付款方式：<strong>轉帳匯款</strong>（示範）。';
        localStorage.setItem('voice_pay_method', 'TRANSFER');
        speak('已為您選擇轉帳付款。接下來，會有幾題與課程相關的小問卷。', startSurveyFlow);
        return;
      }

      speak('不好意思，沒有聽清楚付款方式。請再說一次，是 LINE Pay 還是轉帳？', askPayMethod);
    }

    /* ========= 問卷流程 ========= */
    async function fetchSurveyQuestions(){
      try{
        const res = await fetch('./api/voice_survey.php', {
          method:'POST',
          headers:{'Content-Type':'application/json'},
          body: JSON.stringify({cart})
        });
        if(!res.ok) throw new Error('HTTP '+res.status);
        const data = await res.json();
        return Array.isArray(data.questions) ? data.questions : [];
      }catch(e){
        console.error('[survey] fetch error', e);
        return [];
      }
    }

    function ordinalToIndex(text){
      const t = text.replace(/\s/g,'');
      const map = {
        '第一':0,'第1':0,'1':0,'一':0,
        '第二':1,'第2':1,'2':1,'二':1,
        '第三':2,'第3':2,'3':2,'三':2,
        '第四':3,'第4':3,'4':3,'四':3
      };
      for(const k in map){
        if(t.includes(k)) return map[k];
      }
      return null;
    }

    function startSurveyFlow(){
      surveyArea.textContent = '正在載入問卷題目…';
      surveyOptions.innerHTML = '';
      surveyLog.innerHTML = '';
      surveyLog.style.display = 'none';

      fetchSurveyQuestions().then(qs=>{
        surveyQuestions = qs;
        surveyAnswers = [];
        surveyIndex = 0;

        if(!surveyQuestions.length){
          surveyFinished = true;
          surveyArea.textContent = '目前沒有需要填寫的問卷。';
          speak('目前沒有需要填寫的問卷。接下來將為您顯示訂單確認內容。', ()=>{
            // ✅ 此處 order_confirm.php 即可透過 localStorage 讀取 voice_order_number
            window.location.href = 'order_confirm.php';
          });
          return;
        }

        surveyLog.style.display = 'block';
        askCurrentSurveyQuestion();
      });
    }

    function askCurrentSurveyQuestion(){
      if(surveyIndex >= surveyQuestions.length){
        finishSurvey();
        return;
      }
      const q = surveyQuestions[surveyIndex];
      const no = surveyIndex + 1;

      surveyArea.textContent = `第 ${no} 題：${q.text || ''}`;
      surveyOptions.innerHTML = '';

      const opts = Array.isArray(q.options) ? q.options : [];

      opts.forEach((opt, idx)=>{
        const label = typeof opt === 'string' ? opt : (opt.label || opt.text || '');
        const value = typeof opt === 'string' ? opt : (opt.value || label);
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'survey-btn';
        b.textContent = label || `選項 ${idx+1}`;
        b.addEventListener('click', ()=>answerSurveyQuestion(value));
        surveyOptions.appendChild(b);
      });

      let speakText = `第 ${no} 題，${q.text || ''}。`;
      if(opts.length){
        speakText += '選項有：';
        speakText += opts.map((opt,i)=>{
          const label = typeof opt === 'string' ? opt : (opt.label || opt.text || '');
          return `第${i+1}個，${label}`;
        }).join('；');
        speakText += '。您可以說：我要第一個、第二個等，或者直接點選畫面上的選項。';
      }

      speak(speakText, ()=>{
        listenOnce(handleSurveyVoiceAnswer);
      });
    }

    function appendSurveyLog(no, questionText, answerText){
      const item = document.createElement('div');
      item.className = 'survey-item';
      item.innerHTML = `
        <div class="survey-q">第 ${no} 題：${questionText}</div><br>
        <div class="survey-a">${answerText}</div>
      `;
      surveyLog.appendChild(item);
      surveyLog.scrollTop = surveyLog.scrollHeight;
    }

    function answerSurveyQuestion(value){
      const q = surveyQuestions[surveyIndex];
      const no = surveyIndex + 1;

      surveyAnswers.push({
        question_id: q.id || no,
        course_name: q.course_name || '',
        answer: value
      });

      appendSurveyLog(no, q.text || '', value);

      surveyIndex++;
      askCurrentSurveyQuestion();
    }

    function handleSurveyVoiceAnswer(text){
      const q = surveyQuestions[surveyIndex];
      const opts = Array.isArray(q.options) ? q.options : [];
      if(!opts.length){
        answerSurveyQuestion(text);
        return;
      }

      const oi = ordinalToIndex(text);
      if(oi !== null && oi >= 0 && oi < opts.length){
        const opt = opts[oi];
        const value = typeof opt === 'string' ? opt : (opt.value || opt.label || opt.text || '');
        answerSurveyQuestion(value);
        return;
      }

      const t = text.replace(/\s/g,'');
      for(let i=0;i<opts.length;i++){
        const label = typeof opts[i] === 'string'
          ? opts[i]
          : (opts[i].label || opts[i].text || '');
        if(label && t.includes(label.replace(/\s/g,''))){
          const value = typeof opts[i] === 'string' ? opts[i] : (opts[i].value || label);
          answerSurveyQuestion(value);
          return;
        }
      }

      speak('不好意思，沒有聽清楚您的選項。您可以說我要第一個、第二個，或者直接點選畫面上的按鈕。', ()=>{
        listenOnce(handleSurveyVoiceAnswer);
      });
    }

    function finishSurvey(){
      surveyFinished = true;
      surveyArea.textContent = '問卷已完成，感謝您的回饋。';
      surveyOptions.innerHTML = '';

      localStorage.setItem('voice_survey_answers', JSON.stringify({
        questions: surveyQuestions,
        answers: surveyAnswers
      }));

      speak('問卷已完成，感謝您的回饋。接下來將為您顯示訂單確認內容。', ()=>{
        // ✅ 同樣會帶著 localStorage 的 voice_order_number 前往確認頁
        window.location.href = 'order_confirm.php';
      });
    }

    /* ========= 初始化 ========= */
    renderCart();

    if(cart.length > 0){
      const intro = getCartSummaryText('detail') +
        ' 接下來我們會依序處理優惠券、付款方式，以及幾題課程問卷。';
      speak(intro, askUseCoupon);
    }else{
      couponInfoEl.textContent = '購物車目前為空，請回上一頁重新選擇課程。';
    }
  </script>
</body>
</html>
