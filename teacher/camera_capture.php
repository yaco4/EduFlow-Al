<?php
session_start();
date_default_timezone_set('Asia/Taipei');

$teacherId = $_SESSION['teacher_id'] ?? null;
if (!$teacherId) { header('Location: login.php'); exit; }
?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>課堂攝影擷取</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="common.css">
  <link rel="stylesheet" href="camera_capture.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
</head>
<body class="bg-light">
<?php include 'sidebar.php'; ?>
<?php include 'navbar.php'; ?>

<div id="content" class="p-4">

  <div class="d-flex align-items-start justify-content-between mb-3 gap-3 flex-wrap">
    <div>
      <h3 class="mb-1">📸課堂攝影擷取</h3>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="pill" id="coursePill">請先選課…</span>
    </div>
  </div>

  <!-- ✅ 擷取方式切換按鈕 -->
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <div class="mode-btns btn-group" role="group" aria-label="capture mode">
      <button class="btn btn-primary" id="btnModeVideo" type="button">影片上傳抽幀</button>
      <button class="btn btn-outline-primary" id="btnModeWebcam" type="button">Webcam 即時擷取</button>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-lg-6">

      <!-- ✅ 共用：選課 -->
      <div class="card p-3 mb-3">
        <div class="fw-semibold mb-2">課程選擇（今日時段）</div>
        <label class="form-label">選擇要分析/擷取的課程</label>
        <select id="courseTimeSelect" class="form-select">
          <option value="">載入中…</option>
        </select>
      </div>

      <!-- A：影片上傳抽幀 -->
      <div id="panelVideo" class="card p-3 mode-panel active">
        <div id="dropzone" class="dropzone mb-3">
          <div class="fw-semibold mb-1">拖曳影片到這裡或點選選檔</div>
          <input type="file" id="videoFile" accept="video/*" class="form-control" />
        </div>

        <div class="row g-2 align-items-end">
          <div class="col-md-4">
            <label class="form-label">每幾秒抽 1 張</label>
            <input type="number" id="frameEverySec" class="form-control" min="1" max="60" value="10">
          </div>
          <div class="col-md-4">
            <label class="form-label">active_threshold</label>
            <input type="number" id="activeThreshold" class="form-control" min="0" max="1" step="0.01" value="0.08">
          </div>
          <div class="col-md-4">
            <button class="btn btn-primary w-100" id="btnUploadVideo" type="button">開始上傳並分析</button>
          </div>
        </div>

        <div class="mt-3">
          <div>狀態：<b id="videoStatus">—</b></div>
          <div>結果：<b id="videoResult">—</b></div>
        </div>

        <div class="mt-3">
          <div class="fw-semibold mb-1">處理進度</div>
          <div class="progress" style="height: 16px;">
            <div id="jobBar" class="progress-bar" role="progressbar" style="width:0%">0%</div>
          </div>
          <div class="muted mt-1" id="jobText" style="font-size:12px;">—</div>
        </div>
      </div>

      <!-- B：Webcam 即時擷取（+ 活動量分析） -->
      <div id="panelWebcam" class="card p-3 mode-panel">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <div class="fw-semibold">Webcam 即時擷取（含活動量分析）</div>
        </div>

        <div class="cam-wrap mb-2">
          <video id="camPreview" playsinline autoplay muted></video>
        </div>
        <canvas id="camCanvas"></canvas>

        <!-- ✅ 活動量 KPI -->
        <div class="kpi mb-2">
          <div class="box">
            <div class="label">目前活動量 motion_score（0~1）</div>
            <div class="value" id="motionNow">0.000</div>
          </div>
          <div class="box">
            <div class="label">本次平均活動量</div>
            <div class="value" id="motionAvg">0.000</div>
          </div>
          <div class="box">
            <div class="label">上傳次數 / 擷取次數</div>
            <div class="value"><span id="upCount">0</span> / <span id="capCount">0</span></div>
          </div>
        </div>

        <div class="row g-2 align-items-end">
          <div class="col-md-4">
            <label class="form-label">每幾秒擷取 1 張</label>
            <input type="number" id="camEverySec" class="form-control" min="1" max="60" value="10">
          </div>
          <div class="col-md-4">
            <label class="form-label">JPEG 品質（0~1）</label>
            <input type="number" id="camJpegQ" class="form-control" min="0.3" max="1" step="0.05" value="0.85">
          </div>
          <div class="col-md-4 d-flex gap-2">
            <button class="btn btn-success w-100" id="btnCamStart" type="button">開始</button>
            <button class="btn btn-outline-danger w-100" id="btnCamStop" type="button" disabled>停止</button>
          </div>
        </div>

        <!-- ✅ 活動量設定 -->
        <div class="row g-2 mt-1 align-items-end">
          <div class="col-md-4">
            <label class="form-label">活動量門檻（0~1）</label>
            <input type="number" id="motionThreshold" class="form-control" min="0" max="1" step="0.01" value="0.05">
          </div>
          <div class="col-md-4">
            <label class="form-label">分析解析度</label>
            <select id="motionScale" class="form-select">
              <option value="160">160×90（推薦）</option>
              <option value="120">120×68（更快）</option>
              <option value="240">240×135（更準）</option>
            </select>
          </div>
          <div class="col-md-4">
            <div class="form-check mt-4">
              <input class="form-check-input" type="checkbox" id="skipLowMotion" checked>
              <label class="form-check-label" for="skipLowMotion">
                低於門檻不上傳
              </label>
            </div>
          </div>
        </div>

        <div class="mt-3">
          <div>狀態：<b id="camStatus">—</b></div>
          <div class="muted" style="font-size:12px;" id="camHint">尚未啟動。</div>
        </div>
      </div>

    </div>

    <div class="col-lg-6">
      <div class="card p-3">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <div class="fw-semibold">該 session 擷取圖片</div>
          <div class="muted" id="countText2">0 張</div>
        </div>
        <div id="thumbWrap2" class="thumb-grid"></div>
      </div>
    </div>
  </div>

