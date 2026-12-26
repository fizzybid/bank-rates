<?php
/**
 * 六家銀行新台幣利率圖表（RWD，2001 年至今）
 *
 * 讀取同資料夾的 First.json、Taiwan.json、Huanan.json、Land.json、
 * Changhwa.json、Cooperative.json，畫出固定利率與機動利率的階梯走勢圖。
 * 可選擇：銀行（第一／臺灣／華南／土地／彰化／合作金庫）、存款種類（定期存款／定期儲蓄存款）、期別、顯示期間。
 *
 * 使用方式：
 *   1. 將 Chart.php 與六個 JSON 資料檔放在同一資料夾（網頁伺服器目錄）。
 *   2. 瀏覽器開啟 Chart.php。
 *   3. 本機測試可用 PHP 內建伺服器：php -S localhost:8000
 *      然後開啟 http://localhost:8000/Chart.php
 *
 * 亦可帶參數指定預設選項，例如：
 *   Chart.php?bank=taiwan&type=time_deposit&tenor=3m&range=10
 *   bank : first | taiwan | huanan | land | changhwa | cooperative
 *   type : time_deposit（定期存款）| time_savings_deposit（定期儲蓄存款）
 *   tenor: 1m | 3m | 6m | 9m | 1y | 2y | 3y（定儲僅 1y/2y/3y）
 *   range: all | 20 | 10 | 5（年）
 *
 * 不需任何外部函式庫（圖表以 Canvas 繪製），離線亦可使用。
 * 需求：PHP 7.4 以上。
 */

declare(strict_types=1);

$bankFiles = [
    'first'       => 'First.json',
    'taiwan'      => 'Taiwan.json',
    'huanan'      => 'Huanan.json',
    'land'        => 'Land.json',
    'changhwa'    => 'Changhwa.json',
    'cooperative' => 'Cooperative.json',
];
$error = null;
$payload = ['banks' => []];

foreach ($bankFiles as $key => $file) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
    if (!is_file($path)) {
        continue;
    }
    $raw = file_get_contents($path);
    $data = $raw === false ? null : json_decode($raw, true);
    if (is_array($data) && !empty($data['records']) && is_array($data['records'])) {
        $payload['banks'][$key] = [
            'meta'    => $data['meta'] ?? null,
            'records' => array_values($data['records']),
        ];
    }
}
if (empty($payload['banks'])) {
    $error = '找不到銀行利率 JSON 資料檔，或資料格式不正確。'
        . '請先執行 BankRates.php 建立資料，並將 JSON 檔與本程式放在同一資料夾。';
}

$bank  = $_GET['bank']  ?? 'first';
if (!isset($bankFiles[$bank]) || !isset($payload['banks'][$bank])) {
    $bank = $payload['banks'] ? array_key_first($payload['banks']) : 'first';
}
$type  = $_GET['type']  ?? 'time_savings_deposit';
$tenor = $_GET['tenor'] ?? '1y';
$range = $_GET['range'] ?? 'all';
if (!in_array($type, ['time_deposit', 'time_savings_deposit'], true)) {
    $type = 'time_savings_deposit';
}
if (!in_array($tenor, ['1m', '3m', '6m', '9m', '1y', '2y', '3y'], true)) {
    $tenor = '1y';
}
if ($type === 'time_savings_deposit' && !in_array($tenor, ['1y', '2y', '3y'], true)) {
    $tenor = '1y';
}
if (!in_array($range, ['all', '20', '10', '5'], true)) {
    $range = 'all';
}

