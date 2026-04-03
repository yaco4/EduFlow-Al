console.log(window.memId);
// 顯示目前登入會員 ID（整合需求）
console.log('window.memId:', window.memId);

/* =====================================================================
 *  公用：登入守門員 (Gatekeeper)
 * ===================================================================*/
function requireLogin(action) {
  if (window.IS_LOGGED_IN) {
    return typeof action === 'function' ? action() : true;
  }
  window.showLoginAlert();
  return false;
}

/********************************************************
 * 購物車主程式
 ********************************************************/
let cart = [];
window.cart = cart;

/* =========================================================
 * ✅ 體驗課判斷（統一）
 * =======================================================*/
function normalizeIsTrialFlag(flag, name = '') {
  if (flag === true) return true;
  if (String(flag) === '1') return true;
  if (/體驗/.test(String(name || ''))) return true;
  return false;
}
function isTrialItem(item) {
  if (!item) return false;
  return normalizeIsTrialFlag(
    item.is_trial ?? item.cour_is_trial ?? item.isTrialFlag ?? item.cour_trial ?? item.is_trial_flag,
    item.name
  );
}
function cartNeedsSurvey(cartArr) {
  // ✅ 只要購物車內有任何「正課」就需要問卷
  return (cartArr || []).some(it => !isTrialItem(it));
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

/* =========================================================
 * ✅ 跳窗詢問是否加入體驗課（Bootstrap Modal / confirm fallback）
 * =======================================================*/
function showTrialLinkPrompt({ regularName = '正課', trialName = '體驗課' } = {}) {
  return new Promise((resolve) => {
    try {
      // 沒 bootstrap 就用 confirm
      if (!window.bootstrap || !window.bootstrap.Modal) {
        const ok = confirm(
          `此「${regularName}」有對應的體驗課「${trialName}」。\n\n是否要將體驗課加入購物車？\n\n確定：加入體驗課\n取消：加入正課`
        );
        resolve(!!ok);
        return;
      }

      // 建立 / 取得 modal
      let modalEl = document.getElementById('trialLinkModal');
      if (!modalEl) {
        const html = `
<div class="modal fade" id="trialLinkModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-md">
    <div class="modal-content trial-modal">

      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title d-flex align-items-center gap-2">
          <span class="trial-icon">🎁</span>
          此課程有體驗課
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-3" id="trialLinkModalBody"></div>

      <div class="modal-footer border-0 pt-0 justify-content-between">
        <button type="button" class="btn btn-outline-secondary px-4" id="trialLinkNoBtn">
          直接報名正課
        </button>
        <button type="button" class="btn btn-primary px-4" id="trialLinkYesBtn">
          先體驗看看
        </button>
      </div>

    </div>
  </div>
</div>`;
        document.body.insertAdjacentHTML('beforeend', html);
        modalEl = document.getElementById('trialLinkModal');
      }

      const bodyEl = document.getElementById('trialLinkModalBody');
      if (bodyEl) {
        bodyEl.innerHTML = `
  <div class="trial-info">
    <div class="trial-card">
      <div class="label">你選擇的正課</div>
      <div class="value">${escapeHtml(regularName)}</div>
    </div>

    <div class="trial-arrow">↓</div>

    <div class="trial-card highlight">
      <div class="label">可先體驗的課程</div>
      <div class="value">${escapeHtml(trialName)}</div>
    </div>

    <p class="trial-hint">
      建議先體驗課程內容與教學方式，再決定是否報名正課。
    </p>
  </div>`;
      }

      const yesBtn = document.getElementById('trialLinkYesBtn');
      const noBtn  = document.getElementById('trialLinkNoBtn');

      if (yesBtn) yesBtn.onclick = null;
      if (noBtn)  noBtn.onclick = null;

      const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);

      let decided = false;
      if (yesBtn) yesBtn.onclick = () => { decided = true; modal.hide(); resolve(true); };
      if (noBtn)  noBtn.onclick  = () => { decided = true; modal.hide(); resolve(false); };

      modalEl.addEventListener('hidden.bs.modal', function onHidden() {
        modalEl.removeEventListener('hidden.bs.modal', onHidden);
        // 關閉視窗（X/背景）視為「否，加入正課」
        if (!decided) resolve(false);
      }, { once: true });

      modal.show();
    } catch (e) {
      console.error('[showTrialLinkPrompt] error:', e);
      const ok = confirm(
        `此「${regularName}」有對應的體驗課「${trialName}」。\n\n是否要將體驗課加入購物車？\n\n確定：加入體驗課\n取消：加入正課`
      );
      resolve(!!ok);
    }
  });
}

/* =========================================================
 * ✅ 新增：從後端查「正課是否有體驗課」
 * 需要後端檔：get_trial_by_regular.php（你已經在用）
 * =======================================================*/
async function fetchTrialByRegularCourseId(regularCourId) {
  try {
    const res = await fetch(
      `get_trial_by_regular.php?cour_id=${encodeURIComponent(regularCourId)}`,
      { credentials: 'include' }
    );
    const data = await res.json();

    console.log('[fetchTrialByRegularCourseId]', data);

    if (data && data.success && data.has_trial && data.trial) {
      return { trial: data.trial, next_time: data.next_time || null };
    }
  } catch (e) {
    console.warn('[fetchTrialByRegularCourseId] failed:', e);
  }
  return null;
}

/* =========================================================
 * ✅ selectCourse（最終版）
 * =======================================================*/
