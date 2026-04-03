<?php
declare(strict_types=1);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: SAMEORIGIN');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 依照你的登入欄位判斷
$is_logged_in = isset($_SESSION['mem_id']) && $_SESSION['mem_id'] !== '';
$current_user_id = $is_logged_in ? (int)$_SESSION['mem_id'] : 0;
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
  <meta charset="UTF-8" />
  <title>🎧 一課搞定｜智慧語音購物助理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link rel="stylesheet" href="voice.css" />
</head>
<body>
  <header class="hero">
    <h1>🎧 一課搞定｜智慧語音購物助理</h1>
    <p class="subtitle">以自然對話完成課程搜尋與購買</p>
    <button id="btnStart" class="cta-pulse" type="button">開始語音購物</button>
    <?php if (!$is_logged_in): ?>
      <p class="subtitle" style="margin-top:8px;color:#b33;">
        ※ 請先登入會員，才能使用語音購物與結帳功能。
      </p>
    <?php endif; ?>
  </header>

  <main class="layout">
    <section class="pane pane-left">
      <div class="toolbar">
        <button id="btnMic" class="btn mic">🎤 開始</button>
        <button id="btnClearChat" class="btn danger">❌ 清除對話</button>
      </div>

      <div id="chatList" class="chat-list" aria-live="polite"></div>

      <div id="resultArea" class="result-area">
        <h3>AI 推薦課程</h3>
        <div id="resultGrid" class="result-grid"></div>
      </div>
      <div class="hint">可說：「滑步車入門幼幼／滑步車初階＋／蛇板進階／綜合運動基礎班／夏令營」</div>
    </section>

    <aside class="pane pane-right">
      <div class="cart-header">
        <h3>🛒 購物車</h3>
        <button id="btnClearCart" class="btn ghost">清空</button>
      </div>
      <ul id="cartList" class="cart-list"></ul>
      <div class="cart-footer">
        <div class="total">合計：<span id="cartTotal">NT$ 0</span></div>
        <button id="btnCheckout" class="btn primary">前往結帳</button>
      </div>
    </aside>
  </main>

  <!-- 對話泡泡 -->
  <template id="tplChatBubble">
    <div class="bubble">
      <div class="role"></div>
      <div class="text"></div>
    </div>
  </template>

  <!-- 課程卡片：圖片 + 課名 + 說明 + 堂數/人數 + 價格 + 按鈕 -->
  <template id="tplCourseCard">
    <div class="course-card">
      <div class="course-img-wrap">
        <img class="course-img" src="" alt="">
      </div>
      <div class="course-body">
        <h4 class="course-title"></h4>
        <p class="course-desc"></p>
        <div class="course-meta">
          <span class="course-sessions"></span>
          <span class="course-people"></span>
        </div>
        <div class="course-footer">
          <span class="course-price"></span>
          <button class="btn add">加入購物車</button>
        </div>
      </div>
    </div>
  </template>

  <script>
    /* ========= 基本設定 ========= */
    const IS_LOGGED_IN    = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
    const CURRENT_USER_ID = <?php echo $current_user_id; ?>;
    const LOGIN_URL       = 'after_login.php';

    // 課程圖片資料夾（請依實際路徑調整）