$payloadJson = json_encode(
    $payload,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>六家銀行新台幣利率走勢（2001 年至今）</title>
<style>
  :root{
    --bg:#f4f6f9; --card:#ffffff; --text:#17202b; --muted:#66727f;
    --border:#dde3ea; --grid:#e7ecf1; --fixed:#2563eb; --floating:#e8890c;
    --control-bg:#ffffff; --chip-active:#17202b; --chip-active-text:#ffffff;
    --shadow:0 1px 3px rgba(16,24,40,.06),0 8px 24px rgba(16,24,40,.05);
  }
  @media (prefers-color-scheme: dark){
    :root{
      --bg:#10151c; --card:#171e28; --text:#e8edf3; --muted:#9aa7b5;
      --border:#2a3442; --grid:#26303e; --fixed:#5b8cff; --floating:#f5a623;
      --control-bg:#1d2632; --chip-active:#e8edf3; --chip-active-text:#10151c;
      --shadow:none;
    }
  }
  *{box-sizing:border-box}
  body{
    margin:0; background:var(--bg); color:var(--text);
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Noto Sans TC",
      "PingFang TC","Microsoft JhengHei",sans-serif;
    -webkit-text-size-adjust:100%;
  }
  .wrap{max-width:1080px;margin:0 auto;padding:20px 16px 40px}
  .card{
    background:var(--card);border:1px solid var(--border);
    border-radius:16px;box-shadow:var(--shadow);padding:20px;
  }
  h1{font-size:clamp(20px,4vw,28px);margin:0 0 4px;line-height:1.25}
  .subtitle{color:var(--muted);font-size:14px;margin:0 0 16px}
  .controls{
    display:flex;flex-wrap:wrap;gap:14px 20px;align-items:flex-end;
    padding:14px 0;border-top:1px solid var(--border);
    border-bottom:1px solid var(--border);margin-bottom:8px;
  }
  .control-group{display:flex;flex-direction:column;gap:6px}
  .control-group>span{font-size:12px;color:var(--muted);letter-spacing:.04em}
  .chips{display:flex;flex-wrap:wrap;gap:6px}
  .chip{
    appearance:none;border:1px solid var(--border);background:var(--control-bg);
    color:var(--text);border-radius:999px;padding:7px 13px;font-size:14px;
    cursor:pointer;line-height:1.2;min-height:36px;
  }
  .chip:hover{border-color:var(--muted)}
  .chip[aria-pressed="true"]{
    background:var(--chip-active);color:var(--chip-active-text);
    border-color:var(--chip-active);font-weight:600;
  }
  .legend{display:flex;flex-wrap:wrap;gap:8px 20px;margin:12px 2px 4px;font-size:14px}
  .legend .item{display:inline-flex;align-items:center;gap:7px}
  .swatch{width:22px;height:4px;border-radius:2px;display:inline-block}
  .swatch.fixed{background:var(--fixed)}
  .swatch.floating{background:var(--floating)}
  .chart-box{position:relative;width:100%}
  canvas{display:block;width:100%;touch-action:pan-y}
  .tooltip{
    position:absolute;pointer-events:none;opacity:0;transition:opacity .12s;
    background:var(--card);border:1px solid var(--border);border-radius:10px;
    box-shadow:var(--shadow);padding:9px 11px;font-size:13px;line-height:1.55;
    white-space:nowrap;z-index:3;
  }
  .tooltip .date{font-weight:700;margin-bottom:2px}
  .dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px}
  .stats{
    display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:14px;
  }
  .stat{
    border:1px solid var(--border);border-radius:12px;padding:12px 14px;min-width:0;
  }
  .stat .label{font-size:12px;color:var(--muted);margin-bottom:3px}
  .stat .value{font-size:clamp(17px,3.4vw,22px);font-weight:700;white-space:nowrap}
  .stat .note{font-size:12px;color:var(--muted);margin-top:2px}
  .table-card{margin-top:16px}
  .table-card h2{font-size:17px;margin:0 0 4px}
  .table-scroll{overflow:auto;max-height:420px;-webkit-overflow-scrolling:touch}
  table{border-collapse:collapse;width:100%;font-size:14px;min-width:420px}
  th,td{padding:9px 10px;text-align:right;border-bottom:1px solid var(--border);
    font-variant-numeric:tabular-nums;white-space:nowrap}
  th{position:sticky;top:0;background:var(--card);color:var(--muted);
    font-weight:600;font-size:13px;z-index:1}
  th:first-child,td:first-child{text-align:left}
  .footnote{color:var(--muted);font-size:13px;line-height:1.7;margin-top:14px}
  .error{
    border:1px solid #e5a3a3;background:#fdf0f0;color:#8a2020;
    border-radius:12px;padding:16px;line-height:1.7;
  }
  @media (max-width:720px){
    .wrap{padding:12px 10px 28px}
    .card{padding:16px 14px;border-radius:14px}
    .stats{grid-template-columns:repeat(2,1fr)}
    .controls{gap:12px}
    .control-group{flex:1 1 100%}
  }
  @media print{
    body{background:#fff}.controls{display:none}
    .card{box-shadow:none}.table-scroll{max-height:none;overflow:visible}
  }
</style>
</head>
<body>
<div class="wrap">
  <section class="card" aria-label="銀行利率圖表">
    <h1 id="title">銀行利率走勢</h1>
    <p class="subtitle">新台幣一般存款牌告年利率（%），固定與機動利率，階梯圖（調整後維持至下次調整）</p>

<?php if ($error !== null): ?>
    <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
<?php else: ?>
    <div class="controls">
      <div class="control-group">
        <span>銀行</span>
        <div class="chips" id="bankChips" role="group" aria-label="銀行"></div>
      </div>
      <div class="control-group">
        <span>存款種類</span>
        <div class="chips" id="typeChips" role="group" aria-label="存款種類"></div>
      </div>
      <div class="control-group">
        <span>期別</span>
        <div class="chips" id="tenorChips" role="group" aria-label="期別"></div>
      </div>
      <div class="control-group">
        <span>顯示期間</span>
        <div class="chips" id="rangeChips" role="group" aria-label="顯示期間"></div>
      </div>
    </div>

    <div class="legend" aria-hidden="true">
      <span class="item"><span class="swatch fixed"></span>固定利率</span>
      <span class="item"><span class="swatch floating"></span>機動利率</span>
    </div>

    <div class="chart-box" id="chartBox">
      <canvas id="chart" role="img" aria-label="固定與機動利率走勢圖"></canvas>
      <div class="tooltip" id="tooltip"></div>
    </div>

    <div class="stats" id="stats"></div>
    <p class="footnote" id="footnote"></p>
  </section>

  <section class="card table-card" aria-label="利率變化紀錄">
    <h2 id="tableTitle">變化紀錄</h2>
    <p class="subtitle" id="tableSubtitle"></p>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>日期</th><th>固定利率 (%)</th><th>機動利率 (%)</th><th>機動 − 固定</th>
          </tr>
        </thead>
        <tbody id="tableBody"></tbody>
      </table>
    </div>
  </section>
<?php endif; ?>
</div>

<?php if ($error === null): ?>
<script>
'use strict';
const DATA = <?= $payloadJson ?>;
const BANKS = [
  {key:'first',       label:'第一銀行', file:'First.json'},
  {key:'taiwan',      label:'臺灣銀行', file:'Taiwan.json'},
  {key:'huanan',      label:'華南銀行', file:'Huanan.json'},
  {key:'land',        label:'土地銀行', file:'Land.json'},
  {key:'changhwa',    label:'彰化銀行', file:'Changhwa.json'},
  {key:'cooperative', label:'合作金庫', file:'Cooperative.json'}
];
const INITIAL = {
  bank: <?= json_encode($bank) ?>,
  type: <?= json_encode($type) ?>,
  tenor: <?= json_encode($tenor) ?>,
  range: <?= json_encode($range) ?>
};

const TYPES = [
  {key:'time_savings_deposit', label:'定期儲蓄存款'},
  {key:'time_deposit',         label:'定期存款'}
];
const TENORS = [
  {key:'1m', label:'1個月'},
  {key:'3m', label:'3個月'},
  {key:'6m', label:'6個月'},
  {key:'9m', label:'9個月'},
  {key:'1y', label:'1年'},
  {key:'2y', label:'2年'},
  {key:'3y', label:'3年'}
];
const RANGES = [
  {key:'all', label:'全部'},
  {key:'20',  label:'近20年'},
  {key:'10',  label:'近10年'},
  {key:'5',   label:'近5年'}
];

const state = {...INITIAL};
let hoverIndex = -1;
let view = null; // 目前繪圖座標換算與可見資料

const $ = id => document.getElementById(id);
const canvas = $('chart');
const ctx = canvas.getContext('2d');
const tooltip = $('tooltip');

function tenorsFor(type){
  return type === 'time_savings_deposit'
    ? TENORS.filter(t => ['1y','2y','3y'].includes(t.key))
    : TENORS;
}
function tenorLabel(key){
  const t = TENORS.find(t => t.key === key);
  return t ? t.label : key;
}
function typeLabel(key){
  const t = TYPES.find(t => t.key === key);
  return t ? t.label : key;
}
function parseDate(s){
  const p = String(s).split('-').map(Number);
  return Date.UTC(p[0], (p[1] || 1) - 1, p[2] || 1);
}
function fmtRate(v){
  return v === null || v === undefined ? '—' : Number(v).toFixed(3).replace(/0+$/,'').replace(/\.$/,'.0');
}
function cssVar(name){
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

/** 依目前選擇取出資料點；期間篩選時保留期初前最後一筆，維持階梯連續 */
function getPoints(){
  const all = (DATA.banks[state.bank] || {records:[]}).records
    .map(r => {
      const cell = (r[state.type] || {})[state.tenor] || {};
      return {
        date: r.date,
        time: parseDate(r.date),
        fixed: cell.fixed ?? null,
        floating: cell.floating ?? null
      };
    })
    .filter(p => p.fixed !== null || p.floating !== null)
    .sort((a,b) => a.time - b.time);

  if (!all.length) return {points:[], tablePoints:[], startTime:0, endTime:0};

  const lastTime = all[all.length - 1].time;
  const endTime = Math.max(lastTime, Date.now());
  let startTime = all[0].time;
  if (state.range !== 'all'){
    const years = Number(state.range);
    const d = new Date(lastTime);
    startTime = Date.UTC(d.getUTCFullYear() - years, d.getUTCMonth(), d.getUTCDate());
  }

  const inRange = all.filter(p => p.time >= startTime);
  const before = all.filter(p => p.time < startTime);
  const points = [];
  if (before.length && inRange.length){
    const carry = {...before[before.length - 1], time:startTime, date:dateLabel(startTime), carry:true};
    points.push(carry);
  }
  points.push(...inRange);
  return {points, tablePoints:inRange, startTime, endTime};
}
function dateLabel(time){
  const d = new Date(time);
  return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2,'0');
}

/* ---------------- 控制項 ---------------- */
function buildChips(el, options, current, onPick){
  el.innerHTML = '';
  options.forEach(opt => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'chip';
    btn.textContent = opt.label;
    btn.setAttribute('aria-pressed', String(opt.key === current));
    btn.addEventListener('click', () => onPick(opt.key));
    el.appendChild(btn);
  });
}
function bankLabel(key){
  const b = BANKS.find(b => b.key === key);
  return b ? b.label : key;
}
function renderControls(){
  buildChips($('bankChips'),
    BANKS.filter(b => DATA.banks[b.key]), state.bank, key => {
    state.bank = key;
    update();
  });
  buildChips($('typeChips'), TYPES, state.type, key => {
    state.type = key;
    if (!tenorsFor(key).some(t => t.key === state.tenor)) state.tenor = '1y';
    update();
  });
  buildChips($('tenorChips'), tenorsFor(state.type), state.tenor, key => {
    state.tenor = key;
    update();
  });
  buildChips($('rangeChips'), RANGES, state.range, key => {
    state.range = key;
    update();
  });
}
function syncUrl(){
  const q = new URLSearchParams(state);
  history.replaceState(null, '', location.pathname + '?' + q.toString());
}