async function selectCourse(selectId, groupData, imagePath) {
  console.log('selectCourse called', selectId, groupData, imagePath);

  if (!window.IS_LOGGED_IN) {
    window.showLoginAlert();
    return;
  }

  const selectedId = document.getElementById(selectId)?.value;
  console.log('selectedId:', selectedId);

  const selected = groupData.find(c => String(c.course_ti_id) === String(selectedId));
  console.log('selected:', selected);

  if (!selected) {
    console.log('No matching course found for selectedId');
    return;
  }

  const selectedIsTrial = Number(selected.cour_is_trial ?? selected.is_trial ?? 0) === 1;

  // ✅ 只有正課才查體驗課
  if (!selectedIsTrial) {
    const trialBundle = await fetchTrialByRegularCourseId(selected.cour_id);

    console.log('[trial-check]', {
      cour_id: selected.cour_id,
      cour_name: selected.cour_name,
      has_trial: !!trialBundle?.trial,
      trial_name: trialBundle?.trial?.cour_name || null,
      has_next_time: !!trialBundle?.next_time
    });

    if (trialBundle && trialBundle.trial) {
      const wantTrial = await showTrialLinkPrompt({
        regularName: selected.cour_name,
        trialName: trialBundle.trial.cour_name
      });

      // 使用者選「是」：加入體驗課（必須帶 next_time）
      if (wantTrial) {
        const t = trialBundle.next_time;

        if (!t) {
          alert('此體驗課目前沒有可報名的時段，無法加入購物車。');
          return;
        }

        // ✅ 合併 trial + next_time → 形成一個可加入購物車的 selected
        const mergedTrialSelected = {
          cour_id: trialBundle.trial.cour_id,
          cour_name: trialBundle.trial.cour_name,
          cour_price: trialBundle.trial.cour_price,
          cour_total_sessions: trialBundle.trial.cour_total_sessions,
          cour_is_trial: 1,
          is_trial: 1,
          cour_related_course_id: trialBundle.trial.cour_related_course_id,

          course_ti_id: t.course_ti_id,
          course_ti_date: t.course_ti_date,
          course_ti_week: t.course_ti_week,
          course_ti_start_time: t.course_ti_start_time,
          course_ti_end_time: t.course_ti_end_time,

          tea_id: t.tea_id,
          pla_id: t.pla_id,
          tea_name: t.tea_name || '',
          place_name: t.place_name || ''
        };

        addSelectedCourseToCart(mergedTrialSelected, groupData, imagePath);
        return;
      }

      // 使用者選「否」：加入正課
      addSelectedCourseToCart(selected, groupData, imagePath);
      return;
    }
  }

  // 沒體驗課或本身就是體驗課 → 直接加入
  addSelectedCourseToCart(selected, groupData, imagePath);
}

/* =========================================================
 * ✅ 組 detail + 加入購物車
 * =======================================================*/
function addSelectedCourseToCart(selected, groupData, imagePath) {
  const weekMap = { '1': '一', '2': '二', '3': '三', '4': '四', '5': '五', '6': '六', '7': '日' };
  function trimSec(t) { return (t || '').replace(/:00$/, ''); }

  const candidates = groupData.filter(c =>
    String(c.cour_id) === String(selected.cour_id)
    && String(c.pla_id) === String(selected.pla_id)
    && String(c.tea_id) === String(selected.tea_id)
    && String(c.course_ti_week) === String(selected.course_ti_week)
    && String(c.course_ti_start_time) === String(selected.course_ti_start_time)
    && String(c.course_ti_end_time) === String(selected.course_ti_end_time)
  ).slice();

  candidates.sort((a,b) => (Number(a.course_ti_id) || 0) - (Number(b.course_ti_id) || 0));

  let groupItems = [];
  if (candidates.length > 0) {
    const pos = candidates.findIndex(c => String(c.course_ti_id) === String(selected.course_ti_id));
    if (pos !== -1) {
      let l = pos, r = pos;
      while (l > 0 && Number(candidates[l].course_ti_id) - Number(candidates[l-1].course_ti_id) === 1) l--;
      while (r < candidates.length - 1 && Number(candidates[r+1].course_ti_id) - Number(candidates[r].course_ti_id) === 1) r++;
      groupItems = candidates.slice(l, r + 1);
    } else {
      groupItems = candidates;
    }
  }

  // ✅ fallback：體驗課合併出的 selected 不在 groupData 時，也要能生成 detail
  if (groupItems.length === 0 && selected.course_ti_id && selected.course_ti_date) {
    groupItems = [selected];
  }

  let period = '';
  if (groupItems.length > 0) {
    const first = groupItems[0].course_ti_date;
    const last = groupItems[groupItems.length - 1].course_ti_date;
    period = `${first.replace(/-/g,'/')} – ${last.replace(/-/g,'/')}`;
  }

  const weekDay = weekMap[selected.course_ti_week] || '';
  const totalSessions = groupItems.length;
  const timeStr = `${trimSec(selected.course_ti_start_time)} – ${trimSec(selected.course_ti_end_time)}`;
  const place = selected.place_name || '';
  const teacher = selected.tea_name || '';

  const allDates = groupItems.map(c => {
    const d = c.course_ti_date.replace(/-(\d{2})-(\d{2})$/, '/$1/$2');
    const w = weekMap[c.course_ti_week] || '';
    return `${d}(${w})`;
  }).join('、');

  const detail = `<div style='font-size:0.95em;line-height:1.6;'>
    <div>🕓 課程期間：${period}</div>
    <div>📅 上課日：每週${weekDay}，共 ${totalSessions} 堂</div>
    <div>⏰ 課程時間：${timeStr}</div>
    <div>🏫 地點：${place}</div>
    <div>👩‍🏫 老師：${teacher}</div>
    <div>上課日期：${allDates}</div>
  </div>`;

  const firstTiId = groupItems.length ? groupItems[0].course_ti_id : selected.course_ti_id;
  const lastTiId  = groupItems.length ? groupItems[groupItems.length - 1].course_ti_id : selected.course_ti_id;

  const isTrialFlag = selected.cour_is_trial ?? selected.is_trial ?? selected.cour_trial ?? null;

  const existingIdx = cart.findIndex(i =>
    String(i.id) === String(selected.cour_id)
    && String(i.pla_id || i.place_name || '') === String(selected.pla_id || selected.place_name || '')
    && String(i.tea_id || '') === String(selected.tea_id)
    && String(i.course_ti_week || '') === String(selected.course_ti_week)
    && String(i.course_ti_start_time || '') === String(selected.course_ti_start_time)
    && String(i.course_ti_end_time || '') === String(selected.course_ti_end_time)
    && String(i.course_ti_first_id || '') === String(firstTiId)
    && String(i.course_ti_last_id  || '') === String(lastTiId)
  );

  if (existingIdx !== -1) {
    cart[existingIdx] = Object.assign({}, cart[existingIdx], {
      id: selected.cour_id,
      name: selected.cour_name,
      price: parseInt(selected.cour_price, 10),
      image: imagePath,
      time: detail,
      cour_total_sessions: selected.cour_total_sessions,
      course_ti_date: selected.course_ti_date,
      course_ti_week: selected.course_ti_week,
      course_ti_start_time: selected.course_ti_start_time,
      course_ti_end_time: selected.course_ti_end_time,
      pla_id: selected.pla_id,
      tea_id: selected.tea_id,
      course_ti_first_id: firstTiId,
      course_ti_last_id: lastTiId,
      is_trial: normalizeIsTrialFlag(isTrialFlag, selected.cour_name),
      tea_name: selected.tea_name || '',
      place_name: selected.place_name || ''
    });
    console.log('Updated existing cart item with new schedule (by ti_id range):', cart[existingIdx]);
    updateCart();
  } else {
    addItem(
      selected.cour_name,
      parseInt(selected.cour_price, 10),
      imagePath,
      detail,
      selected.cour_id,
      selected.cour_total_sessions,
      selected.course_ti_date,
      selected.course_ti_week,
      selected.course_ti_start_time,
      selected.course_ti_end_time,
      selected.pla_id,
      selected.tea_id,
      firstTiId,
      lastTiId,
      selected.tea_name || '',
      selected.place_name || '',
      isTrialFlag
    );
  }
}