// ✅ 正確：與 voice.php 同一層的 images 資料夾
const COURSE_IMG_BASE = 'images/';

    function guardLogin(action) {
      if (!IS_LOGGED_IN) {
        alert('請先登入會員，才能使用語音購物與結帳功能。');
        window.location.href = LOGIN_URL;
        return false;
      }
      if (typeof action === 'function') action();
      return true;
    }

    /* ========= LocalStorage ========= */
    const LS_CHAT_KEY        = 'voiceChat';
    const LS_CART_KEY        = 'cartItems';
    const LS_COUPON_KEY      = 'voice_selected_coupon';
    const LS_USER_KEY        = 'voice_current_user_id';
    const LS_CART_EXPORT_KEY = 'cartData';   // 給 voice_checkout.php 使用的 key

    // ✅ 若偵測到「登入的會員已更換」，自動清除上一位會員的所有語音紀錄
    (function ensureUserIsolation() {
      try {
        const lastUserId = parseInt(localStorage.getItem(LS_USER_KEY) || '0', 10);
        if (lastUserId !== CURRENT_USER_ID) {
          // 登入的會員不同 → 清空這套語音相關紀錄
          localStorage.removeItem(LS_CHAT_KEY);
          localStorage.removeItem(LS_CART_KEY);
          localStorage.removeItem(LS_COUPON_KEY);
          localStorage.removeItem(LS_CART_EXPORT_KEY);
          console.log('[voice] 偵測到會員變更，已清除前一位會員的語音紀錄與購物車。');
        }
        localStorage.setItem(LS_USER_KEY, String(CURRENT_USER_ID));
      } catch (e) {
        console.warn('localStorage user isolation error:', e);
      }
    })();

    // ✅ 每次開啟語音購物頁，視為新的購物流程：重置本次訂單的優惠券狀態
    function resetCouponStateForNewFlow() {
      const emptyCoupon = {
        used       : false,
        discount   : 0,
        coupon_id  : null,
        name       : '',
        final_total: null
      };
      localStorage.setItem(LS_COUPON_KEY, JSON.stringify(emptyCoupon));
      console.log('[voice] 已重置本次流程的優惠券狀態');
    }
    resetCouponStateForNewFlow();

    let chat = JSON.parse(localStorage.getItem(LS_CHAT_KEY) || '[]');
    let cart = JSON.parse(localStorage.getItem(LS_CART_KEY) || '[]');
    let lastSearchResults = [];

    function saveChat(){ localStorage.setItem(LS_CHAT_KEY, JSON.stringify(chat)); }
    function saveCart(){ localStorage.setItem(LS_CART_KEY, JSON.stringify(cart)); }
    function money(n){ return 'NT$ ' + (n || 0).toLocaleString('zh-TW'); }
    function sumCart(){ return cart.reduce((s,i)=>s + (i.price||0) * (i.qty||1), 0); }
    function updateTotal(){
      document.getElementById('cartTotal').textContent = money(sumCart());
    }

    /* ========= Chat UI ========= */
    const chatList   = document.getElementById('chatList');
    const tplBubble  = document.getElementById('tplChatBubble');

    function appendBubble(role,text){
      const n = tplBubble.content.cloneNode(true);
      n.querySelector('.role').textContent = (role === 'user') ? '👤' : '🤖';
      n.querySelector('.bubble').classList.add(role);
      n.querySelector('.text').textContent = text;
      chatList.appendChild(n);
      chatList.scrollTop = chatList.scrollHeight;
    }
    function renderChat(){
      chatList.innerHTML = '';
      for(const m of chat) appendBubble(m.role,m.text);
    }

    /* ========= 課程結果卡片 ========= */
    const resultGrid = document.getElementById('resultGrid');
    const tplCard    = document.getElementById('tplCourseCard');

    function renderResults(items){
      lastSearchResults = items || [];
      resultGrid.innerHTML = '';

      if(!items || !items.length){
        resultGrid.innerHTML = '<p class="muted">查無此課程</p>';
        return;
      }

      for(const c of items){
        const n = tplCard.content.cloneNode(true);

        // 課程名稱
        n.querySelector('.course-title').textContent = c.cour_name;

        // 課程說明：優先 cour_content，其次 cour_requirements
        const desc = (c.cour_content || c.cour_requirements || '').trim();
        n.querySelector('.course-desc').textContent = desc;

        // 圖片
        const imgEl = n.querySelector('.course-img');
        if (c.cour_image) {
          imgEl.src = COURSE_IMG_BASE + c.cour_image;
          imgEl.alt = c.cour_name;
        } else {
          imgEl.src = COURSE_IMG_BASE + 'default_course.jpg';
          imgEl.alt = c.cour_name;
        }

        // 堂數 / 人數
        const sessions = parseInt(c.cour_total_sessions || 0, 10);
        const people   = parseInt(c.cour_total_people   || 0, 10);
        n.querySelector('.course-sessions').textContent =
          sessions ? `堂數：${sessions} 堂` : '';
        n.querySelector('.course-people').textContent =
          people ? `人數上限：${people} 人` : '';

        // 價格
        const price = parseInt(c.cour_price || 0, 10);
        n.querySelector('.course-price').textContent = money(price);

        // 加入購物車
        n.querySelector('.btn.add').addEventListener('click', () => {
          guardLogin(() => {
            addToCart(c.cour_name, price, 1, c.cour_id || null);
          });
        });

        resultGrid.appendChild(n);
      }
    }

    /* ========= 購物車 ========= */
    const cartList = document.getElementById('cartList');

    function renderCart(){
      cartList.innerHTML = '';
      cart.forEach((it,idx)=>{
        const li = document.createElement('li');
        li.className = 'cart-item';
        li.innerHTML = `
          <div class="name">${it.name}</div>
          <div class="qty">x${it.qty}</div>
          <div class="price">${money(it.price)}</div>
          <button class="btn icon danger" aria-label="刪除第${idx+1}個">🗑</button>`;
        li.querySelector('button').addEventListener('click',()=>removeFromCartIndex(idx));
        cartList.appendChild(li);
      });
      updateTotal();
    }

    // 帶 courId，name + cour_id 判斷同品項
    function addToCart(name,price,qty=1,courId=null){
      const f = cart.find(i => i.name===name && String(i.cour_id||'')===String(courId||''));
      if(f) f.qty += qty;
      else  cart.push({cour_id:courId,name,price,qty});
      saveCart();
      renderCart();
      speak('已加入購物車。需要繼續購物嗎？', listenNextIntent);
    }

    function removeFromCartIndex(i){
      if(i>=0 && i<cart.length){
        const it = cart[i];
        if(it.qty>1) it.qty--;
        else cart.splice(i,1);
        saveCart();
        renderCart();
      }
    }

    function clearCart(){
      cart = [];
      saveCart();
      renderCart();
      // 清空購物車時，同步把本次訂單的優惠券 + 匯出用 cartData 一併清掉
      resetCouponStateForNewFlow();
      localStorage.removeItem(LS_CART_EXPORT_KEY);
    }

    /* ========= TTS / STT ========= */
    function speak(text,onend){
      const u = new SpeechSynthesisUtterance(text);
      u.lang = 'zh-TW';
      if(onend) u.onend = onend;
      speechSynthesis.cancel();
      speechSynthesis.speak(u);
    }

    function listenOnce(onText){
      const Cls = window.SpeechRecognition || window.webkitSpeechRecognition;
      if(!Cls){
        alert('此瀏覽器不支援語音辨識');
        return;
      }
      const r = new Cls();
      r.lang = 'zh-TW';
      r.interimResults = false;
      r.maxAlternatives = 1;
      toggleMic(true);
      r.onresult = e => {
        const t = e.results[0][0].transcript.trim();
        toggleMic(false);
        onText && onText(t);
      };
      r.onerror = e => {
        toggleMic(false);
        showErrorBubble('語音辨識錯誤：' + e.error);
      };
      r.onend = () => toggleMic(false);
      r.start();
    }

    function toggleMic(on){
      const b = document.getElementById('btnMic');
      b.textContent = on ? '🎙 正在聽…' : '🎤 開始';
      b.classList.toggle('listening', !!on);
    }

    /* ========= Error bubble ========= */
    function showErrorBubble(msg){
      chat.push({role:'assistant',text:`⚠️ 系統錯誤：${msg}`});
      saveChat();
      renderChat();
    }

    /* ========= Helpers: ordinal / canon / fuzzy ========= */
    function ordinalToIndex(text){
      const map={'第一':0,'第二':1,'第三':2,'第四':3,'第五':4,'第六':5,'第七':6,'第八':7,'第九':8,'第十':9};
      for(const k in map){ if(text.includes(k)) return map[k]; }
      return null;
    }
    function canon(str){
      if(!str) return '';
      let s = String(str)
        .replace(/＋/g,'+')
        .replace(/[　\s\-_,.()（）:：/\\[\]{}'"~`!@#$%^&*]/g,'')
        .toLowerCase();
      s = s.replace(/系列/g,'');
      s = s.replace(/\bplus\b/gi,'+').replace(/加/g,'+');
      s = s.replace(/\++/g,'+');
      return s;
    }
    function fuzzyIncludes(a,b){
      const A = canon(a), B = canon(b);
      if(!A || !B) return false;
      return A.includes(B) || B.includes(A);
    }
    function pickCourseByName(name,list){
      const target = canon(name);
      if(!target) return null;
      let hit = list.find(c=>fuzzyIncludes(c.cour_name,name));
      if(hit) return hit;
      let best=null, bestScore=0;
      for(const c of list){
        const s = canon(c.cour_name);
        const score = [...new Set(target.split(''))].filter(ch=>s.includes(ch)).length;
        if(score>bestScore){bestScore=score; best=c;}
      }
      return bestScore>=Math.max(4,Math.floor(target.length*0.5)) ? best : null;
    }

    /* ========= Robust fetch ========= */
    async function post(url,data){
      try{
        const res = await fetch(url,{
          method:'POST',
          headers:{'Content-Type':'application/json'},
          body:JSON.stringify(data||{})
        });
        if(!res.ok){
          const txt = await res.text().catch(()=>'' );
          throw new Error(`HTTP ${res.status} ${res.statusText} - ${txt.slice(0,200)}`);
        }
        return await res.json();
      }catch(err){
        console.error('[API ERROR]', url, err);
        showErrorBubble(`${url} 無法取得資料（${err?.message||err}）`);
        return null;
      }
    }

    function showNotFound(){
      chat.push({role:'assistant',text:'查無此課程'});
      saveChat();
      renderChat();
      speak('查無此課程');
    }
    function showOutOfScope(){
      chat.push({role:'assistant',text:'不在範圍內'});
      saveChat();
      renderChat();
      speak('不在範圍內');
    }

    /* ========= 主流程 ========= */
    async function handleFreeText(text){
      chat.push({role:'user',text});
      saveChat();
      renderChat();

      // 1) 取得意圖
      const intentResp = await post('./api/intent_api.php',{text});
      if(!intentResp) return;
      console.log('[intent_api]', intentResp);

      if(intentResp.reply){
        chat.push({role:'assistant',text:intentResp.reply});
        saveChat();
        renderChat();
      }
      if(intentResp.out_of_scope){
        showOutOfScope();
        return;
      }

      // 2) 命中索引 → 查課程
      if(intentResp.has_index){
        const payload={
          keywords    : intentResp.keywords || [],
          series      : intentResp.series || '',
          index_terms : intentResp.matched_index_terms || []
        };
        const courses = await post('./api/search_courses.php',payload);
        if(!courses) return;
        console.log('[search_courses]', courses);
        if(courses.out_of_scope){
          showOutOfScope();
          return;
        }
        renderResults(courses.items || []);
        if(!(courses.items || []).length) showNotFound();
      }

      // 3) 依 intent 做動作
      if(intentResp.intent === '查詢' && !intentResp.has_index){
        const payload={keywords:intentResp.keywords||[], series:intentResp.series||''};
        const courses=await post('./api/search_courses.php',payload);
        if(!courses) return;
        if(courses.out_of_scope){ showOutOfScope(); return; }
        renderResults(courses.items||[]);
        if(!(courses.items||[]).length) showNotFound();
        else speak('找到相關課程。可以說：我要第一個。');
        return;
      }

      if(intentResp.intent === '新增'){
        const oi = ordinalToIndex(text);
        if(oi!==null){
          if(lastSearchResults[oi]){
            const c = lastSearchResults[oi];
            return addToCart(
              c.cour_name,
              parseInt(c.cour_price||0,10),
              intentResp.qty||1,
              c.cour_id || null
            );
          }else{
            return showNotFound();
          }
        }
        const byName = (intentResp.course||'').trim();
        if(byName){
          const candidate = pickCourseByName(byName,lastSearchResults||[]);
          if(candidate){
            return addToCart(
              candidate.cour_name,
              parseInt(candidate.cour_price||0,10),
              intentResp.qty||1,
              candidate.cour_id || null
            );
          }else{
            return showNotFound();
          }
        }
        speak('請說明要加入哪一門課，或說「我要第一個」。');
        return;
      }

      if(intentResp.intent === '刪除'){
        const oi = ordinalToIndex(text);
        if(oi!==null && cart[oi]){
          removeFromCartIndex(oi);
          speak('已刪除。');
          return;
        }
        speak('購物車找不到指定項目。');
        return;
      }

      if(intentResp.intent === '清除對話'){
        // ✅ 清除對話 = 整個語音流程重置：對話、購物車、優惠券、cartData 全部清空後重新載入
        localStorage.removeItem(LS_CHAT_KEY);
        localStorage.removeItem(LS_CART_KEY);
        localStorage.removeItem(LS_COUPON_KEY);
        localStorage.removeItem(LS_CART_EXPORT_KEY);
        chat = [];
        cart = [];
        speak('已清除對話與購物車。');
        location.reload();
        return;
      }

      if(intentResp.intent === '清空購物車'){
        clearCart();
        speak('已清空購物車。');
        return;
      }

      if(intentResp.intent === '結帳'){
        if(!cart.length){
          alert('購物車是空的');
          return;
        }
        localStorage.setItem(LS_CART_EXPORT_KEY, JSON.stringify(cart));
        location.href = './voice_checkout.php';
        return;
      }
    }

    function listenNextIntent(){
      listenOnce(t => handleFreeText(t));
    }

    /* ========= 事件綁定 ========= */
    document.getElementById('btnStart').addEventListener('click', () => {
      guardLogin(() => listenNextIntent());
    });

    document.getElementById('btnMic').addEventListener('click', () => {
      guardLogin(() => listenNextIntent());
    });

    document.getElementById('btnClearChat').addEventListener('click', () => {
      // 使用者手動按下清除對話 → 視為整個流程重置
      localStorage.removeItem(LS_CHAT_KEY);
      localStorage.removeItem(LS_CART_KEY);
      localStorage.removeItem(LS_COUPON_KEY);
      localStorage.removeItem(LS_CART_EXPORT_KEY);
      chat = [];
      cart = [];
      speak('已清除對話與購物車。');
      location.reload();
    });

    document.getElementById('btnClearCart').addEventListener('click', () => {
      clearCart();
    });

    document.getElementById('btnCheckout').addEventListener('click', () => {
      if (!guardLogin()) return;
      if(!cart.length){
        alert('購物車是空的');
        return;
      }
      localStorage.setItem(LS_CART_EXPORT_KEY, JSON.stringify(cart));
      location.href = './voice_checkout.php';
    });

    /* 初始渲染 */
    renderChat();
    renderCart();
  </script>
</body>
</html>