<?php include 'footer.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
const API = 'camera_capture_api.php';

/* ===== 共用 ===== */
const coursePill = document.getElementById('coursePill');
const courseTimeSelect = document.getElementById('courseTimeSelect');

const thumbWrap2 = document.getElementById('thumbWrap2');
const countText2 = document.getElementById('countText2');

/* ✅ 完全拿掉 Debug：保留空函式避免舊呼叫出錯 */
function setDebug(){}

/* ===== 模式切換 ===== */
const btnModeVideo = document.getElementById('btnModeVideo');
const btnModeWebcam = document.getElementById('btnModeWebcam');
const panelVideo = document.getElementById('panelVideo');
const panelWebcam = document.getElementById('panelWebcam');

function setMode(mode){ // 'video' | 'webcam'
  if (mode === 'video') {
    panelVideo.classList.add('active');
    panelWebcam.classList.remove('active');
    btnModeVideo.className = 'btn btn-primary';
    btnModeWebcam.className = 'btn btn-outline-primary';
    stopWebcam();
  } else {
    panelWebcam.classList.add('active');
    panelVideo.classList.remove('active');
    btnModeWebcam.className = 'btn btn-primary';
    btnModeVideo.className = 'btn btn-outline-primary';
  }
}
btnModeVideo.addEventListener('click', ()=>setMode('video'));
btnModeWebcam.addEventListener('click', ()=>setMode('webcam'));

/* ===== A：影片 ===== */
const dropzone = document.getElementById('dropzone');
const videoFile = document.getElementById('videoFile');
const btnUploadVideo = document.getElementById('btnUploadVideo');
const frameEverySec = document.getElementById('frameEverySec');
const activeThreshold = document.getElementById('activeThreshold');
const videoStatus = document.getElementById('videoStatus');
const videoResult = document.getElementById('videoResult');
const jobBar = document.getElementById('jobBar');
const jobText = document.getElementById('jobText');

/* ===== B：webcam ===== */
const camPreview = document.getElementById('camPreview');
const camCanvas = document.getElementById('camCanvas');
const camEverySec = document.getElementById('camEverySec');
const camJpegQ = document.getElementById('camJpegQ');
const btnCamStart = document.getElementById('btnCamStart');
const btnCamStop = document.getElementById('btnCamStop');
const camStatus = document.getElementById('camStatus');
const camHint = document.getElementById('camHint');

/* ===== 活動量 UI ===== */
const motionNowEl = document.getElementById('motionNow');
const motionAvgEl = document.getElementById('motionAvg');
const motionThresholdEl = document.getElementById('motionThreshold');
const motionScaleEl = document.getElementById('motionScale');
const skipLowMotionEl = document.getElementById('skipLowMotion');
const upCountEl = document.getElementById('upCount');
const capCountEl = document.getElementById('capCount');