/**
 * ✅ addItem：加入規則（已開課 / 已買過 / 同時段衝突）
 * ✅ 體驗課規則（日期不得過期 / 日期時間老師地點要完整）
 */
function addItem(
  name, price, image, time, id,
  cour_total_sessions,
  course_ti_date, course_ti_week,
  course_ti_start_time, course_ti_end_time,
  pla_id = null, tea_id = null,
  course_ti_first_id = null, course_ti_last_id = null,
  teacherName = '', placeName = '', isTrialFlag = null
) {
  console.log('addItem called', {
    name, price, image, time, id,
    cour_total_sessions,
    course_ti_date, course_ti_week,
    course_ti_start_time, course_ti_end_time,
    pla_id, tea_id, course_ti_first_id, course_ti_last_id,
    teacherName, placeName, isTrialFlag
  });

  // =========================================================
  // ✅ 規則：體驗課（日期不得過期、且日期/時間/老師/地點要完整）
  // =========================================================
  const isTrial = normalizeIsTrialFlag(isTrialFlag, name);

  if (isTrial) {
    const hasDate = course_ti_date && String(course_ti_date).trim() !== '';
    const hasStartTime = course_ti_start_time && String(course_ti_start_time).trim() !== '';
    const hasTeacher = teacherName && String(teacherName).trim() !== '' && String(teacherName).trim() !== '待安排';
    const hasPlace = placeName && String(placeName).trim() !== '' && String(placeName).trim() !== '待安排';

    let isDateValid = true;
    let dateMessage = '';

    if (hasDate) {
      const courseDate = new Date(course_ti_date);
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      courseDate.setHours(0, 0, 0, 0);

      if (courseDate < today) {
        isDateValid = false;
        dateMessage = `課程日期已過期（${course_ti_date}）`;
      }
    }

    console.log('體驗課開放狀態檢查:', {
      hasDate,
      hasStartTime,
      hasTeacher,
      hasPlace,
      isDateValid,
      date: course_ti_date,
      startTime: course_ti_start_time,
      teacher: teacherName,
      place: placeName,
      dateMessage
    });

    if (!hasDate || !hasStartTime || !hasTeacher || !hasPlace) {
      alert('抱歉，此體驗課程尚未完整設定時間、地點或老師，目前無法報名。');
      return;
    }

    if (!isDateValid) {
      alert(`抱歉，此體驗課程${dateMessage}，無法報名。`);
      return;
    }
  }

  // =========================================================
  // ✅ 規則 1：已開課（現在時間 > 開課時間）→ 不能買
  // =========================================================
  if (course_ti_date && course_ti_start_time) {
    const courseDateTime = new Date(course_ti_date + ' ' + course_ti_start_time);
    const now = new Date();
    if (now > courseDateTime) {
      alert(`❌ 違反購買規則：課程已開課

課程「${name}」
預定開課時間：${course_ti_date} ${course_ti_start_time}

此課程已開課，無法購買。

💡 提示：請選擇尚未開課的課程購買。`);
      return;
    }
  }

  // =========================================================
  // ✅ 規則 2：已買過同 cour_id → 不能重複買
  // ✅ 規則 3：同時段衝突 → 不能買另一門
  // =========================================================
  const memId = window.memId;

  if (!memId || !id) {
    proceedAddItem(
      name, price, image, time, id,
      cour_total_sessions,
      course_ti_date, course_ti_week,
      course_ti_start_time, course_ti_end_time,
      pla_id, tea_id,
      course_ti_first_id, course_ti_last_id,
      isTrial
    );
    return;
  }

  fetch(`check_course_purchased.php?cour_id=${encodeURIComponent(id)}&mem_id=${encodeURIComponent(memId)}`)
    .then(res => res.json())
    .then(data => {
      if (data && data.purchased) {
        alert(`課程「${name}」已購買過，無法重複加入購物車！`);
        return Promise.reject('already_purchased');
      }

      if (course_ti_date && course_ti_start_time && course_ti_end_time) {
        const url =
          `check_timeslot_conflict.php?mem_id=${encodeURIComponent(memId)}` +
          `&course_ti_date=${encodeURIComponent(course_ti_date)}` +
          `&course_ti_start_time=${encodeURIComponent(course_ti_start_time)}` +
          `&course_ti_end_time=${encodeURIComponent(course_ti_end_time)}` +
          `&cour_id=${encodeURIComponent(id)}`;
        return fetch(url).then(r => r.json());
      }

      return { conflict: false };
    })
    .then(conflictData => {
      if (conflictData && conflictData.conflict) {
        alert(
          conflictData.reason ||
          '❌ 違反購買規則：同時段不可購買不同課程\n\n該時段已有其他課程，無法加入購物車！'
        );
        return;
      }

      proceedAddItem(
        name, price, image, time, id,
        cour_total_sessions,
        course_ti_date, course_ti_week,
        course_ti_start_time, course_ti_end_time,
        pla_id, tea_id,
        course_ti_first_id, course_ti_last_id,
        isTrial
      );
    })
    .catch(err => {
      if (err === 'already_purchased') return;
      console.error('[addItem] check failed:', err);
      alert('加入購物車前檢查失敗，請稍後再試或重新整理頁面。');
    });
}