/* ---------------- 繪圖 ---------------- */
function draw(){
  const box = $('chartBox');
  const width = box.clientWidth;
  if (!width) return;
  const height = Math.max(280, Math.min(460, Math.round(width * 0.46)));
  const dpr = window.devicePixelRatio || 1;
  canvas.style.height = height + 'px';
  canvas.width = Math.round(width * dpr);
  canvas.height = Math.round(height * dpr);
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, width, height);

  const {points, startTime, endTime} = getPoints();
  if (!points.length){
    ctx.fillStyle = cssVar('--muted');
    ctx.font = '14px sans-serif';
    ctx.fillText('此選擇沒有資料', 16, 32);
    view = null;
    return;
  }

  const values = [];
  points.forEach(p => {
    if (p.fixed !== null) values.push(p.fixed);
    if (p.floating !== null) values.push(p.floating);
  });
  let min = Math.min(...values), max = Math.max(...values);
  const pad = Math.max((max - min) * 0.12, 0.05);
  min -= pad; max += pad;

  const margin = {left: width < 560 ? 42 : 52, right: width < 560 ? 44 : 58, top:18, bottom:34};
  const plotW = width - margin.left - margin.right;
  const plotH = height - margin.top - margin.bottom;
  const x = t => margin.left + (t - startTime) / (endTime - startTime) * plotW;
  const y = v => margin.top + (max - v) / (max - min) * plotH;
  view = {points, startTime, endTime, margin, plotW, plotH, width, height, x, y};

  const muted = cssVar('--muted'), grid = cssVar('--grid');
  ctx.font = '12px sans-serif';

  // 水平格線與 Y 軸
  const decimals = (max - min) < 0.5 ? 3 : 2;
  for (let i = 0; i <= 4; i++){
    const v = min + (max - min) * i / 4;
    const yy = y(v);
    ctx.strokeStyle = grid;
    ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(margin.left, yy); ctx.lineTo(width - margin.right, yy); ctx.stroke();
    ctx.fillStyle = muted;
    ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    ctx.fillText(v.toFixed(decimals), margin.left - 8, yy);
  }

  // X 軸年份
  const startYear = new Date(startTime).getUTCFullYear();
  const endYear = new Date(endTime).getUTCFullYear();
  const spanYears = Math.max(1, endYear - startYear);
  const maxLabels = Math.max(3, Math.floor(plotW / 64));
  let step = 1;
  while (spanYears / step > maxLabels) step = step < 2 ? 2 : step < 5 ? 5 : step + 5;
  ctx.fillStyle = muted;
  ctx.textAlign = 'center'; ctx.textBaseline = 'top';
  for (let yr = Math.ceil(startYear / step) * step; yr <= endYear; yr += step){
    const t = Date.UTC(yr, 0, 1);
    if (t < startTime || t > endTime) continue;
    ctx.fillText(String(yr), x(t), height - margin.bottom + 9);
  }

  // 階梯線
  const series = [
    {key:'fixed',    color:cssVar('--fixed')},
    {key:'floating', color:cssVar('--floating')}
  ];
  series.forEach(s => {
    ctx.strokeStyle = s.color;
    ctx.lineWidth = 2.5;
    ctx.lineJoin = 'round';
    ctx.beginPath();
    let started = false, prevY = null;
    points.forEach(p => {
      const v = p[s.key];
      if (v === null) return;
      const px = x(p.time), py = y(v);
      if (!started){ ctx.moveTo(px, py); started = true; }
      else { ctx.lineTo(px, prevY); ctx.lineTo(px, py); }
      prevY = py;
    });
    if (started && prevY !== null) ctx.lineTo(x(endTime), prevY);
    ctx.stroke();

    // 變化點
    ctx.fillStyle = s.color;
    points.forEach(p => {
      if (p[s.key] === null || p.carry) return;
      ctx.beginPath();
      ctx.arc(x(p.time), y(p[s.key]), 3, 0, Math.PI * 2);
      ctx.fill();
    });

    // 最新值標籤
    const lastPoint = [...points].reverse().find(p => p[s.key] !== null);
    if (lastPoint){
      ctx.fillStyle = s.color;
      ctx.font = 'bold 13px sans-serif';
      ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
      ctx.fillText(fmtRate(lastPoint[s.key]), width - margin.right + 7, y(lastPoint[s.key]));
      ctx.font = '12px sans-serif';
    }
  });

  // Hover 十字線與標記
  if (hoverIndex >= 0 && points[hoverIndex]){
    const p = points[hoverIndex];
    const px = x(p.time);
    ctx.strokeStyle = muted;
    ctx.lineWidth = 1;
    ctx.setLineDash([4,4]);
    ctx.beginPath(); ctx.moveTo(px, margin.top); ctx.lineTo(px, height - margin.bottom); ctx.stroke();
    ctx.setLineDash([]);
    series.forEach(s => {
      if (p[s.key] === null) return;
      ctx.fillStyle = s.color;
      ctx.strokeStyle = cssVar('--card');
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.arc(px, y(p[s.key]), 5.5, 0, Math.PI * 2);
      ctx.fill(); ctx.stroke();
    });
  }
}