let selectedSessionId = null;
let pollingTimer = null;
let camStream = null;
let camTimer = null;
let camUploading = false;

/* ===== 活動量狀態 ===== */
let prevGray = null;          // Uint8Array
let prevW = 0, prevH = 0;
let motionSum = 0;
let motionN = 0;
let uploadedN = 0;
let capturedN = 0;

/* ===== 活動量分析：用小解析度灰階差分（0~1） ===== */
function computeMotionScoreFromCanvas(smallCanvas){
  const ctx = smallCanvas.getContext('2d', { willReadFrequently: true });
  const w = smallCanvas.width, h = smallCanvas.height;
  const img = ctx.getImageData(0, 0, w, h);
  const data = img.data;

  const gray = new Uint8Array(w*h);
  for (let i=0, p=0; i<data.length; i+=4, p++){
    gray[p] = (0.299*data[i] + 0.587*data[i+1] + 0.114*data[i+2]) | 0;
  }

  let score = 0;
  if (prevGray && prevW === w && prevH === h) {
    let diffSum = 0;
    for (let p=0; p<gray.length; p++){
      diffSum += Math.abs(gray[p] - prevGray[p]);
    }
    score = (diffSum / gray.length) / 255;
  }

  prevGray = gray;
  prevW = w; prevH = h;
  return Math.max(0, Math.min(1, score));
}

async function safeJson(res){
  const txt = await res.text();
  try { return JSON.parse(txt); }
  catch(e){ return {success:false, message:'後端回傳非 JSON', raw: txt}; }
}

function setProgress(pct, text){
  const p = Math.max(0, Math.min(100, pct|0));
  jobBar.style.width = p + '%';
  jobBar.textContent = p + '%';
  jobText.textContent = text || '—';
}

dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
dropzone.addEventListener('drop', (e) => {
  e.preventDefault();
  dropzone.classList.remove('dragover');
  if (e.dataTransfer.files && e.dataTransfer.files[0]) videoFile.files = e.dataTransfer.files;
});

/* ===== 課程與 session ===== */
async function loadCourseTimes(dateStr){
  courseTimeSelect.innerHTML = `<option value="">載入中…</option>`;
  const res = await fetch(API + '?action=list_course_times&date=' + encodeURIComponent(dateStr), { credentials:'include' });
  const data = await safeJson(res);

  if (!data.success) {
    courseTimeSelect.innerHTML = `<option value="">無法載入課程</option>`;
    return;
  }

  const items = data.items || [];
  if (!items.length) {
    courseTimeSelect.innerHTML = `<option value="">今天沒有課程時段</option>`;
    return;
  }

  courseTimeSelect.innerHTML = `<option value="">請選擇課程時段…</option>`;
  for (const it of items) {
    const opt = document.createElement('option');
    opt.value = it.course_ti_id;
    opt.textContent = `${it.cour_name}（${it.course_ti_start_time} - ${it.course_ti_end_time}）`;
    courseTimeSelect.appendChild(opt);
  }

  courseTimeSelect.selectedIndex = 1;
  await selectSession();
}

async function selectSession(){
  selectedSessionId = null;
  const ti = Number(courseTimeSelect.value || 0);
  if (!ti) { coursePill.textContent = '請先選課…'; return; }

  const fd = new FormData();
  fd.append('course_ti_id', String(ti));

  const res = await fetch(API + '?action=select_session', { method:'POST', body: fd, credentials:'include' });
  const data = await safeJson(res);

  if (!data.success) {
    coursePill.textContent = '選課失敗';
    return;
  }

  selectedSessionId = Number(data.session_id);
  coursePill.textContent = `Session #${selectedSessionId}｜${data.course_name}`;

  await loadThumbs(selectedSessionId);
}
courseTimeSelect.addEventListener('change', async () => {
  await selectSession();
  if (camTimer) camHint.textContent = '你已切換課程時段；後續擷取將寫入新的 session。';
});