function proceedAddItem(
  name, price, image, time, id,
  cour_total_sessions,
  course_ti_date, course_ti_week,
  course_ti_start_time, course_ti_end_time,
  pla_id = null, tea_id = null,
  course_ti_first_id = null, course_ti_last_id = null,
  is_trial = false
) {
  const idx = cart.findIndex(i =>
    String(i.id) === String(id)
    && String(i.pla_id || i.place_name || '') === String(pla_id || '')
    && String(i.tea_id || '') === String(tea_id || '')
    && String(i.course_ti_week || '') === String(course_ti_week || '')
    && String(i.course_ti_start_time || '') === String(course_ti_start_time || '')
    && String(i.course_ti_end_time || '') === String(course_ti_end_time || '')
    && String(i.course_ti_first_id || '') === String(course_ti_first_id || '')
    && String(i.course_ti_last_id  || '') === String(course_ti_last_id  || '')
  );

  if (idx !== -1) {
    cart[idx].quantity++;
    console.log('Item exists, increased quantity:', cart[idx]);
  } else {
    cart.push({
      id,
      name,
      price,
      image,
      time,
      quantity: 1,
      cour_total_sessions,
      course_ti_date,
      course_ti_week,
      course_ti_start_time,
      course_ti_end_time,
      pla_id,
      tea_id,
      course_ti_first_id,
      course_ti_last_id,
      is_trial: !!is_trial
    });
    console.log('Item added:', cart[cart.length - 1]);
  }

  updateCart();
  console.log('Current cart:', cart);
}

/* =========================================================
 * ✅ 購物車下拉顯示
 * =======================================================*/
function updateCart() {
  const dropdownMenu = document.getElementById('cartItems');
  if (!dropdownMenu) return;
  dropdownMenu.innerHTML = '';

  if (cart.length === 0) {
    dropdownMenu.innerHTML = `<li><span class="dropdown-item">購物車內沒有任何商品。</span></li>`;
  } else {
    cart.forEach((item, index) => {
      let period = '';
      let timeStr = '';
      let teacher = '';
      if (item.time) {
        const periodMatch = item.time.match(/🕓 課程期間：([^<\n]+)/);
        const timeMatch = item.time.match(/⏰ 課程時間：([^<\n]+)/);
        const teacherMatch = item.time.match(/👩‍🏫 老師：([^<\n]+)/);
        period = periodMatch ? periodMatch[1] : '';
        timeStr = timeMatch ? timeMatch[1] : '';
        teacher = teacherMatch ? teacherMatch[1] : '';
      }
      dropdownMenu.innerHTML += `
          <li class="dropdown-item d-flex justify-content-between align-items-center">
            <div style="min-width:220px;">
              ${item.name}${teacher ? `(${teacher})` : ''}<br>
              🕓 課程期間：${period}<br>
              ⏰ 課程時間：${timeStr}
            </div>
            <div class="d-flex align-items-center">
              <span class="me-2">×</span>
              <button class="btn btn-sm btn-outline-secondary me-1" onclick="decreaseQuantity(${index})">−</button>
              <span>${item.quantity}</span>
              <button class="btn btn-sm btn-outline-secondary mx-1" onclick="increaseQuantity(${index})">＋</button>
              <span class="ms-2">NT$${item.price * item.quantity}</span>
              <button class="btn btn-sm btn-danger ms-2" onclick="removeItem(${index})">移除</button>
            </div>
          </li>
        `;
    });
    dropdownMenu.innerHTML += `
      <li><hr class="dropdown-divider"></li>
      <li>
        <button class="dropdown-item text-center btn btn-primary" onclick="showCheckoutModal()">
          結帳
        </button>
      </li>
    `;
  }

  const cartDropdown = document.getElementById('cartDropdown');
  if (cartDropdown) {
    const totalPrice = cart.reduce((total, item) => total + item.price * item.quantity, 0);
    cartDropdown.innerHTML = `NT$${totalPrice} <i class="bi bi-cart"></i>`;
  }
}

function increaseQuantity(index) {
  if (cart[index]?.quantity < 1000) {
    cart[index].quantity++;
    updateCart();
  }
}
function decreaseQuantity(index) {
  if (!cart[index]) return;
  if (cart[index].quantity > 1) {
    cart[index].quantity--;
  } else {
    removeItem(index);
  }
  updateCart();
}
function removeItem(index) {
  cart.splice(index, 1);
  updateCart();
}

/* =========================================================
 * ✅ 結帳：訂單編號、文字清理
 * =======================================================*/
function generateOrderNumber() {
  return 'ORD' + Date.now();
}

function htmlToPlainText(html) {
  if (!html) return '';
  try {
    let text = String(html).replace(/<[^>]*>/g, '');
    text = text.replace(/\s+/g, ' ').trim();
    return text;
  } catch (e) {
    return String(html);
  }
}

/* =========================================================
 * ✅ 優惠券：核心修正（選了就一定折抵）
 * =======================================================*/
/* =========================================================
 * ✅ 優惠券（保證折抵）：載券→補 data→重算→同步 UI
 * =======================================================*/
function toNumber(v) {
  if (v === null || v === undefined) return 0;
  const s = String(v).replace(/NT\$/gi, '').replace(/[, ]/g, '').trim();
  const n = parseFloat(s);
  return Number.isFinite(n) ? n : 0;
}
function setText(id, text) {
  const el = document.getElementById(id);
  if (el) el.textContent = String(text);
}
function getCartTotal() {
  return cart.reduce((sum, item) => {
    const qty = Number(item.quantity ?? item.qty ?? 1);
    return sum + Number(item.price || 0) * qty;
  }, 0);
}

// ✅ 同步更新兩套 UI（避免你有兩種結帳版面）
function syncCouponUI(total, discount, finalPrice) {
  // modal 版（你前面用的）
  setText('modalTotalPrice', `NT$ ${total}`);
  setText('couponDiscount', `NT$ ${discount}`);
  setText('payableAmount', `NT$ ${finalPrice}`);

  // checkout.php / 右下角三行（截圖那個）
  setText('originalAmount', total);
  setText('discountAmount', discount);
  setText('finalAmount', finalPrice);
}