/* ---------------- 統計與表格 ---------------- */
function renderStatsAndTable(){
  const {tablePoints} = getPoints();
  const title = bankLabel(state.bank) + tenorLabel(state.tenor) + typeLabel(state.type) + '利率走勢';
  $('title').textContent = title;
  document.title = title;
  canvas.setAttribute('aria-label', title + '，固定與機動利率');

  const stats = $('stats');
  const body = $('tableBody');
  if (!tablePoints.length){
    stats.innerHTML = '';
    body.innerHTML = '<tr><td colspan="4">沒有資料</td></tr>';
    return;
  }

  const latest = tablePoints[tablePoints.length - 1];
  const allValues = [];
  tablePoints.forEach(p => {
    if (p.fixed !== null) allValues.push(p.fixed);
    if (p.floating !== null) allValues.push(p.floating);
  });
  const hi = Math.max(...allValues), lo = Math.min(...allValues);
  const rangeLabel = state.range === 'all' ? '全部期間' : '近' + state.range + '年';

  const cards = [
    {label:'最新固定利率', value:fmtRate(latest.fixed) + '%', note:latest.date},
    {label:'最新機動利率', value:fmtRate(latest.floating) + '%', note:latest.date},
    {label:rangeLabel + '最高', value:fmtRate(hi) + '%', note:'固定／機動取高'},
    {label:rangeLabel + '最低', value:fmtRate(lo) + '%', note:'固定／機動取低'}
  ];
  stats.innerHTML = cards.map(c =>
    '<div class="stat"><div class="label">' + c.label + '</div>' +
    '<div class="value">' + c.value + '</div>' +
    '<div class="note">' + c.note + '</div></div>'
  ).join('');

  $('tableTitle').textContent = tenorLabel(state.tenor) + typeLabel(state.type) + '變化紀錄';
  $('tableSubtitle').textContent = rangeLabel + '共 ' + tablePoints.length + ' 筆（利率有變化時才記錄）';
  body.innerHTML = [...tablePoints].reverse().map(p => {
    const diff = (p.fixed !== null && p.floating !== null)
      ? (p.floating - p.fixed >= 0 ? '+' : '') + (p.floating - p.fixed).toFixed(3)
      : '—';
    return '<tr><td>' + p.date + '</td><td>' + fmtRate(p.fixed) + '</td><td>' +
      fmtRate(p.floating) + '</td><td>' + diff + '</td></tr>';
  }).join('');

  const meta = (DATA.banks[state.bank] || {}).meta || {};
  const checked = meta.last_checked_at ? '資料最後檢查：' + meta.last_checked_at + '。' : '';
  $('footnote').textContent =
    checked + '歷史資料為中央銀行月資料（日期為年月），最新牌告為' + bankLabel(state.bank) + '官網資料；' +
    '一般存款牌告，不含大額存款與優利專案。實際利率以該銀行公告為準。';
}

