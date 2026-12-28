/**
 * @file
 * Moriarty analytics dashboard.
 *
 * Reads the Views REST exports configured in moriarty_analytics.settings
 * (drupalSettings.moriartyAnalytics) and renders KPIs, metric cards, the
 * chart, the breakdown table, the records table and the CSV export.
 * Access to the data is enforced by Drupal on the REST exports.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.moriartyAnalytics = {
    attach: function (context, settings) {
      once('moriarty-analytics', '#mx-analytics', context).forEach(function (root) {
        init(root, settings.moriartyAnalytics || {}, settings.path || {});
      });
    }
  };

  function exclusionRules(s) {
    var out = {};
    if (s.excludePartner) {
      try {
        out.partner = new RegExp(s.excludePartner, 'i');
      }
      catch (e) {
        // An invalid pattern in config must not break the page.
        if (window.console) { console.warn('moriarty_analytics: ignoring invalid exclude pattern', e); }
      }
    }
    return out;
  }

  function init(root, s, path) {
    var base = (path.baseUrl || '/').replace(/\/$/, '');

    /* ================= Configuration: from moriarty_analytics.settings ================= */
    var CFG = {
      endpoints: {
        all: s.endpointAll || '/api/moriarty/analytics/all',
        mine: s.endpointMine || '/api/moriarty/analytics/mine'
      },
      nodeUrl: function (id) { return base + '/node/' + encodeURIComponent(id); },
      // JSON keys produced by the Views (field aliases in the REST export "Fields" settings, PANTHER2-145).
      keys: {
        id: 'nid', ts: 'timestamp', client: 'client', carrier: 'carrier', partner: 'partner',
        attribute: 'attribute', volume: 'api_volume', latency: 'avg_latency',
        full: 'full_billable', half: 'half_billable', none: 'no_billable',
        revenue: 'est_revenue'
      },
      currency: s.currency || 'GBP',
      // Reporting timezone. Records are stored in UTC; '' = the viewer's own zone.
      timezone: typeof s.timezone === 'string' ? s.timezone : 'UTC',
      exclude: exclusionRules(s),
      excludeNoPartner: s.excludeNoPartner !== false,
      // ts_min uses "Is greater than or equal to"; ts_max uses "Is less than".
      dateFilter: { enabled: true, min: 'ts_min', max: 'ts_max' },
      // Must match the Views' pager "Items per page".
      serverPageSize: +s.serverPageSize || 1000,
      maxPages: +s.maxPages || 200,
      chunkDays: +s.chunkDays || 7,
      defaultPeriod: s.defaultPeriod || '7d',
      theme: s.theme || 'auto',
      pageSize: +s.pageSize || 25
    };
    /* ============================================================================== */

    var $ = function (sel) { return root.querySelector(sel); };
    var F = { client: $('#mx-f-client'), carrier: $('#mx-f-carrier'), partner: $('#mx-f-partner'), attribute: $('#mx-f-attribute') };
    // Naming: Drupal's Partner field is shown as "Client"; Drupal's Customer Name field is shown as "Customer".
    var DIMS = ['partner', 'client', 'carrier', 'attribute'];
    var DIMNAME = { partner: Drupal.t('Client'), client: Drupal.t('Customer'), carrier: Drupal.t('Carrier'), attribute: Drupal.t('API') };
    var ALLNAME = { partner: Drupal.t('All clients'), client: Drupal.t('All customers'), carrier: Drupal.t('All carriers'), attribute: Drupal.t('All APIs') };
    var SCOPE = 'partner';   // the dimension a client login is limited to (their own client)
    var state = { rows: [], mode: null, period: CFG.defaultPeriod, custom: null, metric: 'revenue', hasRevenue: false, dim: 'total', sort: { key: 'ts', dir: -1 }, page: 0, fetched: '' };
    var parser = new DOMParser();
    var nf0 = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
    var nf1 = new Intl.NumberFormat('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    var HOUR = 36e5, DAY = 864e5;
    var cur0, cur2;
    try {
      cur0 = new Intl.NumberFormat('en-US', { style: 'currency', currency: CFG.currency, maximumFractionDigits: 0 });
      cur2 = new Intl.NumberFormat('en-US', { style: 'currency', currency: CFG.currency, minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    catch (e) {
      cur0 = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
      cur2 = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    var SYM = (cur0.formatToParts(0).filter(function (p) { return p.type === 'currency'; })[0] || { value: '' }).value;
    function money(v) {
      var a = Math.abs(v), sign = v < 0 ? '−' : '';
      if (a >= 1e9) { return sign + SYM + (a / 1e9).toFixed(2) + 'B'; }
      if (a >= 1e6) { return sign + SYM + (a / 1e6).toFixed(2) + 'M'; }
      if (a >= 1e4) { return sign + SYM + nf1.format(a / 1e3) + 'k'; }
      return a >= 100 ? cur0.format(v) : cur2.format(v);
    }

    /* Series styling per Shush Visual Treatments v1.1 §02: Signal Blue primary, Deep Blue dashed comparator, Slate context */
    var SER = [{ c: 'var(--signal)', p: '' }, { c: 'var(--series-2)', p: '6 3' }, { c: 'var(--series-3)', p: '' }, { c: 'var(--series-3)', p: '1.5 3' }];

    /* ---------- theme ---------- */
    function applyTheme() {
      var t = CFG.theme;
      if (t === 'auto') {
        var h = document.documentElement.getAttribute('data-theme');
        t = (h === 'dark' || h === 'light') ? h : (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      }
      if (root.getAttribute('data-mx-theme') !== t) { root.setAttribute('data-mx-theme', t); if (state.rows.length) { renderChart(); } }
    }
    applyTheme();
    if (CFG.theme === 'auto') {
      if (window.matchMedia) { var mq = matchMedia('(prefers-color-scheme: dark)'); if (mq.addEventListener) { mq.addEventListener('change', applyTheme); } else { mq.addListener(applyTheme); } }
      new MutationObserver(applyTheme).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }

    /* ---------- helpers ---------- */
    function esc(v) { return String(v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function txt(v) {
      if (v == null) { return ''; }
      if (Array.isArray(v)) { return v.map(txt).filter(Boolean).join(', '); }
      if (typeof v === 'object') { return txt(v.value != null ? v.value : (v.label || v.name || v.title || '')); }
      var str = String(v);
      if (str.indexOf('<') > -1 || str.indexOf('&') > -1) { str = parser.parseFromString(str, 'text/html').body.textContent || ''; }
      return str.replace(/\s+/g, ' ').trim();
    }
    function num(v) { var n = parseFloat(txt(v).replace(/[^0-9.\-]/g, '')); return isFinite(n) ? n : 0; }
    function toDate(v) {
      var str = txt(v); if (!str) { return null; }
      if (/^\d{9,11}$/.test(str)) { return new Date(+str * 1000); }
      var m = str.match(/(\d{1,2})\/(\d{1,2})\/(\d{4})\s*-?\s*(\d{1,2}):(\d{2})/);
      if (m) { return fromWall(+m[3], m[1] - 1, +m[2], +m[4], +m[5]); }
      if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/.test(str)) { str += 'Z'; }   // zone-less ISO from Drupal is stored UTC
      var d = new Date(str); return isNaN(d) ? null : d;
    }
    /* ---- dates in the reporting timezone (CFG.timezone) ---- */
    var TZ = CFG.timezone || undefined;
    if (TZ) {
      try { new Intl.DateTimeFormat('en-US', { timeZone: TZ }); }
      catch (e) { TZ = 'UTC'; }
    }
    var TZF = TZ ? new Intl.DateTimeFormat('en-US', { timeZone: TZ, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }) : null;
    function offset(t) {               // ms to add to a UTC instant to get wall-clock time in the reporting zone
      if (!TZ) { return -new Date(t).getTimezoneOffset() * 60000; }
      if (TZ === 'UTC') { return 0; }
      var p = {}; TZF.formatToParts(new Date(t)).forEach(function (x) { p[x.type] = x.value; });
      return Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour % 24, +p.minute, +p.second) - Math.floor(t / 1000) * 1000;
    }
    function wall(d) { var w = new Date(+d + offset(+d)); return { y: w.getUTCFullYear(), m: w.getUTCMonth(), d: w.getUTCDate(), h: w.getUTCHours(), mi: w.getUTCMinutes() }; }
    function fromWall(y, m, d, h, mi) {  // wall-clock time in the reporting zone -> instant
      var guess = Date.UTC(y, m, d, h || 0, mi || 0), o = offset(guess), t = guess - o, o2 = offset(t);
      return new Date(o2 === o ? t : guess - o2);
    }
    function ymd(d) { var p = wall(d); return p.y + '-' + String(p.m + 1).padStart(2, '0') + '-' + String(p.d).padStart(2, '0'); }
    function fromYmd(str) { var a = str.split('-'); return fromWall(+a[0], a[1] - 1, +a[2], 0, 0); }
    function midnight(d) { var p = wall(d); return fromWall(p.y, p.m, p.d, 0, 0); }
    function addDays(d, n) { var p = wall(d); return fromWall(p.y, p.m, p.d + n, p.h, p.mi); }
    var TZO = TZ ? { timeZone: TZ } : {};
    function lo(o) { return Object.assign({}, o, TZO); }
    var TZLABEL = TZ ? (TZ === 'UTC' ? 'UTC' : TZ.replace(/^.*\//, '').replace(/_/g, ' ') + ' time') : Drupal.t('your local time');
    function compact(v) {
      var a = Math.abs(v);
      if (a >= 1e9) { return nf1.format(v / 1e9) + 'B'; }
      if (a >= 1e6) { return (a >= 1e8 ? nf0.format(v / 1e6) : (v / 1e6).toFixed(2)) + 'M'; }
      if (a >= 1e4) { return nf1.format(v / 1e3) + 'k'; }
      return nf0.format(v);
    }
    function nice(x) { var p = Math.pow(10, Math.floor(Math.log10(x))), m = x / p; return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 2.5 ? 2.5 : m <= 5 ? 5 : 10) * p; }
    function fmtTs(d) { return d.toLocaleString('en-US', lo({ month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })); }

    /* ---------- metrics ---------- */
    function blank() { return { n: 0, vol: 0, full: 0, half: 0, none: 0, rev: 0, latW: 0, latV: 0 }; }
    function add(a, r) {
      a.n++; a.vol += r.volume; a.full += r.full; a.half += r.half; a.none += r.none; a.rev += r.revenue;
      if (r.latency) { var w = r.volume || 1; a.latW += r.latency * w; a.latV += w; }
    }
    function agg(rows) { var a = blank(); rows.forEach(function (r) { add(a, r); }); return a; }
    var MET = {
      revenue: { label: Drupal.t('Est. revenue'), val: function (a) { return a.rev; }, fmt: money, full: function (v) { return cur2.format(v); }, additive: true },
      volume: { label: Drupal.t('API volume'), val: function (a) { return a.vol; }, fmt: compact, full: nf0.format, additive: true },
      billable: { label: Drupal.t('Billable transactions'), val: function (a) { return a.full + a.half; }, fmt: compact, full: nf0.format, additive: true },
      share: { label: Drupal.t('Billable share'), val: function (a) { var c = a.full + a.half + a.none; return c ? (a.full + a.half) / c * 100 : null; }, fmt: function (v) { return nf1.format(v) + '%'; }, pts: true },
      latency: { label: Drupal.t('Avg API latency'), val: function (a) { return a.latV ? a.latW / a.latV : null; }, fmt: function (v) { return nf0.format(v) + ' ms'; } }
    };
    MET.share.full = MET.share.fmt; MET.latency.full = MET.latency.fmt;
    function metricKeys() { return Object.keys(MET).filter(function (k) { return k !== 'revenue' || state.hasRevenue; }); }
    // what a breakdown row is ranked and shared by: the chosen metric when it adds up, else API volume
    function weight(a) { var m = MET[state.metric]; return m.additive ? (m.val(a) || 0) : a.vol; }

    function delta(cur, prev, pts) {
      if (cur == null || prev == null || (!pts && !prev)) { return '<span class="mx-delta eq">–</span>'; }
      var d = pts ? cur - prev : (cur - prev) / prev * 100;
      var eq = Math.abs(d) < 0.05;
      return '<span class="mx-delta' + (eq ? ' eq' : '') + '">' + (eq ? '' : d > 0 ? '▲ ' : '▼ ') + nf1.format(Math.abs(d)) + (pts ? ' pts' : '%') + '</span>';
    }

    /* ---------- period ---------- */
    function range() {
      var now = new Date(), start, end, hourly;
      if (state.period === '24h') { var w = wall(now); end = new Date(+fromWall(w.y, w.m, w.d, w.h, 0) + HOUR); start = new Date(+end - 24 * HOUR); }
      else if (state.period === 'custom' && state.custom) { start = fromYmd(state.custom.from); end = addDays(fromYmd(state.custom.to), 1); }
      else { var n = state.period === '30d' ? 30 : 7; end = addDays(midnight(now), 1); start = addDays(end, -n); }
      var span = end - start;
      hourly = span <= 2 * DAY + HOUR;
      var count = hourly ? Math.round(span / HOUR) : Math.round(span / DAY);
      var prevStart = hourly ? new Date(+start - span) : addDays(start, -count);
      return { start: start, end: end, prevStart: prevStart, hourly: hourly, count: count };
    }
    function bucketIndex(t, origin, R) { return R.hourly ? Math.floor((t - origin) / HOUR) : Math.round((midnight(t) - origin) / DAY); }
    function bucketDate(i, R) { return R.hourly ? new Date(+R.start + i * HOUR) : addDays(R.start, i); }
    function periodName(R) {
      if (state.period === '24h') { return Drupal.t('the last 24 hours'); }
      if (state.period === '7d') { return Drupal.t('the last 7 days'); }
      if (state.period === '30d') { return Drupal.t('the last 30 days'); }
      return fmtDay(R.start) + ' to ' + fmtDay(addDays(R.end, -1));
    }
    function prevName() {
      return state.period === '24h' ? Drupal.t('prior 24 h') : state.period === '7d' ? Drupal.t('prior 7 days') : state.period === '30d' ? Drupal.t('prior 30 days') : Drupal.t('prior period');
    }
    function fmtDay(d) { return d.toLocaleDateString('en-US', lo({ month: 'short', day: 'numeric', year: 'numeric' })); }
    function xLabel(d, R) { return R.hourly ? d.toLocaleTimeString('en-US', lo({ hour: 'numeric' })) : d.toLocaleDateString('en-US', lo({ month: 'short', day: 'numeric' })); }
    function tipLabel(d, R) { return R.hourly ? d.toLocaleString('en-US', lo({ weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })) + ' ' + TZLABEL : d.toLocaleDateString('en-US', lo({ weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })); }

    /* ---------- data loading ---------- */
    function normalize(r) {
      var k = CFG.keys;
      return {
        id: txt(r[k.id]), ts: toDate(r[k.ts]),
        client: txt(r[k.client]) || '(none)', carrier: txt(r[k.carrier]) || '(none)',
        partner: txt(r[k.partner]) || '(none)', attribute: txt(r[k.attribute]) || '(none)',
        volume: num(r[k.volume]), latency: num(r[k.latency]),
        full: num(r[k.full]), half: num(r[k.half]), none: num(r[k.none]),
        revenue: num(r[k.revenue])
      };
    }
    // span = { min: Date, max: Date } (midnights in the reporting zone; max is exclusive) or null for no date filter
    function query(span, page) {
      var p = new URLSearchParams(); p.set('_format', 'json');
      if (span && CFG.dateFilter.enabled) { p.set(CFG.dateFilter.min, ymd(span.min)); p.set(CFG.dateFilter.max, ymd(span.max)); }
      if (page) { p.set('page', page); }
      return p.toString();
    }
    function get(url, span, page) {
      return fetch(url + (url.indexOf('?') > -1 ? '&' : '?') + query(span, page), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    }
    // Pad one day each side: Drupal reads these dates in the site timezone, which may differ from the viewer's.
    // Rows outside the exact window are trimmed in the browser.
    function spansFor(R) {
      if (!CFG.dateFilter.enabled) { return [null]; }
      var low = midnight(addDays(R.prevStart, -1)), hi = midnight(addDays(R.end, 1)), out = [];
      if (+hi <= +R.end) { hi = addDays(hi, 1); }
      for (var d = low; d < hi; d = addDays(d, CFG.chunkDays)) { var e = addDays(d, CFG.chunkDays); out.push({ min: d, max: e < hi ? e : hi }); }
      return out;
    }
    async function fetchSpan(url, span) {
      var res = await get(url, span, 0);
      if (!res.ok) { throw new Error(Drupal.t('Analytics stopped loading: the server returned @status. Try a shorter period.', { '@status': res.status })); }
      var rows = asRows(await res.json());
      if (rows.length < CFG.serverPageSize) { return rows; }
      var days = span ? Math.round((span.max - span.min) / DAY) : 0;
      if (days > 1) {
        var mid = addDays(span.min, Math.floor(days / 2));
        var a = await fetchSpan(url, { min: span.min, max: mid });
        return a.concat(await fetchSpan(url, { min: mid, max: span.max }));
      }
      return fetchRest(url, span, rows);   // one day with 1,000+ records: page through it
    }
    function asRows(j) { return Array.isArray(j) ? j : (j.rows || j.data || []); }
    async function fetchRest(url, R, firstRows) {
      var all = firstRows.slice(), size = CFG.serverPageSize, prevFirst = firstRows[0] && JSON.stringify(firstRows[0]);
      for (var page = 1; firstRows.length >= size && page < CFG.maxPages; page++) {
        var res = await get(url, R, page);
        if (!res.ok) { throw new Error(Drupal.t('Analytics stopped loading at page @page: the server returned @status. Try a shorter period.', { '@page': page + 1, '@status': res.status })); }
        var batch = asRows(await res.json());
        var first = batch[0] && JSON.stringify(batch[0]);
        if (!batch.length || first === prevFirst) { state.truncated = first === prevFirst; break; }
        all = all.concat(batch); prevFirst = first;
        if (batch.length < size) { break; }
        if (page === CFG.maxPages - 1) { state.capped = true; }
      }
      return all;
    }
    function alertMsg(t) { var el = $('#mx-alert'); el.hidden = !t; el.textContent = t || ''; }

    async function load() {
      var R = range();
      $('#mx-intro').hidden = false;
      $('#mx-intro').textContent = Drupal.t('Loading your analytics…');
      try {
        var spans = spansFor(R);
        var url = CFG.endpoints.all, res = await get(url, spans[spans.length - 1], 0), mode = 'admin';
        if (res.status === 401 || res.status === 403 || res.status === 404) { url = CFG.endpoints.mine; res = await get(url, spans[spans.length - 1], 0); mode = 'client'; }
        if (res.status === 401 || res.status === 403) { throw new Error(Drupal.t('You don’t have access to analytics. Log in, or ask your Moriarty administrator to link your account to a client.')); }
        if (!res.ok) { throw new Error(Drupal.t('Analytics couldn’t load: the server returned @status for @url. Check that the View’s REST export is enabled.', { '@status': res.status, '@url': url })); }
        state.truncated = false; state.capped = false;
        var results = new Array(spans.length), next = 0, loaded = 0;
        var worker = async function () {
          while (next < spans.length) {
            var i = next++;
            results[i] = await fetchSpan(url, spans[i]);
            loaded += results[i].length;
            $('#mx-intro').textContent = Drupal.t('Loading your analytics… @count records so far', { '@count': nf0.format(loaded) });
          }
        };
        await Promise.all([worker(), worker(), worker(), worker()]);
        var raw = [].concat.apply([], results);
        // A page boundary on an unstable sort can repeat a record: keep each node ID once.
        var seen = {}; raw = raw.filter(function (r) { var id = txt(r[CFG.keys.id]); if (!id) { return true; } if (seen[id]) { return false; } seen[id] = 1; return true; });
        state.mode = mode;
        state.hasRevenue = raw.some(function (r) { return r[CFG.keys.revenue] != null && txt(r[CFG.keys.revenue]) !== ''; });
        var all = raw.map(normalize).filter(function (r) { return r.ts; });
        state.rows = all.filter(function (r) {
          if (CFG.excludeNoPartner && r.partner === '(none)') { return false; }
          return !Object.keys(CFG.exclude).some(function (k) { return CFG.exclude[k].test(r[k]); });
        });
        state.excluded = all.length - state.rows.length;
        state.fetched = ymd(R.prevStart) + '|' + ymd(R.end);
        alertMsg(state.capped ? Drupal.t('Only the first @n records loaded, so totals for this period are incomplete. Choose a shorter period.', { '@n': nf0.format(CFG.serverPageSize * CFG.maxPages) }) : state.truncated ? Drupal.t('Only the first @n records loaded because the View’s pager doesn’t allow paging. Choose a shorter period.', { '@n': nf0.format(CFG.serverPageSize) }) : '');
      }
      catch (e) {
        state.rows = [];
        alertMsg(e.message || Drupal.t('Analytics couldn’t load. Refresh the page to try again.'));
      }
      buildFilters();
      render();
    }
    function ensureData() {
      var R = range();
      if (state.fetched === ymd(R.prevStart) + '|' + ymd(R.end)) { render(); } else { load(); }
    }

    /* ---------- filters ---------- */
    function distinct(key) {
      var seen = {}; state.rows.forEach(function (r) { seen[r[key]] = 1; });
      return Object.keys(seen).sort(function (a, b) { return a.localeCompare(b); });
    }
    function buildFilters() {
      DIMS.forEach(function (k) {
        var sel = F[k], prev = sel.value, vals = distinct(k);
        var lockClient = k === SCOPE && state.mode === 'client';
        sel.innerHTML = (lockClient && vals.length <= 1 ? '' : '<option value="">' + esc(ALLNAME[k]) + '</option>') +
          vals.map(function (v) { return '<option>' + esc(v) + '</option>'; }).join('');
        sel.value = vals.indexOf(prev) > -1 ? prev : (lockClient && vals.length === 1 ? vals[0] : '');
      });
      var scoped = distinct(SCOPE);
      var locked = state.mode === 'client' && scoped.length <= 1;
      F[SCOPE].hidden = locked;
      var lock = $('#mx-scope-lock'); lock.hidden = !locked; lock.textContent = scoped[0] || Drupal.t('Your account');
      ['partner', 'client', 'carrier'].forEach(function (d) {
        var one = distinct(d).length <= 1;
        root.querySelector('[data-d=' + d + ']').hidden = one;
        if (one && state.dim === d) { setDim('total'); }
      });
    }
    function activeFilters() { return DIMS.filter(function (k) { return F[k].value && !(k === SCOPE && state.mode === 'client' && F[SCOPE].hidden); }); }
    function filtered() {
      return state.rows.filter(function (r) { return DIMS.every(function (k) { return !F[k].value || r[k] === F[k].value; }); });
    }

    /* ---------- render ---------- */
    var lastChart = null;
    function render() {
      var R = range(), rows = filtered();
      var cur = [], prev = [];
      rows.forEach(function (r) { if (r.ts >= R.start && r.ts < R.end) { cur.push(r); } else if (r.ts >= R.prevStart && r.ts < R.start) { prev.push(r); } });
      state.cur = cur; state.R = R;
      var buckets = bucketize(cur, R.start, R), pbuckets = bucketize(prev, R.prevStart, R);
      state.buckets = buckets; state.pbuckets = pbuckets;
      var A = agg(cur), P = agg(prev);
      state.A = A; state.P = P;
      if (!state.hasRevenue && state.metric === 'revenue') { state.metric = 'volume'; }
      var note = $('#mx-note');
      note.hidden = state.hasRevenue || !state.rows.length;
      note.textContent = Drupal.t('Revenue isn’t available: add the Est Revenue field to the View with the alias “@key”, then reload.', { '@key': CFG.keys.revenue });

      $('#mx-intro').hidden = true;   // intro line only shows while loading
      $('#mx-clear').hidden = !activeFilters().length;

      renderKpis(A, P);
      renderCards(A, P, buckets);
      renderChart();
      renderBreakdown(cur, R);
      state.page = 0; renderRecords();
      $('#mx-csv').disabled = !cur.length;
    }
    function bucketize(rows, origin, R) {
      var b = []; for (var i = 0; i < R.count; i++) { b.push(blank()); }
      rows.forEach(function (r) { var i = bucketIndex(r.ts, origin, R); if (i >= 0 && i < R.count) { add(b[i], r); } });
      return b;
    }

    function renderKpis(A, P) {
      var pn = prevName();
      var items = (state.hasRevenue ? [[Drupal.t('Est. revenue'), money(A.rev), delta(A.rev, P.rev)]] : []).concat([
        [Drupal.t('API volume'), compact(A.vol), delta(A.vol, P.vol)],
        [Drupal.t('Full billable'), compact(A.full), delta(A.full, P.full)],
        [Drupal.t('Partial success'), compact(A.half), delta(A.half, P.half)],
        [Drupal.t('Not billable'), compact(A.none), delta(A.none, P.none)],
        [Drupal.t('Billable share'), MET.share.val(A) == null ? '–' : MET.share.fmt(MET.share.val(A)), delta(MET.share.val(A), MET.share.val(P), true)],
        [Drupal.t('Avg API latency'), MET.latency.val(A) == null ? '–' : MET.latency.fmt(MET.latency.val(A)), delta(MET.latency.val(A), MET.latency.val(P))]
      ]);
      $('#mx-kpis').style.setProperty('--mx-kcols', items.length);
      $('#mx-kpis').innerHTML = items.map(function (k) {
        return '<div class="mx-kpi"><div class="mx-lbl">' + esc(k[0]) + '</div><div class="mx-v">' + esc(k[1]) + '</div><div class="mx-cmp">' + k[2] + '<span>vs ' + esc(pn) + '</span></div></div>';
      }).join('');
    }

    function renderCards(A, P, buckets) {
      $('#mx-msel').innerHTML = metricKeys().map(function (k) {
        var m = MET[k], v = m.val(A), on = k === state.metric;
        var vals = buckets.map(m.val);
        return '<button type="button" class="mx-mcard' + (on ? ' on' : '') + '" data-m="' + k + '" aria-pressed="' + on + '"><div class="mx-lbl">' + esc(m.label) + '</div>' +
          '<div class="mx-v">' + (v == null ? '–' : esc(m.fmt(v))) + '</div><div class="mx-cmp">' + delta(v, m.val(P), m.pts) + '<span>vs ' + esc(prevName()) + '</span></div>' +
          spark(vals, on ? 'var(--signal)' : 'var(--base)', 240, 30) + '</button>';
      }).join('');
    }
    function spark(vals, color, w, h) {
      var nums = vals.filter(function (v) { return v != null; });
      if (nums.length < 2) { return '<svg viewBox="0 0 ' + w + ' ' + h + '" aria-hidden="true"></svg>'; }
      var mn = Math.min.apply(null, nums), mx = Math.max.apply(null, nums), d = '', pen = false;
      vals.forEach(function (v, i) {
        if (v == null) { pen = false; return; }
        d += (pen ? 'L' : 'M') + (i * w / (vals.length - 1)).toFixed(1) + ' ' + (h - 2 - (h - 4) * (v - mn) / ((mx - mn) || 1)).toFixed(1); pen = true;
      });
      return '<svg viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '" preserveAspectRatio="none" aria-hidden="true"><path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="1.5" vector-effect="non-scaling-stroke"/></svg>';
    }
    function lineKey(sr) {
      return '<svg width="18" height="4" viewBox="0 0 18 4" aria-hidden="true"><line x1="0" y1="2" x2="18" y2="2" stroke="' + sr.color + '" stroke-width="2"' + (sr.pat ? ' stroke-dasharray="' + sr.pat + '"' : '') + '/></svg>';
    }

    function groupsBy(rows, key) {
      var g = {}; rows.forEach(function (r) { (g[r[key]] = g[r[key]] || []).push(r); });
      return Object.keys(g).map(function (name) { return { name: name, rows: g[name], a: agg(g[name]) }; }).sort(function (x, y) { return y.a.vol - x.a.vol; });
    }

    function renderChart() {
      var R = state.R; if (!R) { return; }
      var m = MET[state.metric], host = $('#mx-chart');
      var total = m.val(agg(state.cur));
      $('#mx-ctitle').textContent = m.label + ' · ' + (R.hourly ? Drupal.t('hourly') : Drupal.t('daily')) + ' · ' + TZLABEL;
      $('#mx-cval').textContent = total == null ? '–' : m.fmt(total);
      var labels = []; for (var i = 0; i < R.count; i++) { labels.push(bucketDate(i, R)); }
      var series;
      if (!state.cur.length) {
        var af = activeFilters();
        $('#mx-legend').innerHTML = '';
        host.innerHTML = '<div class="mx-empty"><div class="ic"><svg class="mx-i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7v1"/></svg></div>' +
          '<h3>' + esc(Drupal.t('No transactions for this filter and period')) + '</h3><p>' + (af.length ? esc(Drupal.t('Nothing matches @f. Try a wider period or clear a filter.', { '@f': af.map(function (k) { return DIMNAME[k] + ': ' + F[k].value; }).join(', ') })) : esc(Drupal.t('Try a wider period.'))) + '</p>' +
          (af.length ? '<button type="button" class="mx-btn" data-clear>' + esc(Drupal.t('Clear filters')) + '</button>' : '') + '</div>';
        $('#mx-details').hidden = true; lastChart = null; return;
      }
      $('#mx-details').hidden = false;
      if (state.dim === 'total') {
        series = [
          { name: periodLabel(R), vals: state.buckets.map(m.val), color: SER[0].c, area: true },
          { name: prevName().replace(/^prior/, 'Prior'), vals: state.pbuckets.map(m.val), color: 'var(--series-2)', pat: '5 4', comparator: true }
        ];
      }
      else {
        series = groupsBy(state.cur, state.dim).sort(function (x, y) { return weight(y.a) - weight(x.a); }).slice(0, 4).map(function (g, idx) {
          return { name: g.name, vals: bucketize(g.rows, R.start, R).map(m.val), color: SER[idx].c, pat: SER[idx].p };
        });
      }
      $('#mx-legend').innerHTML = series.map(function (sr) { return '<span>' + lineKey(sr) + esc(sr.name) + '</span>'; }).join('');
      lastChart = { labels: labels, series: series, m: m, R: R, endLabels: state.dim === 'total' };
      drawChart();
      $('#mx-chart-table').innerHTML = '<thead><tr><th>' + (R.hourly ? esc(Drupal.t('Hour')) : esc(Drupal.t('Day'))) + '</th>' + series.map(function (sr) { return '<th class="r">' + esc(sr.name) + '</th>'; }).join('') + '</tr></thead><tbody>' +
        labels.map(function (d, idx) { return '<tr><td>' + esc(tipLabel(d, R)) + '</td>' + series.map(function (sr) { var v = sr.vals[idx]; return '<td class="r mono">' + (v == null ? '–' : esc(m.full(v))) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody>';
    }
    function periodLabel(R) { return state.period === 'custom' ? Drupal.t('Selected period') : periodName(R).replace(/^the l/, 'L'); }

    function drawChart() {
      var o = lastChart, host = $('#mx-chart'); if (!o) { return; }
      var W = Math.max(320, host.clientWidth || 800), H = 260, pl = 52, pr = (o.endLabels && W > 560) ? 112 : 14, pt = 10, pb = 26;
      var n = o.labels.length, all = [];
      o.series.forEach(function (sr) { sr.vals.forEach(function (v) { if (v != null) { all.push(v); } }); });
      var tight = state.metric === 'share' || state.metric === 'latency';
      var mn = 0, mx = all.length ? Math.max.apply(null, all) : 1;
      if (tight && all.length) { mn = Math.min.apply(null, all); var pad = (mx - mn) * 0.25 || Math.max(1, mx * 0.05); mn = Math.max(0, mn - pad); mx += pad; }
      var tick = nice(((mx - mn) || 1) / 4); mn = Math.floor(mn / tick) * tick; mx = mn + tick * 4; if (all.length && Math.max.apply(null, all) > mx * 0.97) { mx += tick; }
      var X = function (i) { return pl + (W - pl - pr) * (n > 1 ? i / (n - 1) : 0.5); };
      var Y = function (v) { return pt + (H - pt - pb) * (1 - (v - mn) / ((mx - mn) || 1)); };
      var yf = function (v) { var a = Math.abs(v); if (state.metric === 'share') { return +v.toFixed(2) + '%'; } var str = a >= 1e6 ? +(v / 1e6).toFixed(2) + 'M' : a >= 1e3 ? +(v / 1e3).toFixed(1) + 'k' : String(+v.toFixed(a < 10 ? 2 : 1)); return state.metric === 'revenue' ? SYM + str : str; };
      var g = '<line class="base" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + Y(mn) + '" y2="' + Y(mn) + '"/>';
      for (var k = 0, kn = Math.round((mx - mn) / tick); k <= kn; k++) { var tv = mn + tick * k; g += '<text class="ax" x="' + (pl - 8) + '" y="' + (Y(tv) + 3.5) + '" text-anchor="end">' + esc(yf(tv)) + '</text>'; }
      var step = Math.max(1, Math.ceil(n / Math.max(3, Math.floor((W - pl - pr) / 90))));
      for (var i = 0; i < n; i += step) { g += '<text class="ax" x="' + X(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(xLabel(o.labels[i], o.R)) + '</text>'; }
      var paths = '', last;
      o.series.forEach(function (sr, si) {
        var d = '', pen = false, first = null; last = null;
        sr.vals.forEach(function (v, idx) { if (v == null) { pen = false; return; } d += (pen ? 'L' : 'M') + X(idx).toFixed(1) + ' ' + Y(v).toFixed(1); pen = true; if (first == null) { first = idx; } last = idx; });
        sr.vals.forEach(function (v, idx) { if (v != null && sr.vals[idx - 1] == null && sr.vals[idx + 1] == null && idx !== last) { paths += '<circle cx="' + X(idx).toFixed(1) + '" cy="' + Y(v).toFixed(1) + '" r="2" style="fill:' + sr.color + '"/>'; } });
        if (!d) { return; }
        if (sr.area && last != null) { paths += '<path class="area" style="fill:' + sr.color + '" d="' + d + 'L' + X(last) + ' ' + Y(mn) + 'L' + X(first) + ' ' + Y(mn) + 'Z"/>'; }
        paths += '<path class="ln" style="stroke:' + sr.color + ';' + (sr.pat ? 'stroke-dasharray:' + sr.pat : '') + '" d="' + d + '"/>';
        if (!sr.comparator && last != null) { paths += '<rect x="' + (X(last) - 3) + '" y="' + (Y(sr.vals[last]) - 3) + '" width="6" height="6" style="fill:' + sr.color + '"/>'; }
        if (o.endLabels && W > 560 && last != null) { paths += '<text class="elab' + (si ? ' sec' : '') + '" x="' + (X(last) + 8) + '" y="' + (Y(sr.vals[last]) + 4 + (si ? 10 : -2)) + '">' + esc(String(sr.name).slice(0, 15)) + '</text>'; }
      });
      var aria = o.m.label + ' ' + (o.R.hourly ? Drupal.t('per hour') : Drupal.t('per day')) + ', ' + o.series.map(function (sr) { return sr.name; }).join(', ') + '. ' + Drupal.t('Use the left and right arrow keys to read each value.');
      host.setAttribute('aria-label', aria);
      host.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" height="' + H + '" role="img" aria-label="' + esc(aria) + '">' + g + paths +
        '<line class="xh" y1="' + pt + '" y2="' + (H - pb) + '" style="display:none"/></svg><div class="mx-tip" aria-hidden="true"></div>';
      var svg = host.querySelector('svg'), xh = svg.querySelector('.xh'), tip = host.querySelector('.mx-tip');
      function show(idx) {
        state.hi = idx; xh.style.display = ''; xh.setAttribute('x1', X(idx)); xh.setAttribute('x2', X(idx));
        tip.innerHTML = '<div class="mx-lbl">' + esc(tipLabel(o.labels[idx], o.R)) + '</div>' + o.series.map(function (sr) {
          var v = sr.vals[idx]; return '<div class="r">' + lineKey(sr) + esc(sr.name) + '<b>' + (v == null ? '–' : esc(o.m.full(v))) + '</b></div>';
        }).join('');
        var left = X(idx) / W * host.clientWidth, tw = tip.offsetWidth || 200;
        tip.style.left = (left + 12 + tw > host.clientWidth ? Math.max(0, left - 12 - tw) : left + 12) + 'px';
        tip.classList.add('on');
      }
      function hide() { xh.style.display = 'none'; tip.classList.remove('on'); }
      host.onmousemove = function (e) { var r = svg.getBoundingClientRect(); var x = (e.clientX - r.left) * W / r.width; show(Math.max(0, Math.min(n - 1, Math.round((x - pl) / ((W - pl - pr) / Math.max(1, n - 1)))))); };
      host.onmouseleave = function () { if (document.activeElement !== host) { hide(); } };
      host.onfocus = function () { show(state.hi != null && state.hi < n ? state.hi : n - 1); };
      host.onblur = hide;
      host.onkeydown = function (e) {
        var idx = state.hi != null ? state.hi : n - 1;
        if (e.key === 'ArrowLeft') { idx = Math.max(0, idx - 1); }
        else if (e.key === 'ArrowRight') { idx = Math.min(n - 1, idx + 1); }
        else if (e.key === 'Home') { idx = 0; }
        else if (e.key === 'End') { idx = n - 1; }
        else { return; }
        e.preventDefault(); show(idx);
      };
    }

    function renderBreakdown(cur, R) {
      var dim = state.dim === 'total' ? 'attribute' : state.dim, m = MET[state.metric];
      var groups = groupsBy(cur, dim).sort(function (x, y) { return weight(y.a) - weight(x.a); });
      var totalVol = groups.reduce(function (sum, g) { return sum + weight(g.a); }, 0) || 1;
      var maxShare = groups.length ? weight(groups[0].a) / totalVol : 1;
      var shareOf = m.additive ? m.label.replace(/^Est\. /, '').toLowerCase() : Drupal.t('volume');
      if (!groups.length) { $('#mx-breakdown').innerHTML = ''; return; }
      var shown = groups.slice(0, 12);
      $('#mx-breakdown').innerHTML = '<thead><tr><th>' + esc(DIMNAME[dim]) + '</th><th>' + esc(Drupal.t('Share of @what', { '@what': shareOf })) + '</th><th class="r">' + esc(m.label) + '</th><th class="r">' + esc(Drupal.t('Trend')) + '</th></tr></thead><tbody>' +
        shown.map(function (g, i) {
          var sh = weight(g.a) / totalVol, v = m.val(g.a), keyed = state.dim !== 'total' && i < 4;
          return '<tr><td>' + (keyed ? '<span style="display:inline-block;vertical-align:middle;margin-right:8px">' + lineKey({ color: SER[i].c, pat: SER[i].p }) + '</span>' : '') + esc(g.name) + '</td>' +
            '<td style="width:34%"><div class="mx-cellbar"><div class="mx-bar"><i style="width:' + (sh / maxShare * 100).toFixed(0) + '%"></i></div><span class="mx-pct">' + Math.round(sh * 100) + '%</span></div></td>' +
            '<td class="r mono">' + (v == null ? '–' : esc(m.full(v))) + '</td>' +
            '<td class="r">' + spark(bucketize(g.rows, R.start, R).map(m.val), i === 0 ? 'var(--signal)' : 'var(--base)', 110, 22) + '</td></tr>';
        }).join('') +
        (groups.length > shown.length ? '<tr class="mx-more"><td colspan="4">' + esc(Drupal.t('@n more. Use the @dim filter to focus on one.', { '@n': groups.length - shown.length, '@dim': DIMNAME[dim] })) + '</td></tr>' : '') + '</tbody>';
    }

    var COLS = [
      ['ts', Drupal.t('Timestamp (@tz)', { '@tz': TZLABEL })], ['partner', Drupal.t('Client')], ['client', Drupal.t('Customer')], ['carrier', Drupal.t('Carrier')], ['attribute', Drupal.t('API')],
      ['volume', Drupal.t('API volume'), 1], ['latency', Drupal.t('Avg latency (ms)'), 1], ['full', Drupal.t('Full billable'), 1], ['half', Drupal.t('Partial success'), 1], ['none', Drupal.t('Not billable'), 1], ['revenue', Drupal.t('Est. revenue'), 1]
    ];
    function renderRecords() {
      var srt = state.sort, rows = (state.cur || []).slice().sort(function (a, b) {
        var x = a[srt.key], y = b[srt.key];
        if (x instanceof Date) { x = +x; y = +y; }
        return (typeof x === 'number' ? x - y : String(x).localeCompare(String(y))) * srt.dir;
      });
      var pages = Math.max(1, Math.ceil(rows.length / CFG.pageSize));
      if (state.page >= pages) { state.page = pages - 1; }
      var slice = rows.slice(state.page * CFG.pageSize, (state.page + 1) * CFG.pageSize);
      $('#mx-count').textContent = Drupal.formatPlural(rows.length, '1 record', '@count records', { '@count': nf0.format(rows.length) });
      var head = '<thead><tr>' + COLS.map(function (c) {
        var on = srt.key === c[0];
        return '<th' + (c[2] ? ' class="r"' : '') + (on ? ' aria-sort="' + (srt.dir > 0 ? 'ascending' : 'descending') + '"' : '') + '><button type="button" data-sort="' + c[0] + '">' + esc(c[1]) + (on ? (srt.dir > 0 ? ' ▲' : ' ▼') : '') + '</button></th>';
      }).join('') + '</tr></thead>';
      var body = slice.length ? slice.map(function (r) {
        var ts = r.id ? '<a href="' + esc(CFG.nodeUrl(r.id)) + '">' + esc(fmtTs(r.ts)) + '</a>' : esc(fmtTs(r.ts));
        return '<tr><td>' + ts + '</td><td>' + esc(r.partner) + '</td><td>' + esc(r.client) + '</td><td>' + esc(r.carrier) + '</td><td>' + esc(r.attribute) + '</td>' +
          '<td class="r mono">' + nf0.format(r.volume) + '</td><td class="r mono">' + nf0.format(r.latency) + '</td><td class="r mono">' + nf0.format(r.full) + '</td><td class="r mono">' + nf0.format(r.half) + '</td><td class="r mono">' + nf0.format(r.none) + '</td><td class="r mono">' + (state.hasRevenue ? esc(cur2.format(r.revenue)) : '–') + '</td></tr>';
      }).join('') : '<tr><td colspan="' + COLS.length + '" style="text-align:center;color:var(--base);padding:32px">' + esc(Drupal.t('No records for this filter and period.')) + '</td></tr>';
      $('#mx-records').innerHTML = head + '<tbody>' + body + '</tbody>';
      $('#mx-pager').innerHTML = pages > 1 ?
        '<button type="button" class="mx-btn mx-sm" data-page="-1"' + (state.page === 0 ? ' disabled' : '') + '>' + esc(Drupal.t('Previous')) + '</button><span>' + esc(Drupal.t('Page @p of @n', { '@p': state.page + 1, '@n': pages })) + '</span><button type="button" class="mx-btn mx-sm" data-page="1"' + (state.page >= pages - 1 ? ' disabled' : '') + '>' + esc(Drupal.t('Next')) + '</button>' :
        '';
    }

    function exportCsv() {
      var cols = ['id', 'ts', 'partner', 'client', 'carrier', 'attribute', 'volume', 'latency', 'full', 'half', 'none'].concat(state.hasRevenue ? ['revenue'] : []);
      var head = ['Node ID', 'Timestamp (UTC)', 'Client', 'Customer', 'Carrier', 'API', 'API volume', 'Avg latency (ms)', 'Full billable', 'Partial success', 'Not billable'].concat(state.hasRevenue ? ['Est. revenue (' + CFG.currency + ')'] : []);
      // Leading = + - @ would make a spreadsheet run the cell as a formula.
      var q = function (v) { v = v instanceof Date ? v.toISOString() : String(v); if (/^[=+\-@\t\r]/.test(v) && isNaN(+v)) { v = "'" + v; } return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
      var csv = [head.join(',')].concat(state.cur.map(function (r) { return cols.map(function (c) { return q(r[c]); }).join(','); })).join('\n');
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
      a.download = 'moriarty-analytics-' + ymd(state.R.start) + '-to-' + ymd(new Date(+state.R.end - 1)) + '.csv';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }

    /* ---------- events ---------- */
    function setDim(d) {
      state.dim = d;
      root.querySelectorAll('.mx-tab').forEach(function (b) { var on = b.getAttribute('data-d') === d; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
    }
    DIMS.forEach(function (k) { F[k].addEventListener('change', render); });
    $('#mx-period').addEventListener('click', function (e) {
      var b = e.target.closest('[data-p]'); if (!b) { return; }
      var p = b.getAttribute('data-p');
      root.querySelectorAll('#mx-period button').forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); });
      $('#mx-custom').hidden = p !== 'custom';
      if (p === 'custom') { $('#mx-from').focus(); return; }
      state.period = p; ensureData();
    });
    $('#mx-apply').addEventListener('click', function () {
      var f = $('#mx-from').value, t = $('#mx-to').value;
      if (!f || !t || f > t) { alertMsg(Drupal.t('Choose a start date that is on or before the end date.')); return; }
      alertMsg(''); state.period = 'custom'; state.custom = { from: f, to: t }; ensureData();
    });
    $('#mx-msel').addEventListener('click', function (e) {
      var b = e.target.closest('[data-m]'); if (!b) { return; }
      state.metric = b.getAttribute('data-m');
      render();
    });
    $('#mx-tabs').addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (!b) { return; } setDim(b.getAttribute('data-d')); renderChart(); renderBreakdown(state.cur, state.R); });
    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-clear]') || e.target.closest('#mx-clear')) { activeFilters().forEach(function (k) { F[k].value = ''; }); render(); }
    });
    $('#mx-records').addEventListener('click', function (e) {
      var b = e.target.closest('[data-sort]'); if (!b) { return; }
      var k = b.getAttribute('data-sort');
      state.sort = state.sort.key === k ? { key: k, dir: -state.sort.dir } : { key: k, dir: (k === 'ts' || /volume|latency|full|half|none|revenue/.test(k)) ? -1 : 1 };
      renderRecords();
    });
    $('#mx-pager').addEventListener('click', function (e) { var b = e.target.closest('[data-page]'); if (!b) { return; } state.page += +b.getAttribute('data-page'); renderRecords(); });
    $('#mx-csv').addEventListener('click', exportCsv);
    if (window.ResizeObserver) { var rt; new ResizeObserver(function () { clearTimeout(rt); rt = setTimeout(drawChart, 80); }).observe($('#mx-chart')); }

    /* ---------- init ---------- */
    var today = new Date();
    $('#mx-to').value = ymd(today); $('#mx-from').value = ymd(addDays(today, -13));
    root.querySelectorAll('#mx-period button').forEach(function (x) { var on = x.getAttribute('data-p') === state.period; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); });
    $('#mx-tzhint').textContent = TZ === 'UTC' ?
      Drupal.t('Dates are whole days in @tz, the time the records are stored in.', { '@tz': TZLABEL }) :
      Drupal.t('Dates are whole days in @tz.', { '@tz': TZLABEL });
    load();
  }
})(Drupal, drupalSettings, once);
