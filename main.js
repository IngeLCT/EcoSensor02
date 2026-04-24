/* main.js — versión Hostinger SQL (sin Firebase)
   - Lee la API pública /api/read.php (sin API Key) para consultar datos
   - Conserva la UI/UX y funciones actuales
*/

// Inicializa la librería de alerta (usa el umbral definido dentro de stale-alert.js)
if (typeof window.staleInit === "function") { window.staleInit(); }

// --- Config API ---
const API_BASE = "/api/read.php";
const MIN_VALID_YEAR = 2025;

async function apiGet(op, params = {}) {
  const url = new URL(API_BASE, window.location.origin);
  url.searchParams.set("op", op);
  for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
  const res = await fetch(url.toString(), { cache: "no-store" });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  return await res.json();
}

// --- Estado global (para UI)
let fechaInicioGlobal = null;
let horaInicioGlobal  = null;
let ubicacionGlobal   = null;
let ESPIDGlobal       = null;
let ultimaFechaGlobal = null;
let ultimaHoraGlobal  = null;
let ultimoIdMostrado  = null;

// ---- Helpers
function isValidStr(v){
  return v !== undefined && v !== null && String(v).trim() !== '' && String(v).toLowerCase() !== 'nan';
}

function parseYearFromFecha(fechaStr){
  if (!isValidStr(fechaStr)) return null;
  const s = String(fechaStr).trim();
  const m = s.match(/(\d{4})$/);
  if (!m) return null;
  const year = Number(m[1]);
  return Number.isFinite(year) ? year : null;
}

function isValidFechaMinYear(fechaStr, minYear = MIN_VALID_YEAR){
  const year = parseYearFromFecha(fechaStr);
  return Number.isFinite(year) && year >= minYear;
}

function updateTimeInfoUI() {
  const timeInfo = document.getElementById("time-info");
  if (!timeInfo) return;

  const hayAlgo = (v) => v !== null && v !== undefined && String(v).trim() !== "";

  if (!hayAlgo(ultimaFechaGlobal) && !hayAlgo(ultimaHoraGlobal)) {
    timeInfo.innerHTML = "";
    return;
  }

  timeInfo.innerHTML =
    '<strong>Fecha Última Medición:</strong> ' + (ultimaFechaGlobal ?? '') + '<br>' +
    '<strong>Hora Última Medición:</strong> ' + (ultimaHoraGlobal ?? '') + ' <span style="font-size: 0.95em; color: #555;">(hora local del dispositivo)</span>';
}

function hasAnyStatic(){
  return [ESPIDGlobal, horaInicioGlobal, ubicacionGlobal, fechaInicioGlobal].some(isValidStr);
}

function clearStaticInfoUI(){
  const staticP = document.getElementById('T-I-Static');
  const idEl = document.getElementById('ID');
  if (staticP) staticP.innerHTML = '';
  if (idEl) idEl.innerHTML = '';
}

function updateStaticInfoUI(){
  if (!hasAnyStatic()){
    clearStaticInfoUI();
    return;
  }

  const staticP = document.getElementById('T-I-Static');
  const idEl = document.getElementById('ID');

  if (staticP){
    staticP.innerHTML =
      '<strong>Fecha de inicio:</strong> ' + (fechaInicioGlobal ?? '') + ' <br>' +
      '<strong>Hora de inicio:</strong> ' + (horaInicioGlobal ?? '') + '<br>' +
      '<strong>Ubicación:</strong> ' + (ubicacionGlobal ?? '');
  }
  if (idEl){
    idEl.innerHTML = `<strong>ID:</strong> ${ESPIDGlobal ?? ''}<br>`;
  }
}

// Tabla vacía/placeholder
function prepararTablaVacia(){
  const tbl = document.getElementById('data-table');
  if (tbl && !tbl.dataset.prepared) {
    tbl.dataset.prepared = '1';
    tbl.innerHTML = `<tr><th>Mediciones</th><th>Valor</th><th>Unidad</th></tr>`;
  }
  if (!document.getElementById('waiting-msg')) {
    const msg = document.createElement('div');
    msg.id = 'waiting-msg';
    msg.style.cssText = [
      'margin:20px 0','width:100%','display:block','text-align:center',
      'font-size:32px','font-weight:700','color:#000'
    ].join(';');
    msg.textContent = 'Esperando Datos...';
    const tableEl = document.getElementById('data-table');
    if (tableEl && tableEl.parentNode) tableEl.parentNode.insertBefore(msg, tableEl);
  }
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', prepararTablaVacia);
} else {
  prepararTablaVacia();
}

// --------- Render tabla ---------
function renderUltimaMedicion(data){
  if (!data) return;
  const wait = document.getElementById('waiting-msg');
  if (wait) wait.remove();

  const dataTable = document.getElementById("data-table");
  if (!dataTable.querySelector('th')) {
    dataTable.innerHTML = '<tr><th>Mediciones</th><th>Valor</th><th>Unidad</th></tr>';
  }

  const rows = [
    `<tr><td>PM1.0</td><td>${data.pm1p0 ?? '0'}</td><td>µg/m³</td></tr>`,
    `<tr><td>PM2.5</td><td>${data.pm2p5 ?? '0'}</td><td>µg/m³</td></tr>`,
    `<tr><td>PM4.0</td><td>${data.pm4p0 ?? '0'}</td><td>µg/m³</td></tr>`,
    `<tr><td>PM10.0</td><td>${data.pm10p0 ?? '0'}</td><td>µg/m³</td></tr>`,
    `<tr><td>VOC</td><td>${Math.round(data.voc ?? 0)}</td><td>Index</td></tr>`,
    `<tr><td>NOx</td><td>${Math.round(data.nox ?? 0)}</td><td>Index</td></tr>`,
    `<tr><td>CO2</td><td>${data.co2 ?? '0'}</td><td>ppm</td></tr>`,
    `<tr><td>Temperatura</td><td>${data.cTe ?? '0'}</td><td>°C</td></tr>`,
    `<tr><td>Humedad Relativa</td><td>${Math.round(data.cHu ?? 0)}</td><td>%</td></tr>`
  ];

  const header = dataTable.querySelector('tr');
  dataTable.innerHTML = header.outerHTML + rows.join('');
}