// ✅ 若 option 沒 data-type/value，嘗試用文字推斷（最後保底）
function inferCouponFromText(text) {
  const t = String(text || '');
  // percent：例如 "9折" / "10% 折扣"
  const mPercent = t.match(/(\d+)\s*%/);
  if (mPercent) return { type: 'percent', value: toNumber(mPercent[1]) };

  // fixed：例如 "折 $100" / "折 100 元"
  const mFixed = t.match(/折\s*\$?\s*(\d+)/);
  if (mFixed) return { type: 'fixed', value: toNumber(mFixed[1]) };

  return { type: null, value: 0 };
}

function applySelectedCoupon() {
  const select = document.getElementById('couponSelect');
  const totalPrice = getCartTotal();

  // 沒 select 也至少同步總額
  if (!select) {
    syncCouponUI(totalPrice, 0, totalPrice);
    window.__couponCalc = { coup_id: null, type: null, value: 0, discount: 0, final: totalPrice };
    return;
  }

  // 沒選券 → 清 0
  if (!select.value) {
    syncCouponUI(totalPrice, 0, totalPrice);
    window.__couponCalc = { coup_id: null, type: null, value: 0, discount: 0, final: totalPrice };
    return;
  }

  const opt = select.options[select.selectedIndex];

  // ✅ 先拿 dataset；沒有就用文字推斷
  let type = (opt?.dataset?.type || '').trim().toLowerCase();
  let value = toNumber(opt?.dataset?.value);

  if (!type || !value) {
    const inferred = inferCouponFromText(opt?.textContent || '');
    if (!type) type = inferred.type || '';
    if (!value) value = inferred.value || 0;
  }

  let discount = 0;
  if (type === 'fixed') discount = value;
  else if (type === 'percent') discount = Math.round(totalPrice * value / 100);

  discount = Math.max(0, Math.min(discount, totalPrice));
  const finalPrice = totalPrice - discount;

  syncCouponUI(totalPrice, discount, finalPrice);

  window.__couponCalc = {
    coup_id: toNumber(select.value), // 若你 value 不是純數字也沒關係，折扣已算完
    type,
    value,
    discount,
    final: finalPrice
  };

  console.log('[applySelectedCoupon]', window.__couponCalc, 'total=', totalPrice);
}

// ✅ 保底：再打一次 API，用 coup_id 回填該券 type/value（避免後端直接渲染 option 沒 data）
async function hydrateCouponOptionMeta(select) {
  try {
    if (!select || !select.value) return;
    const opt = select.options[select.selectedIndex];
    const hasMeta = (opt?.dataset?.type && opt?.dataset?.value);
    if (hasMeta) return;

    const total = getCartTotal();
    const res = await fetch(`get_available_coupons.php?total=${encodeURIComponent(total)}`, { credentials: 'include' });
    const coupons = await res.json();

    const coupId = String(select.value);
    const found = (coupons || []).find(c => String(c.coup_id) === coupId);
    if (!found) return;

    opt.dataset.type = (found.coup_discount_type || '').toLowerCase();    // fixed / percent
    opt.dataset.value = String(found.coup_discount_value ?? '0');         // 100 / 10
  } catch (e) {
    console.warn('[hydrateCouponOptionMeta] failed:', e);
  }
}

async function loadAvailableCoupons() {
  const select = document.getElementById('couponSelect');
  if (!select) return;

  const totalPrice = getCartTotal();

  try {
    const res = await fetch(`get_available_coupons.php?total=${encodeURIComponent(totalPrice)}`, { credentials: 'include' });
    const coupons = await res.json();

    select.innerHTML = '<option value="">-- 請選擇優惠券 --</option>';

    (coupons || []).forEach(c => {
      const opt = document.createElement('option');
      opt.value = c.coup_id; // ✅ 建議 value 一律 coup_id
      opt.dataset.type = (c.coup_discount_type || '').toLowerCase();   // fixed / percent
      opt.dataset.value = c.coup_discount_value ?? 0;

      opt.textContent = `${c.coup_name} (${opt.dataset.type === 'percent'
        ? `${c.coup_discount_value}% 折扣`
        : `折 $${c.coup_discount_value}`})`;

      select.appendChild(opt);
    });

    // ✅ 事件只綁一次（不會被覆寫掉）
    select.onchange = async () => {
      await hydrateCouponOptionMeta(select);
      applySelectedCoupon();
    };

    // ✅ 載完立即重算（UI 不會卡在 0）
    await hydrateCouponOptionMeta(select);
    applySelectedCoupon();

  } catch (err) {
    console.error('loadAvailableCoupons failed:', err);
    select.innerHTML = '<option value="">（載入優惠券失敗）</option>';
    applySelectedCoupon();
  }
}


/* =========================================================
 * ✅ 開啟結帳視窗
 * =======================================================*/
function showCheckoutModal() {
  if (cart.length === 0) {
    alert('購物車內沒有商品，無法結帳！');
    return;
  }

  // ✅ 先載入優惠券（含 onchange + 自動折扣）
  loadAvailableCoupons();

  const orderNo = generateOrderNumber();
  const orderNumEl = document.getElementById('orderNumber');
  if (orderNumEl) orderNumEl.textContent = orderNo;

  const checkoutDetails = document.getElementById('checkoutDetails');
  const modalTotalPrice = document.getElementById('modalTotalPrice');
  const couponDiscountEl = document.getElementById('couponDiscount');
  const payableAmountEl = document.getElementById('payableAmount');

  if (!checkoutDetails || !modalTotalPrice || !couponDiscountEl || !payableAmountEl) return;

  checkoutDetails.innerHTML = '';
  let total = 0;

  cart.forEach(item => {
    const subTotal = item.price * item.quantity;
    total += subTotal;

    checkoutDetails.innerHTML += `
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center">
          <img src="${item.image}" alt="${item.name}" style="width:50px;height:50px;object-fit:cover;margin-right:10px;">
          <div>
            <div>${item.name}</div>
            <div><small class="text-muted">${htmlToPlainText(item.time || '')}</small></div>
          </div>
        </div>
        <div>
          <strong>× ${item.quantity} NT$${subTotal}</strong>
        </div>
      </li>
    `;
  });

  modalTotalPrice.textContent = `NT$ ${total}`;
  couponDiscountEl.textContent = 'NT$ 0';
  payableAmountEl.textContent = `NT$ ${total}`;

  // ✅ 再算一次，確保 UI 一定同步（你遇到的就是這個點）
  applySelectedCoupon();

  const modalEl = document.getElementById('checkoutModal');
  if (modalEl) new bootstrap.Modal(modalEl).show();
}