function update(){
  hoverIndex = -1;
  tooltip.style.opacity = '0';
  renderControls();
  syncUrl();
  draw();
  renderStatsAndTable();
}

/* ---------------- Hover / Touch ---------------- */
function handlePointer(event){
  if (!view) return;
  const rect = canvas.getBoundingClientRect();
  const clientX = event.touches ? event.touches[0].clientX : event.clientX;
  const px = clientX - rect.left;
  const {points, margin, plotW, startTime, endTime, width} = view;
  if (px < margin.left || px > width - margin.right){
    hoverIndex = -1;
    tooltip.style.opacity = '0';
    draw();
    return;
  }
  const time = startTime + (px - margin.left) / plotW * (endTime - startTime);
  // 階梯圖：取該日期當時生效的紀錄（時間 <= 游標日期的最後一筆）
  let idx = 0;
  points.forEach((p, i) => { if (p.time <= time) idx = i; });
  hoverIndex = idx;
  draw();

  const p = points[idx];
  tooltip.innerHTML =
    '<div class="date">' + p.date + (p.carry ? '（期初）' : '') + '</div>' +
    '<div><span class="dot" style="background:' + cssVar('--fixed') + '"></span>固定 ' +
      fmtRate(p.fixed) + '%</div>' +
    '<div><span class="dot" style="background:' + cssVar('--floating') + '"></span>機動 ' +
      fmtRate(p.floating) + '%</div>';
  tooltip.style.opacity = '1';
  const tipW = tooltip.offsetWidth;
  let left = px + 14;
  if (left + tipW > width - 4) left = px - tipW - 14;
  tooltip.style.left = Math.max(4, left) + 'px';
  tooltip.style.top = '14px';
}
canvas.addEventListener('mousemove', handlePointer);
canvas.addEventListener('touchstart', handlePointer, {passive:true});
canvas.addEventListener('touchmove', handlePointer, {passive:true});
canvas.addEventListener('mouseleave', () => {
  hoverIndex = -1;
  tooltip.style.opacity = '0';
  draw();
});

let resizeTimer = null;
window.addEventListener('resize', () => {
  clearTimeout(resizeTimer);
  resizeTimer = setTimeout(draw, 120);
});
if (window.matchMedia){
  window.matchMedia('(prefers-color-scheme: dark)')
    .addEventListener?.('change', draw);
}

update();
</script>
<?php endif; ?>
</body>
</html>