/* ===== 右側縮圖 ===== */
async function loadThumbs(sessionId){
  thumbWrap2.innerHTML = '';
  countText2.textContent = '0 張';
  if (!sessionId) return;

  const res = await fetch(API + '?action=list&session_id=' + encodeURIComponent(sessionId), { credentials:'include' });
  const data = await safeJson(res);
  if (!data.success) return;

  const items = data.items || [];
  countText2.textContent = items.length + ' 張';

  for (const it of items) {
    const a = document.createElement('a');
    a.href = it.file_path;
    a.target = '_blank';

    const img = document.createElement('img');
    img.src = it.thumb_path || it.file_path;
    a.appendChild(img);
    thumbWrap2.appendChild(a);
  }
}

/* ===== A：影片 enqueue + 進度輪詢 ===== */
async function pollJob(jobId){
  const res = await fetch(API + '?action=job_status&job_id=' + encodeURIComponent(jobId), { credentials:'include' });
  const data = await safeJson(res);

  if (!data.success) {
    setProgress(0, data.message || '查詢進度失敗');
    return;
  }

  setProgress(
    data.progress_percent || 0,
    `狀態：${data.status}｜${data.message}｜${data.processed_frames}/${data.total_frames}`
  );

  if (data.status === 'done') {
    videoStatus.textContent = '完成';
    videoResult.textContent = `抽幀 ${data.total_frames} 張`;
    clearInterval(pollingTimer); pollingTimer = null;
    await loadThumbs(selectedSessionId);
  } else if (data.status === 'failed') {
    videoStatus.textContent = '失敗';
    videoResult.textContent = data.message || 'failed';
    clearInterval(pollingTimer); pollingTimer = null;
  }
}

btnUploadVideo.addEventListener('click', async () => {
  const f = videoFile.files && videoFile.files[0];
  if (!f) { videoStatus.textContent = '請先選檔'; return; }

  if (!selectedSessionId) await selectSession();
  if (!selectedSessionId) { videoStatus.textContent = '建立 session 失敗'; return; }

  const every = Math.max(1, Math.min(60, parseInt(frameEverySec.value || '10', 10)));
  const thr = Math.max(0, Math.min(1, parseFloat(activeThreshold.value || '0.08')));

  const fd = new FormData();
  fd.append('session_id', String(selectedSessionId));
  fd.append('frame_every_sec', String(every));
  fd.append('active_threshold', String(thr));
  fd.append('video', f, f.name);

  videoStatus.textContent = '上傳中…';
  videoResult.textContent = '—';
  setProgress(0, '準備上傳…');
  btnUploadVideo.disabled = true;

  const res = await fetch(API + '?action=video_enqueue', { method:'POST', body: fd, credentials:'include' });
  const data = await safeJson(res);

  if (!data.success) {
    videoStatus.textContent = '失敗';
    videoResult.textContent = data.message || 'enqueue 失敗';
    btnUploadVideo.disabled = false;
    return;
  }

  videoStatus.textContent = '已送出';
  videoResult.textContent = `Job #${data.job_id} 背景處理中…（launched=${data.launched}）`;
  setProgress(1, `Job #${data.job_id} launched=${data.launched}`);

  if (pollingTimer) clearInterval(pollingTimer);
  pollingTimer = setInterval(() => pollJob(data.job_id), 1500);

  btnUploadVideo.disabled = false;
});

/* ===== B：Webcam ===== */
async function ensureSessionOrThrow(){
  if (!selectedSessionId) await selectSession();
  if (!selectedSessionId) throw new Error('請先選擇課程時段（需要建立 session）');
}

async function startWebcam(){
  if (camStream) return;
  camStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
  camPreview.srcObject = camStream;
  camStatus.textContent = '已啟動預覽';
  camHint.textContent = '按「開始」後會每 N 秒擷取並分析活動量，符合門檻才上傳。';

  // reset motion stats
  prevGray = null; prevW = 0; prevH = 0;
  motionSum = 0; motionN = 0;
  uploadedN = 0; capturedN = 0;
  motionNowEl.textContent = '0.000';
  motionAvgEl.textContent = '0.000';
  upCountEl.textContent = '0';
  capCountEl.textContent = '0';
}

function stopWebcam(){
  if (camTimer) { clearInterval(camTimer); camTimer = null; }
  if (camStream) {
    camStream.getTracks().forEach(t => t.stop());
    camStream = null;
  }
  camPreview.srcObject = null;
  camStatus.textContent = '已停止';
  camHint.textContent = '尚未啟動。';
  btnCamStart.disabled = false;
  btnCamStop.disabled = true;
}