/* =========================================================
 * ✅ confirmCheckout：把折扣寫入 finalOrderData
 * =======================================================*/
function confirmCheckout() {
  const orderNumber = document.getElementById('orderNumber')?.textContent || '';

  const modalEl = document.getElementById('checkoutModal');
  const modalInstance = modalEl ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;

  const selectedMethod = document.querySelector('input[name="paymentMethod"]:checked');
  if (!selectedMethod) {
    alert('請選擇付款方式');
    if (modalInstance) modalInstance.show();
    return;
  }
  const paymentMethod = selectedMethod.value;

  // ✅ 一定先更新折扣計算
  applySelectedCoupon();

  const totalPrice = getCartTotal();
  const calc = window.__couponCalc || { coup_id: null, type: null, value: 0, discount: 0, final: totalPrice };

  const discount = Math.max(0, Math.min(toNumber(calc.discount), totalPrice));
  const finalAmount = Math.max(0, totalPrice - discount);

  // coupon meta
  const select = document.getElementById('couponSelect');
  let couponMeta = { id: null, type: null, value: 0, name: '' };
  if (select && select.value) {
    const opt = select.options[select.selectedIndex];
    couponMeta = {
      id: toNumber(select.value),
      type: opt?.dataset?.type || null,
      value: toNumber(opt?.dataset?.value),
      name: opt?.textContent || ''
    };
  }

  window.finalOrderData = {
    memId: window.memId,
    orderNumber,
    recipientName: document.querySelector('#recipientName')?.textContent || '',
    recipientEmail: document.querySelector('#recipientEmail')?.textContent || '',
    recipientAge: document.querySelector('#recipientAge')?.textContent || '',
    paymentMethod,
    mem_ord_pay: paymentMethod === "transfer" ? 0 : 1,
    coupon: couponMeta,
    discount,
    finalAmount,
    orderDetails: cart.map(item => ({
      id: item.id,
      name: item.name,
      time: htmlToPlainText(item.time) || '',
      quantity: item.quantity,
      price: item.price,
      subtotal: item.price * item.quantity,
      is_trial: !!item.is_trial
    }))
  };

  document.activeElement?.blur();
  if (modalInstance) modalInstance.hide();

  // ✅ 體驗課訂單跳過問卷
  const needSurvey = cartNeedsSurvey(cart);

  if (!needSurvey) {
    window.surveyAnswers = [];
    window.surveyIds = [];
    showOrderConfirmation();
    return;
  }

  setTimeout(() => {
    loadSurveyQuestions();
  }, 350);
}

/* =========================================================
 * ✅ 問卷載入 / 渲染 / 送出（你原本的邏輯保留）
 * =======================================================*/
function showSurveyModal() {
  const el = document.getElementById('questionnaireModal');
  if (el) new bootstrap.Modal(el).show();
}

function loadSurveyQuestions() {
  const courseIds = cart.map(item => item.id);
  const courseNames = cart.map(item => item.name);

  fetch('load_survey_questions.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'include',
    body: JSON.stringify({ course_ids: courseIds, course_names: courseNames })
  })
  .then(res => res.json())
  .then(data => {
    if (!data.success) { alert("載入問卷失敗：" + data.message); return; }
    if (!Array.isArray(data.surveys)) { alert("伺服器回傳問卷格式錯誤"); return; }
    if (data.surveys.length === 0) { alert("無需填寫問卷，直接完成訂單！"); showOrderConfirmation(); return; }
    renderMultipleSurveys(data.surveys);
    showSurveyModal();
  })
  .catch(() => alert("載入問卷時發生錯誤"));
}

function renderMultipleSurveys(surveys) {
  const container = document.getElementById('questions');
  if (!container) return;
  container.innerHTML = '';

  const mapType = (n) => {
    switch (parseInt(n)) {
      case 0: return 'single';
      case 1: return 'multiple';
      case 2: return 'text';
      case 3: return 'select';
      default: return 'unknown';
    }
  };

  surveys.forEach((survey) => {
    const surveyDiv = document.createElement('div');
    surveyDiv.classList.add('survey-block');
    surveyDiv.dataset.surveyId = survey.survey_id;

    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    hiddenInput.name = `sur_id_${survey.survey_id}`;
    hiddenInput.value = survey.survey_id;
    surveyDiv.appendChild(hiddenInput);

    survey.questions.forEach((q, idx) => {
      const div = document.createElement('div');
      div.classList.add('question');
      div.dataset.queId = q.question_id;
      div.dataset.type = mapType(q.type);

      const label = document.createElement('label');
      label.textContent = `${idx + 1}. ${q.question}`;
      div.appendChild(label);

      if (typeof q.options === 'string' && q.options.trim() !== '') {
        q.options = q.options.split(',').map(opt => opt.trim()).filter(Boolean);
      }
      if (!Array.isArray(q.options)) q.options = [];

      if (div.dataset.type === 'single') {
        q.options.forEach(opt => {
          const wrap = document.createElement('div'); wrap.classList.add('form-check');
          const radio = document.createElement('input');
          radio.type = 'radio'; radio.name = `q_${q.question_id}`; radio.value = opt; radio.classList.add('form-check-input');
          const optLabel = document.createElement('label');
          optLabel.textContent = opt; optLabel.classList.add('form-check-label');
          wrap.append(radio, optLabel); div.appendChild(wrap);
        });
      } else if (div.dataset.type === 'multiple') {
        q.options.forEach(opt => {
          const wrap = document.createElement('div'); wrap.classList.add('form-check');
          const cb = document.createElement('input');
          cb.type = 'checkbox'; cb.name = `q_${q.question_id}[]`; cb.value = opt; cb.classList.add('form-check-input');
          const optLabel = document.createElement('label');
          optLabel.textContent = opt; optLabel.classList.add('form-check-label');
          wrap.append(cb, optLabel); div.appendChild(wrap);
        });
      } else if (div.dataset.type === 'text') {
        const ta = document.createElement('textarea');
        ta.name = `q_${q.question_id}`; ta.classList.add('form-control'); ta.style.minHeight = '80px';
        div.appendChild(ta);
      } else if (div.dataset.type === 'select') {
        const sel = document.createElement('select');
        sel.name = `q_${q.question_id}`; sel.classList.add('form-select');
        q.options.forEach(opt => { const o = document.createElement('option'); o.value = opt; o.textContent = opt; sel.appendChild(o); });
        div.appendChild(sel);
      }

      surveyDiv.appendChild(div);
    });

    container.appendChild(surveyDiv);
  });
}