function applySummaryToUI(summary) {
  if (!summary || !summary.ok) return;

  const first = summary.first_row || null;
  const latest = summary.latest_row || null;
  const latestLocation = summary.latest_location_row || null;

  if (first) {
    if (isValidStr(first.id)) ESPIDGlobal = first.id;
    if (isValidFechaMinYear(first.fecha)) fechaInicioGlobal = first.fecha;
    if (isValidStr(first.hora)) horaInicioGlobal = first.hora;
    else if (isValidStr(first.inicio)) horaInicioGlobal = first.inicio;
  }

  if (latestLocation && isValidStr(latestLocation.ciudad)) {
    ubicacionGlobal = latestLocation.ciudad;
  } else if (latest && isValidStr(latest.ciudad)) {
    ubicacionGlobal = latest.ciudad;
  }

  if (latest) {
    if (isValidStr(latest.fecha)) ultimaFechaGlobal = latest.fecha;
    if (isValidStr(latest.hora)) ultimaHoraGlobal = latest.hora;

    console.log("Debug sensores summary:", {
    sen55_temp_dbg: latest.sen55_temp_dbg ?? null,
    sen55_hum_dbg: latest.sen55_hum_dbg ?? null,
    });

    renderUltimaMedicion(latest);
    ultimoIdMostrado = latest._row_id ?? null;

    if (typeof window.staleMarkUpdate === "function") {
      const msData = latest?.ts_utc ? Date.parse(latest.ts_utc) : null;
      window.staleMarkUpdate(Number.isFinite(msData) ? msData : null);
    }
  }

  updateTimeInfoUI();
  updateStaticInfoUI();
}

// --------- Carga inicial ---------
async function loadInitialSummary_HTTP(){
  try{
    const summary = await apiGet("summary");
    if (summary && summary.ok) {
      applySummaryToUI(summary);
      return;
    }
  }catch(e){
    console.warn("summary failed", e);
  }

  // Fallback por compatibilidad si summary todavía no existe en el backend
  try{
    const first = await apiGet("first");
    if (first && first.ok && first.row){
      const entry = first.row;
      if (isValidStr(entry.id)) ESPIDGlobal = entry.id;
      if (isValidFechaMinYear(entry.fecha)) fechaInicioGlobal = entry.fecha;
      if (isValidStr(entry.hora)) horaInicioGlobal = entry.hora;
      else if (isValidStr(entry.inicio)) horaInicioGlobal = entry.inicio;
    }
  }catch(e){
    console.warn("first failed", e);
  }

  try{
    const latest = await apiGet("latest");
    if (latest && latest.ok && latest.row){
      const last = latest.row;
      if (isValidStr(last.hora))  ultimaHoraGlobal = last.hora;
      if (isValidStr(last.fecha)) ultimaFechaGlobal = last.fecha;
      if (isValidStr(last.ciudad)) ubicacionGlobal = last.ciudad;

      renderUltimaMedicion(last);
      updateTimeInfoUI();
      updateStaticInfoUI();

      if (typeof window.staleMarkUpdate === "function") {
        const msData = last?.ts_utc ? Date.parse(last.ts_utc) : null;
        window.staleMarkUpdate(Number.isFinite(msData) ? msData : null);
      }
      ultimoIdMostrado = last._row_id ?? null;
    }
  }catch(e){
    console.warn("latest failed", e);
  }
}
loadInitialSummary_HTTP();

// --------- “Suscripción” por polling ---------
let pollTimer = null;
function startPollingLatest(intervalMs = 8000){
  if (pollTimer) clearInterval(pollTimer);

  pollTimer = setInterval(async ()=>{
    try{
      const latest = await apiGet("latest");
      if (latest && latest.ok && latest.row){
        const row = latest.row;
        if (ultimoIdMostrado !== row._row_id){
          console.log("Debug sensores latest:", {
          sen55_temp_dbg: row.sen55_temp_dbg ?? null,
          sen55_hum_dbg: row.sen55_hum_dbg ?? null,
          });
          renderUltimaMedicion(row);

          if (isValidStr(row.hora))  ultimaHoraGlobal = row.hora;
          if (isValidStr(row.fecha)) ultimaFechaGlobal = row.fecha;
          updateTimeInfoUI();

          if (typeof window.staleMarkUpdate === "function") {
            const msData = row?.ts_utc ? Date.parse(row.ts_utc) : null;
            window.staleMarkUpdate(Number.isFinite(msData) ? msData : null);
          }

          ultimoIdMostrado = row._row_id ?? ultimoIdMostrado;
        }
      }

      // Ubicación siempre debe ser la más reciente recibida con ciudad válida
      const latestLocation = await apiGet("latest_location");
      if (latestLocation && latestLocation.ok && latestLocation.row && isValidStr(latestLocation.row.ciudad)) {
        ubicacionGlobal = latestLocation.row.ciudad;
        updateStaticInfoUI();
      }
    }catch(e){
      // silencio
    }
  }, intervalMs);
}
startPollingLatest(8000);

// ---- CSV (historial completo) ----
function descargarCSV() {
  window.location.href = "/api/export_csv.php";
}

document.addEventListener("DOMContentLoaded", () => {
  const btn = document.getElementById("btn-csv");
  if (btn) {
    btn.addEventListener("click", descargarCSV);
  }
});