async function captureAndUploadOne(){
  if (!camStream) return;
  if (camUploading) return;
  camUploading = true;

  try{
    await ensureSessionOrThrow();

    const vw = camPreview.videoWidth || 1280;
    const vh = camPreview.videoHeight || 720;

    // 1) 畫到主 canvas（輸出用）
    camCanvas.width = vw;
    camCanvas.height = vh;
    const ctx = camCanvas.getContext('2d');
    ctx.drawImage(camPreview, 0, 0, vw, vh);

    // 2) 活動量分析：縮小到小 canvas 再做灰階差分
    const targetW = Math.max(80, Math.min(320, parseInt(motionScaleEl.value || '160', 10)));
    const targetH = Math.max(45, Math.round(targetW * (9/16))); // 16:9
    const small = document.createElement('canvas');
    small.width = targetW; small.height = targetH;
    const sctx = small.getContext('2d', { willReadFrequently: true });
    sctx.drawImage(camPreview, 0, 0, targetW, targetH);

    const motionScore = computeMotionScoreFromCanvas(small);
    capturedN++;
    capCountEl.textContent = String(capturedN);

    motionSum += motionScore;
    motionN += 1;
    const avg = motionN > 0 ? (motionSum / motionN) : 0;

    motionNowEl.textContent = motionScore.toFixed(3);
    motionAvgEl.textContent = avg.toFixed(3);

    const thr = Math.max(0, Math.min(1, parseFloat(motionThresholdEl.value || '0.05')));
    const skipLow = !!skipLowMotionEl.checked;

    // 3) 決定是否上傳
    if (skipLow && motionScore < thr) {
      camStatus.textContent = '擷取中…';
      camHint.textContent = `活動量 ${motionScore.toFixed(3)} < 門檻 ${thr.toFixed(2)}，已略過上傳`;
      return;
    }

    // 4) 轉 blob（JPEG）
    const q = Math.max(0.3, Math.min(1, parseFloat(camJpegQ.value || '0.85')));
    const blob = await new Promise(resolve => camCanvas.toBlob(resolve, 'image/jpeg', q));
    if (!blob) throw new Error('擷取失敗（blob 為空）');

    const fd = new FormData();
    fd.append('session_id', String(selectedSessionId));
    fd.append('motion_score', String(motionScore.toFixed(4))); // ✅ 傳給後端
    fd.append('image', blob, `webcam_${Date.now()}.jpg`);

    const res = await fetch(API + '?action=webcam_capture', { method:'POST', body: fd, credentials:'include' });
    const data = await safeJson(res);

    if (!data.success) {
      camStatus.textContent = '上傳失敗';
      camHint.textContent = data.message || 'webcam_capture failed';
      return;
    }

    uploadedN++;
    upCountEl.textContent = String(uploadedN);

    camStatus.textContent = '擷取中…';
    camHint.textContent = `已上傳（motion=${motionScore.toFixed(3)}｜session #${selectedSessionId}）`;
    await loadThumbs(selectedSessionId);

  } finally {
    camUploading = false;
  }
}

btnCamStart.addEventListener('click', async () => {
  try{
    await startWebcam();
    await ensureSessionOrThrow();

    const every = Math.max(1, Math.min(60, parseInt(camEverySec.value || '10', 10)));
    camStatus.textContent = '擷取中…';
    camHint.textContent = `每 ${every} 秒擷取/分析 1 次（session #${selectedSessionId}）`;

    btnCamStart.disabled = true;
    btnCamStop.disabled = false;

    await captureAndUploadOne();
    if (camTimer) clearInterval(camTimer);
    camTimer = setInterval(captureAndUploadOne, every * 1000);

  } catch(err){
    camStatus.textContent = '啟動失敗';
    camHint.textContent = String(err?.message || err);
  }
});
btnCamStop.addEventListener('click', () => stopWebcam());
window.addEventListener('beforeunload', () => stopWebcam());

(async function init(){
  const today = new Date().toISOString().slice(0,10);
  await loadCourseTimes(today);
  setProgress(0, '—');

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    camStatus.textContent = '不支援';
    camHint.textContent = '此瀏覽器不支援 getUserMedia。請改用最新版 Chrome/Edge。';
    btnCamStart.disabled = true;
  }

  setMode('video');
})();
</script>
</body>
</html>