window.surveyAnswers = [];

function submitSurvey() {
  if (!window.finalOrderData) { alert("請先完成訂單資訊填寫。"); return; }

  const submitBtn = document.getElementById('submitSurveyBtn');
  if (submitBtn) submitBtn.disabled = true;

  const answers = [];
  const surveyBlocks = document.querySelectorAll('.survey-block');
  if (surveyBlocks.length === 0) {
    alert("找不到問卷內容，請重新整理頁面。");
    if (submitBtn) submitBtn.disabled = false;
    return;
  }

  const sur_ids = new Set();
  surveyBlocks.forEach(block => { const sid = block.dataset.surveyId; if (sid) sur_ids.add(sid); });
  if (sur_ids.size === 0) {
    alert("找不到問卷編號（sur_id），無法送出。");
    if (submitBtn) submitBtn.disabled = false;
    return;
  }

  document.querySelectorAll('.question').forEach(q => {
    const queId = q.dataset.queId;
    const type = q.dataset.type;
    const surId = q.closest('.survey-block')?.dataset.surveyId || null;
    let answer = null;

    if (!queId || !type) return;

    if (type === 'single') {
      const checked = q.querySelector('input[type="radio"]:checked');
      answer = checked ? checked.value : null;
    } else if (type === 'multiple') {
      const checked = q.querySelectorAll('input[type="checkbox"]:checked');
      answer = Array.from(checked).map(cb => cb.value);
    } else if (type === 'text') {
      answer = q.querySelector('textarea')?.value.trim() ?? null;
    } else if (type === 'select') {
      answer = q.querySelector('select')?.value ?? null;
    }

    if (answer !== null && answer !== '' && !(Array.isArray(answer) && answer.length === 0)) {
      answers.push({ sur_id: surId ? parseInt(surId, 10) : null, que_id: parseInt(queId, 10), answer });
    }
  });

  window.surveyAnswers = answers;
  window.surveyIds = Array.from(sur_ids).map(id => parseInt(id, 10));

  const questionnaireModal = document.getElementById('questionnaireModal');
  if (questionnaireModal) bootstrap.Modal.getInstance(questionnaireModal)?.hide();

  showOrderConfirmation();
  if (submitBtn) submitBtn.disabled = false;
}

function submitFinalOrder() {
  const submitBtn = document.getElementById('finalSubmitBtn');
  if (submitBtn) submitBtn.disabled = true;

  if (!window.finalOrderData) { alert("訂單資料不存在，請重新操作。"); if (submitBtn) submitBtn.disabled = false; return; }
  if (!Array.isArray(window.surveyAnswers)) { alert("問卷答案不存在，請重新操作。"); if (submitBtn) submitBtn.disabled = false; return; }
  if (!Array.isArray(window.surveyIds)) window.surveyIds = [];

  const payload = { orderData: window.finalOrderData, answers: window.surveyAnswers, sur_ids: window.surveyIds };

  fetch('submit_order_with_survey.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'include',
    body: JSON.stringify(payload)
  })
  .then(res => res.ok ? res.json() : res.text().then(t => { throw new Error(t) }))
  .then(data => {
    if (data.success) {
      const allTrial = (window.finalOrderData?.orderDetails || []).every(it => !!it.is_trial);
      const finalAmount = Number(window.finalOrderData?.finalAmount || 0);

      if (allTrial && finalAmount > 0) {
        alert('✅ 訂單已建立（體驗課免審核），請至「我的訂單」完成繳費。\n訂單編號：' + data.mem_ord_id);
        window.location.href = 'my_orders.php';
        return;
      }

      if (allTrial && finalAmount === 0) {
        alert('✅ 0 元體驗課已完成報名！\n訂單編號：' + data.mem_ord_id);
        window.location.href = 'my_orders.php';
        return;
      }

      alert('訂單已送出審核！訂單編號：' + data.mem_ord_id);
      location.reload();
    } else {
      alert('送出失敗：' + data.message);
      if (submitBtn) submitBtn.disabled = false;
    }
  })
  .catch(err => { alert('送出錯誤：' + err.message); if (submitBtn) submitBtn.disabled = false; });
}

/* =========================================================
 * ✅ 訂單確認視窗（你原本的顯示）
 * =======================================================*/
