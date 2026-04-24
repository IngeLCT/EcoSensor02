// grafvocnox.js — versión SQL (Hostinger) sin Firebase, umbral 90 %
(function () {
  'use strict';

  const MAX_BARS = 24;
  const INITIAL_FETCH_LIMIT = 5000;  // histórico suficiente para agregación
  const SAMPLE_BASE_MIN = 5;         // muestras llegan cada 5 minutos
  const COVERAGE_THRESHOLD = 0.90;   // << umbral 90 %

  // Endpoint backend
  const API_BASE = "/api/graph_read_vocnox.php";

  // Colores (respetar los originales)
  const COLORS = {
    VOC: '#ff8000',  // naranja
    NOX: '#00ff00'   // verde
  };

  // ============= CSS del selector (compacto) + títulos manuales =============
  (function injectSelectorCSS(){
    if (document.getElementById('agg-toolbar-css')) return;
    const style = document.createElement('style');
    style.id = 'agg-toolbar-css';
    style.textContent = `
      .agg-toolbar-wrap{
        display:flex; flex-direction:column; gap:6px; margin:8px 0 4px 0; width:100%;
      }
      .agg-chart-title{
        font-weight:bold; font-size:20px; font-family:Arial; color:#000; text-align:center; line-height:1.1;
      }
      .agg-toolbar-label{
        font-weight:bold; font-size:16px; font-family:Arial; color:#000; text-align:left;
      }
      .agg-toolbar{
        display:flex; gap:6px; flex-wrap:wrap; align-items:center; justify-content:flex-start;
        --agg-btn-w: 96px;
      }
      .agg-btn{
        cursor:pointer; user-select:none;
        padding:6px 10px; border-radius:10px;
        background:#e9f4ef; border:2px solid #2a2a2a;
        font-size:12px; font-weight:600; font-family:Arial; color:#000;
        width: var(--agg-btn-w);
        text-align:center;
        transition: transform 0.12s ease, box-shadow 0.12s ease, font-size 0.12s ease;
      }
      .agg-btn:hover{ box-shadow:0 1px 0 rgba(0,0,0,.35); }
      .agg-btn.active{
        transform: scale(1.25);
        font-weight:bold;
        font-family:Arial;
        font-size:18px;
        background:#d9efe7;
      }
    `;
    document.head.appendChild(style);
  })();

  // ===================== Helpers de fecha/hora =====================
  function toIsoDate(fecha) {
    if (!fecha || typeof fecha !== 'string') {
      const d = new Date();
      const mm = String(d.getMonth() + 1).padStart(2, '0');
      const dd = String(d.getDate()).padStart(2, '0');
      return `${d.getFullYear()}-${mm}-${dd}`;
    }
    const parts = fecha.split(/[-/]/);
    if (parts.length !== 3) return new Date().toISOString().slice(0, 10);
    if (parts[0].length === 4) {
      const [yyyy, mm, dd] = parts;
      return `${yyyy}-${String(mm).padStart(2,'0')}-${String(dd).padStart(2,'0')}`;
    } else {
      const [dd, mm, yyyy] = parts;
      return `${yyyy}-${String(mm).padStart(2,'0')}-${String(dd).padStart(2,'0')}`;
    }
  }

  function parseTsFrom(isoDate, v) {
    const raw = (v && (v.hora || v.tiempo)) ? (v.hora || v.tiempo) : '00:00';
    const hhmmss = /^\d{1,2}:\d{2}$/.test(raw) ? `${raw}:00` : raw;
    const ms = Date.parse(`${isoDate}T${hhmmss}`);
    return Number.isFinite(ms) ? ms : null;
  }

  // === Binning alineado a medianoche local ===
  function startOfLocalDayMs(ms) {
    const d = new Date(ms);
    d.setHours(0, 0, 0, 0);
    return d.getTime();
  }

  function floorToBinLocal(ms, minutes) {
    const day0   = startOfLocalDayMs(ms);
    const wMs    = minutes * 60000;
    const offset = ms - day0;
    const binOff = Math.floor(offset / wMs) * wMs;
    return day0 + binOff;
  }

  function fmt2(n){ return String(n).padStart(2,'0'); }
  function fmtDate(ms){
    const d = new Date(ms);
    return `${d.getFullYear()}-${fmt2(d.getMonth()+1)}-${fmt2(d.getDate())}`;
  }

  function fmtTime(ms){
    const d = new Date(ms);
    return `${fmt2(d.getHours())}:${fmt2(d.getMinutes())}`;
  }

  // Etiquetas del eje X
  const LABEL_MODE = 'start';
  const DATE_STAMP_MODE = 'left-next';
  function makeBinLabel(binStartMs, minutes, mode = LABEL_MODE){
    const date  = fmtDate(binStartMs);
    const tBeg  = fmtTime(binStartMs);
    const tEnd  = fmtTime(binStartMs + minutes*60000);
    if (minutes === SAMPLE_BASE_MIN) return `${date} ${tBeg}`;
    if (mode === 'end')   return `${date} ${tEnd}`;
    if (mode === 'range') return `${date} ${tBeg}–${tEnd}`;
    return `${date} ${tBeg}`; // start
  }

  function buildTickText(labels, minutes) {
    const items = labels.map(s => {
      const str = String(s ?? '');
      const m = str.match(/^((?:\d{4}-\d{2}-\d{2})|(?:\d{2}-\d{2}-\d{4}))\s+(\d{1,2}:\d{2})/);
      return { date: m ? m[1] : '', time: m ? m[2] : str };
    });
    const out = items.map(it => it.time);
    let stamped = false;

    if (minutes === 240) {
      for (let i = 0; i < items.length; i++) {
        if (items[i].time === '00:00' && items[i].date) {
          const d = items[i].date;
          const ddmmyyyy = /^\d{4}/.test(d) ? d.split('-').reverse().join('-') : d;
          out[i] = `${items[i].time}<br>${ddmmyyyy}`;
          stamped = true;
        }
      }
      if (!stamped && items[0]?.date) {
        const d0 = items[0].date;
        const ddmmyyyy0 = /^\d{4}/.test(d0) ? d0.split('-').reverse().join('-') : d0;
        out[0] = `${items[0].time}<br>${ddmmyyyy0}`;
        stamped = true;
      }
    } else {
      let curr = items[0]?.date || '';
      for (let i = 1; i < items.length; i++) {
        const d = items[i].date;
        if (d && curr && d !== curr) {
          const ddPrev = /^\d{4}/.test(curr) ? curr.split('-').reverse().join('-') : curr;
          const ddNew  = /^\d{4}/.test(d)    ? d.split('-').reverse().join('-')    : d;
          switch (DATE_STAMP_MODE) {
            case 'left-prev': out[i - 1] = `${items[i - 1].time}<br>${ddPrev}`; break;
            case 'left-next': out[i - 1] = `${items[i - 1].time}<br>${ddNew}`;  break;
            case 'right':     out[i]     = `${items[i].time}<br>${ddNew}`;      break;
            case 'both':
              out[i - 1] = `${items[i - 1].time}<br>${ddPrev}`;
              out[i]     = `${items[i].time}<br>${ddNew}`;
              break;
          }
          stamped = true;
          curr = d;
        }
      }
    }
    if (!stamped && items[0]?.date) {
      const dd = /^\d{4}/.test(items[0].date)
        ? items[0].date.split('-').reverse().join('-')
        : items[0].date;
      out[0] = `${items[0].time}<br>${dd}`;
    }
    return out;
  }

  // ===================== Rango dinámico del eje Y =====================
  function updateYAxisRange(divId, yValues){
    const finite = (yValues||[]).filter(v => Number.isFinite(v) && v >= 0);
    const maxVal = finite.length ? Math.max(...finite) : 0;
    const upper  = (maxVal > 0) ? (maxVal * 2) : 1;
    Plotly.relayout(divId, { 'yaxis.autorange': false, 'yaxis.range': [0, upper] });
  }

  // ===================== Estado crudo =====================
  // Cada registro: { key, ts, voc, nox, _row_id }
  let raw = [];
  let lastRowId = 0;

  // ===================== Config por serie =====================
  const SERIES = {
    VOC: { divId:'VOC', title:'VOC (Index)', color:COLORS.VOC, key:'voc', yTitle:'VOC (Index)', agg:5 },
    NOX: { divId:'NOx', title:'NOx (Index)', color:COLORS.NOX, key:'nox', yTitle:'NOx (Index)', agg:5 }
  };

  const MENU = [
    { label:'5 min',  val:5   },
    { label:'15 min', val:15  },
    { label:'30 min', val:30  },
    { label:'1 hr',   val:60  },
    { label:'2 hr',   val:120 },
    { label:'4 hr',   val:240 }
  ];

  // ===================== Crear chart + toolbar por serie (título manual) =====================
  function makeChart(cfg) {
    const divId = cfg.divId;
    const chartEl = document.getElementById(divId);

    const wrap = document.createElement('div');
    wrap.className = 'agg-toolbar-wrap';
    wrap.innerHTML = `
      <div class="agg-chart-title">${cfg.yTitle}</div>
      <div class="agg-toolbar-label">Seleccione el intervalo de lecturas</div>
      <div class="agg-toolbar" id="tb-${divId}"></div>
    `;
    chartEl.parentElement.insertBefore(wrap, chartEl);

    const toolbar = wrap.querySelector(`#tb-${divId}`);
    MENU.forEach(opt=>{
      const btn = document.createElement('button');
      btn.className = 'agg-btn';
      btn.textContent = opt.label;
      btn.dataset.minutes = String(opt.val);
      if (opt.val === cfg.agg) btn.classList.add('active');
      btn.addEventListener('click', ()=>{
        cfg.agg = opt.val;
        toolbar.querySelectorAll('.agg-btn').forEach(b=>b.classList.remove('active'));
        btn.classList.add('active');
        redrawSeries(cfg);
      });
      toolbar.appendChild(btn);
    });

    const labels = new Array(MAX_BARS).fill('');
    const values = new Array(MAX_BARS).fill(null);
    Plotly.newPlot(divId, [{
      x: labels.map((_,i)=>i),
      y: values,
      type:'bar',
      name: cfg.title,
      marker:{ color: cfg.color }
    }], {
      xaxis: {
        type: 'category',
        tickmode:'array',
        tickvals: labels.map((_,i)=>i),
        ticktext: buildTickText(labels, cfg.agg),
        tickangle:-45,
        automargin:true,
        gridcolor:'black',
        linecolor:'black',
        autorange: true,
        title: { text: '<b>Fecha y Hora de Medición</b>', font: { size:16,color:'black',family:'Arial',weight:'bold'}, standoff: 36 },
        tickfont: { color:'black',size:14,family:'Arial',weight:'bold' }
      },
      yaxis: {
        title: { text: `<b>${cfg.yTitle}</b>`, font: { size:16,color:'black',family:'Arial',weight:'bold' } },
        tickfont: { color:'black',size:14,family:'Arial',weight:'bold' },
        rangemode:'tozero',
        gridcolor:'black',
        linecolor:'black',
        autorange: true,
        fixedrange:false
      },
      margin:{ t:20, l:60, r:40, b:130 },
      bargap:0.2,
      paper_bgcolor:'#cce5dc',
      plot_bgcolor:'#cce5dc',
      showlegend:false
    }, { responsive:true });

    updateYAxisRange(divId, values);
  }

  // ===================== Data builders =====================
  function getLast24RawForKey(key) {
    const last = raw.slice(-MAX_BARS);
    const labels = last.map(r => makeBinLabel(r.ts, SAMPLE_BASE_MIN, LABEL_MODE));
    const values = last.map(r => Number(r[key]));
    return { labels, values };
  }

  function getAgg24ForKey(key, minutes) {
    if (!raw.length) {
      return { labels: new Array(MAX_BARS).fill(''), values: new Array(MAX_BARS).fill(null) };
    }
    const widthMs = minutes * 60000;
    let lastTs = 0;

    const groups = new Map(); // binStartMs -> {sum, count}
    for (const r of raw) {
      const v = Number(r[key]);
      if (!Number.isFinite(v)) continue;
      if (r.ts > lastTs) lastTs = r.ts;

      const bin = floorToBinLocal(r.ts, minutes);
      const g = groups.get(bin) || { sum: 0, count: 0 };
      g.sum += v; g.count += 1;
      groups.set(bin, g);
    }

    const endedBins = Array.from(groups.keys())
      .filter(b => (b + widthMs) <= lastTs)
      .sort((a,b) => a - b);

    const expected  = minutes / SAMPLE_BASE_MIN;
    const required  = Math.max(1, Math.ceil(expected * COVERAGE_THRESHOLD)); // 90 %
    const complete  = endedBins.filter(b => groups.get(b).count >= required);

    const take   = complete.slice(-MAX_BARS);
    const labels = take.map(b => makeBinLabel(b, minutes, LABEL_MODE));
    const values = take.map(b => groups.get(b).sum / groups.get(b).count);

    return { labels, values };
  }

  function setChartData(cfg, labels, values) {
  // Mantén cronológico (oldest → newest). Si sobran, quedarte con las 24 más recientes:
  if (labels.length > MAX_BARS) {
    labels = labels.slice(-MAX_BARS);
    values = values.slice(-MAX_BARS);
  }

  // ← padding a la DERECHA (barras pegadas a la IZQUIERDA cuando hay menos de 24)
  while (labels.length < MAX_BARS) labels.push('');
  while (values.length < MAX_BARS) values.push(null);

    const xIdx = labels.map((_,i)=>i);
    Plotly.react(cfg.divId, [{
      x: xIdx, y: values, type:'bar', name: cfg.title, marker:{ color: cfg.color }
    }], {
      xaxis: {
        type: 'category',
        tickmode:'array',
        tickvals: xIdx,
        ticktext: buildTickText(labels, cfg.agg),
        tickangle:-45,
        automargin:true,
        gridcolor:'black',
        linecolor:'black',
        autorange: true,
        title: { text:'<b>Fecha y Hora de Medición</b>', font:{ size:16,color:'black',family:'Arial',weight:'bold' }, standoff: 36 },
        tickfont: { color:'black',size:14,family:'Arial',weight:'bold' }
      },
      yaxis: {
        title: { text:`<b>${cfg.yTitle}</b>`, font:{ size:16,color:'black',family:'Arial',weight:'bold' } },
        tickfont: { color:'black',size:14,family:'Arial',weight:'bold' },
        rangemode:'tozero',
        gridcolor:'black',
        linecolor:'black',
        autorange: true,
        fixedrange:false
      },
      margin:{ t:20, l:60, r:40, b:130 },
      bargap:0.2,
      paper_bgcolor:'#cce5dc',
      plot_bgcolor:'#cce5dc',
      showlegend:false
    }, { responsive:true });

    updateYAxisRange(cfg.divId, values);
  }

  function redrawSeries(cfg) {
    const data = (cfg.agg === 5) ? getLast24RawForKey(cfg.key)
                                 : getAgg24ForKey(cfg.key, cfg.agg);
    setChartData(cfg, data.labels, data.values);
  }

  Object.values(SERIES).forEach(makeChart);

  // ===================== Backend helpers =====================
  async function apiGet(op, params = {}) {
    const url = new URL(API_BASE, window.location.origin);
    url.searchParams.set("op", op);
    for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
    const res = await fetch(url.toString(), { cache: "no-store" });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return await res.json();
  }

  function pushRowToRaw(row) {
    const isoDate = toIsoDate(row.fecha);
    const ts = parseTsFrom(isoDate, { hora: row.hora });
    if (Number.isFinite(ts)) {
      raw.push({
        key: row._row_id,
        ts,
        voc: Number(row.voc ?? 0),
        nox: Number(row.nox ?? 0),
        _row_id: row._row_id
      });
      if (row._row_id && row._row_id > lastRowId) lastRowId = row._row_id;
    }
  }

  // ===================== Carga inicial =====================
  (async function loadInitial(){
    try{
      const hist = await apiGet("history", { limit: INITIAL_FETCH_LIMIT });
      if (hist && hist.ok && Array.isArray(hist.rows)) {
        hist.rows.forEach(pushRowToRaw);
        raw.sort((a,b)=>a.ts-b.ts);
        Object.values(SERIES).forEach(redrawSeries);
      }
    }catch(e){ console.warn("history failed", e); }
  })();

  // ===================== “Tiempo real” por polling =====================
  async function pollLatest(){
    try{
      const latestRes = await apiGet("latest");
      const latest = latestRes && latestRes.ok ? latestRes.row : null;
      if (!latest || !latest._row_id) return;
      if (latest._row_id > lastRowId) {
        const inc = await apiGet("since", { id: lastRowId, limit: 500 });
        if (inc && inc.ok && Array.isArray(inc.rows)) {
          inc.rows.forEach(pushRowToRaw);
          raw.sort((a,b)=>a.ts-b.ts);
          Object.values(SERIES).forEach(redrawSeries);
        }
        if (window.staleMsFromFechaHora && window.staleMarkUpdate) {
          const iso = toIsoDate(latest.fecha);
          const msData = window.staleMsFromFechaHora(iso, latest.hora);
          window.staleMarkUpdate(msData);
        }
      }
    }catch(e){ /* silencio */ }
  }
  setInterval(pollLatest, 8000);

})();