function showOrderConfirmation() {
  const details = document.getElementById('confirmationDetails');
  const totalEl = document.getElementById('confirmationTotal');
  if (!window.finalOrderData || !details || !totalEl) { alert('訂單資料或顯示區域不存在！'); return; }

  details.innerHTML = '';
  window.finalOrderData.orderDetails.forEach(item => {
    const t = (item.time || '').toString();

    const periodMatch  = t.match(/🕓\s*課程期間：([^⏰📅🏫👩]+)/);
    const weekDayMatch = t.match(/📅\s*上課日：([^⏰📅🏫👩]+)/);
    const timeMatch    = t.match(/⏰\s*課程時間：([^🏫👩上]+)/);
    const placeMatch   = t.match(/🏫\s*地點：([^👩上]+)/);
    const teacherMatch = t.match(/👩‍🏫\s*老師：([^上]+)/);
    const datesMatch   = t.match(/上課日期：(.+)$/);

    const period  = periodMatch ? periodMatch[1].trim() : '';
    const weekDay = weekDayMatch ? weekDayMatch[1].trim() : '';
    const timeStr = timeMatch ? timeMatch[1].trim() : '';
    const place   = placeMatch ? placeMatch[1].trim() : '';
    const teacher = teacherMatch ? teacherMatch[1].trim() : '';
    let datesRaw  = datesMatch ? datesMatch[1].trim() : '';

    let allDates = '';
    if (datesRaw) {
      let arr = datesRaw.split(/、|,|\s*,\s*/).map(s => s.trim()).filter(Boolean);
      arr = arr.map((d, i) => {
        const m = d.match(/(\d{4})\/(\d{2})\/(\d{2})\((.)\)/);
        if (m) {
          if (i === 0) return `${m[1]}/${m[2]}/${m[3]}(${m[4]})`;
          if (i === arr.length-1 && m[1] !== (arr[0].match(/(\d{4})/) || [])[1]) return `${m[1]}/${m[2]}/${m[3]}(${m[4]})`;
          return `${m[2]}/${m[3]}(${m[4]})`;
        }
        return d;
      });
      allDates = arr.join('、');
    }

    const infoHtml = `
      <div>🕓 課程期間：${period}</div>
      <div>📅 上課日：${weekDay}</div>
      <div>⏰ 課程時間：${timeStr}</div>
      <div>🏫 地點：${place}</div>
      <div>👩‍🏫 老師：${teacher}</div>
      <div>上課日期：${allDates}</div>
    `;

    details.innerHTML += `
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <div style="min-width:260px;">
          <div>${item.name}</div>
          <div class="mt-1 small text-muted">${infoHtml}</div>
        </div>
        <div class="text-end">
          <div>× ${item.quantity}</div>
          <div class="fw-bold">NT$${item.subtotal}</div>
        </div>
      </li>
    `;
  });

  const discount = parseInt(window.finalOrderData.discount || 0, 10);
  const final    = parseInt(window.finalOrderData.finalAmount || 0, 10);

  totalEl.innerHTML = `
    <div class="text-end">折扣金額：<span class="text-danger">-NT$${discount}</span></div>
    <div class="text-end fw-bold">應付金額：NT$${final}</div>
  `;

  const confirmModal = document.getElementById('orderConfirmModal');
  if (confirmModal) new bootstrap.Modal(confirmModal).show();
}

/* =====================================================================
 *  介面小工具
 * ===================================================================*/
document.addEventListener('DOMContentLoaded', () => {
  const navbar = document.getElementById('mainNavbar');
  const aboutSection = document.getElementById('about');
  if (navbar && aboutSection) {
    const toggleNav = () => {
      const fixed = window.scrollY >= aboutSection.offsetTop - 50;
      navbar.classList.toggle('navbar-transparent', !fixed);
      navbar.classList.toggle('navbar-colored', fixed);
    };
    window.addEventListener('scroll', toggleNav);
    toggleNav();
  }

  const backBtn = document.createElement('button');
  backBtn.id = 'backToTop';
  backBtn.className = 'back-to-top';
  backBtn.textContent = '↑';
  document.body.appendChild(backBtn);
  window.addEventListener('scroll', () => backBtn.classList.toggle('show', window.scrollY > 300));
  backBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));

  document.querySelectorAll('.zoom-image').forEach(img => {
    img.addEventListener('mouseenter', () => img.style.transform = 'scale(1.2)');
    img.addEventListener('mouseleave', () => img.style.transform = '');
  });

  // ✅ 確保 couponSelect 一變就折扣
  const select = document.getElementById('couponSelect');
  if (select) select.addEventListener('change', applySelectedCoupon);

  const checkoutModal = document.getElementById('checkoutModal');
  if (checkoutModal) {
    checkoutModal.addEventListener('show.bs.modal', () => {
      loadAvailableCoupons();
      setTimeout(applySelectedCoupon, 0);
    });
  }

  updateCart();
});

/* =====================================================================
 *  通用函式
 * ===================================================================*/
window.togglePasswordVisibility = (inputId, btnOrId) => {
  const input = document.getElementById(inputId);
  if (!input) return;

  let btnEl = null;
  if (!btnOrId) {
    btnEl = input.parentElement?.querySelector('button, .btn') || input.parentElement?.querySelector('i');
  } else if (typeof btnOrId === 'string') {
    btnEl = document.getElementById(btnOrId) || document.querySelector(`#${btnOrId}`);
  } else if (btnOrId instanceof HTMLElement) {
    btnEl = btnOrId;
  }

  let icon = btnEl?.querySelector('i') || btnEl;
  if (!icon) icon = document.getElementById(inputId + '_icon');

  const isPwd = input.type === 'password';
  input.type = isPwd ? 'text' : 'password';

  if (icon && icon.classList) {
    icon.classList.toggle('bi-eye', isPwd);
    icon.classList.toggle('bi-eye-slash', !isPwd);
  }
};

function applySafeArea() {
  const nav = document.querySelector('.navbar.fixed-top, .navbar.sticky-top');
  const footer = document.querySelector('footer.fixed-bottom, .footer.fixed-bottom');

  const navH = nav ? nav.offsetHeight : 64;
  const footH = footer ? footer.offsetHeight : 0;

  document.documentElement.style.setProperty('--nav-h', navH + 'px');
  document.documentElement.style.setProperty('--footer-h', footH + 'px');

  setTimeout(() => {
    const navH2 = nav ? nav.offsetHeight : navH;
    const footH2 = footer ? footer.offsetHeight : footH;
    document.documentElement.style.setProperty('--nav-h', navH2 + 'px');
    document.documentElement.style.setProperty('--footer-h', footH2 + 'px');
  }, 300);
}
document.addEventListener('DOMContentLoaded', applySafeArea);
window.addEventListener('resize', applySafeArea);

// ✅ 登入提示視窗（Bootstrap Modal）
window.showLoginAlert = function () {
  let modalEl = document.getElementById('loginModal');
  if (!modalEl) {
    const modalHTML = `
      <div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <div class="modal-header bg-primary text-white">
              <h5 class="modal-title" id="loginModalLabel">請先登入</h5>
              <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
              <p>此功能僅限登入會員使用，請先登入您的帳號。</p>
            </div>
            <div class="modal-footer justify-content-center">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
              <a href="login.php" class="btn btn-primary">前往登入</a>
            </div>
          </div>
        </div>
      </div>`;
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    modalEl = document.getElementById('loginModal');
  }
  const modal = new bootstrap.Modal(modalEl);
  modal.show();
};
