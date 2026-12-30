/* 播放页弹幕渲染：拉取后台弹幕接口 → 按播放时间滚动/顶部/底部显示 */
(function () {
  'use strict';

  var box = document.getElementById('player');
  var layer = document.getElementById('danmaku-layer');
  var toggle = document.getElementById('danmaku-toggle');
  var video = box ? box.querySelector('video') : null;
  if (!box || !layer || !video) return;

  var toggleBar = document.getElementById('danmaku-toolbar-btn');
  var apiUrl = box.getAttribute('data-danmaku-url') || '/index.php?p=danmaku';
  var videoId = parseInt(box.getAttribute('data-video-id') || '0', 10) || 0;
  var ep = parseInt(box.getAttribute('data-epid') || '0', 10) || 0;
  if (videoId <= 0) return;

  var STORE_KEY = 'ys_dm_on';
  var cfg = {
    default_on: box.getAttribute('data-danmaku-default') === '1' ? 1 : 0,
    opacity: 0.85,
    font_size: 22,
    speed: 110,
    max_onscreen: 60,
    show_scroll: 1,
    show_top: 1,
    show_bottom: 1
  };
  var enabled = true;
  try {
    var saved = window.localStorage ? localStorage.getItem(STORE_KEY) : null;
    if (saved === '0') enabled = false;
    else if (saved === '1') enabled = true;
    else enabled = !!cfg.default_on;
  } catch (e) { enabled = !!cfg.default_on; }

  var items = [];
  var ptr = 0;
  var lastT = -1;
  var activeNodes = 0;
  var activeAnims = [];
  var laneFree = [];
  var topFree = [];
  var bottomFree = [];
  var rafId = 0;

  function sanitizeColor(c) {
    c = String(c || '').trim();
    return /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(c) ? c : '#FFFFFF';
  }

  function applyToggleUi() {
    layer.classList.toggle('is-off', !enabled);
    if (toggle) {
      toggle.classList.toggle('is-off', !enabled);
      toggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
      var span = toggle.querySelector('span');
      if (span) span.textContent = enabled ? '弹幕' : '弹幕关';
    }
    if (toggleBar) {
      toggleBar.classList.toggle('is-off', !enabled);
      toggleBar.setAttribute('aria-pressed', enabled ? 'true' : 'false');
      var tsp = toggleBar.querySelector('span');
      if (tsp) tsp.textContent = enabled ? '弹幕：开' : '弹幕：关';
    }
  }
  function setEnabled(next) {
    enabled = !!next;
    try { if (window.localStorage) localStorage.setItem(STORE_KEY, enabled ? '1' : '0'); } catch (err) {}
    applyToggleUi();
    if (enabled) {
      if (layer.style.display === 'none') layer.style.display = '';
      if (toggle) toggle.style.display = '';
      resetTo(video.currentTime || 0);
    } else {
      clearAll();
    }
  }

  function removeActiveAnim(anim) {
    var i = activeAnims.indexOf(anim);
    if (i >= 0) activeAnims.splice(i, 1);
  }

  function clearAll() {
    activeAnims.forEach(function (a) {
      try { a.cancel(); } catch (e) {}
    });
    activeAnims = [];
    layer.textContent = '';
    activeNodes = 0;
    laneFree = [];
    topFree = [];
    bottomFree = [];
  }

  function pauseAll() {
    activeAnims.forEach(function (a) { try { if (a.playState === 'running') a.pause(); } catch (e) {} });
  }
  function resumeAll() {
    activeAnims.forEach(function (a) { try { if (a.playState === 'paused') a.play(); } catch (e) {} });
  }

  function lowerBound(t) {
    var lo = 0, hi = items.length;
    while (lo < hi) {
      var mid = (lo + hi) >> 1;
      if (items[mid].t < t) lo = mid + 1;
      else hi = mid;
    }
    return lo;
  }

  function resetTo(t) {
    clearAll();
    ptr = lowerBound(Math.max(0, t - 0.25));
    lastT = t;
  }

  function trackAnim(el, anim, onDone) {
    var done = false;
    function finish() {
      if (done) return;
      done = true;
      removeActiveAnim(anim);
      if (el.parentNode) el.parentNode.removeChild(el);
      if (activeNodes > 0) activeNodes--;
      if (onDone) onDone();
    }
    if (anim) {
      activeAnims.push(anim);
      anim.onfinish = finish;
    }
    var dur = anim && anim.effect ? (anim.effect.getTiming().duration || 6000) : 6000;
    setTimeout(finish, dur + 800);
  }

  function makeEl(it) {
    var el = document.createElement('span');
    el.className = 'dm-item';
    el.textContent = it.x;
    el.style.fontSize = cfg.font_size + 'px';
    el.style.color = sanitizeColor(it.c);
    return el;
  }

  function launch(it) {
    if (!enabled) return;
    if (activeNodes >= cfg.max_onscreen) return;
    var W = layer.clientWidth || box.clientWidth || 960;
    var H = layer.clientHeight || box.clientHeight || 540;
    if (W < 40 || H < 40) return;
    var lineH = Math.ceil(cfg.font_size * 1.5);
    var now = performance.now();
    var m = parseInt(it.m, 10) || 1;

    if (m === 5) {
      if (!cfg.show_top) return;
      var topLanes = 3;
      if (!topFree.length) topFree = [0, 0, 0];
      var tl = -1;
      for (var i = 0; i < topLanes; i++) {
        if ((topFree[i] || 0) <= now) { tl = i; break; }
      }
      if (tl < 0) return;
      topFree[tl] = now + 4000;
      var elTop = makeEl(it);
      elTop.style.visibility = 'hidden';
      layer.appendChild(elTop);
      var wTop = elTop.offsetWidth || (String(it.x).length * cfg.font_size);
      elTop.style.visibility = '';
      elTop.style.left = Math.max(6, Math.round((W - wTop) / 2)) + 'px';
      elTop.style.top = (tl * lineH + 6) + 'px';
      activeNodes++;
      var aTop = elTop.animate(
        [{ opacity: 0 }, { opacity: 1, offset: 0.06 }, { opacity: 1, offset: 0.92 }, { opacity: 0 }],
        { duration: 4000, easing: 'linear', fill: 'forwards' }
      );
      trackAnim(elTop, aTop);
      return;
    }

    if (m === 4) {
      if (!cfg.show_bottom) return;
      var botLanes = 3;
      if (!bottomFree.length) bottomFree = [0, 0, 0];
      var bl = -1;
      for (var j = 0; j < botLanes; j++) {
        if ((bottomFree[j] || 0) <= now) { bl = j; break; }
      }
      if (bl < 0) return;
      bottomFree[bl] = now + 4000;
      var elBot = makeEl(it);
      elBot.style.visibility = 'hidden';
      layer.appendChild(elBot);
      var wBot = elBot.offsetWidth || (String(it.x).length * cfg.font_size);
      elBot.style.visibility = '';
      elBot.style.left = Math.max(6, Math.round((W - wBot) / 2)) + 'px';
      var reserve = 54;
      elBot.style.top = Math.max(lineH, H - reserve - (bl + 1) * lineH) + 'px';
      activeNodes++;
      var aBot = elBot.animate(
        [{ opacity: 0 }, { opacity: 1, offset: 0.06 }, { opacity: 1, offset: 0.92 }, { opacity: 0 }],
        { duration: 4000, easing: 'linear', fill: 'forwards' }
      );
      trackAnim(elBot, aBot);
      return;
    }

    if (!cfg.show_scroll) return;
    var lanes = Math.max(1, Math.floor((H * 0.74) / lineH));
    if (laneFree.length !== lanes) {
      var nf = [];
      for (var k = 0; k < lanes; k++) nf.push(laneFree[k] || 0);
      laneFree = nf;
    }
    var lane = -1;
    for (var l = 0; l < lanes; l++) {
      if ((laneFree[l] || 0) <= now) { lane = l; break; }
    }
    if (lane < 0) return;

    var el = makeEl(it);
    el.style.visibility = 'hidden';
    layer.appendChild(el);
    var w = el.offsetWidth || (String(it.x).length * cfg.font_size);
    el.style.visibility = '';
    el.style.top = (lane * lineH + 4) + 'px';
    var speed = Math.max(30, cfg.speed);
    var dur = Math.round((W + w + 20) / speed * 1000);
    laneFree[lane] = now + ((w + 36) / speed) * 1000;
    activeNodes++;
    var anim = el.animate(
      [{ transform: 'translateX(' + W + 'px)' }, { transform: 'translateX(' + (-w - 10) + 'px)' }],
      { duration: dur, easing: 'linear', fill: 'forwards' }
    );
    trackAnim(el, anim);
  }

  function loop() {
    rafId = requestAnimationFrame(loop);
    if (!enabled || !items.length) return;
    var t = video.currentTime || 0;
    if (lastT < 0) {
      ptr = lowerBound(Math.max(0, t - 0.25));
      lastT = t;
    }
    if (Math.abs(t - lastT) > 1.2) {
      resetTo(t);
      return;
    }
    lastT = t;
    if (video.paused || video.ended) return;
    while (ptr < items.length && items[ptr].t <= t + 0.05) {
      var it = items[ptr++];
      if (t - it.t <= 1.0) launch(it);
    }
  }

  function applySettings(s) {
    if (!s) return;
    ['opacity', 'font_size', 'speed', 'max_onscreen'].forEach(function (k) {
      if (typeof s[k] === 'number' || typeof s[k] === 'string') {
        var v = parseFloat(s[k]);
        if (!isNaN(v)) cfg[k] = v;
      }
    });
    ['show_scroll', 'show_top', 'show_bottom', 'default_on'].forEach(function (k) {
      if (s[k] !== undefined) cfg[k] = parseInt(s[k], 10) ? 1 : 0;
    });
    layer.style.opacity = String(Math.max(0.1, Math.min(1, cfg.opacity)));
  }

  function load() {
    var qs = 'id=' + encodeURIComponent(videoId) + '&ep=' + encodeURIComponent(ep);
    fetch(apiUrl + (apiUrl.indexOf('?') >= 0 ? '&' : '?') + qs, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j) return;
      if (j.settings) applySettings(j.settings);
      if (j.enabled === false) {
        // 后台关闭弹幕：隐藏开关与图层
        if (toggle) toggle.style.display = 'none';
        if (toggleBar) toggleBar.style.display = 'none';
        layer.style.display = 'none';
        enabled = false;
        return;
      }
      items = Array.isArray(j.list) ? j.list.slice() : [];
      items.sort(function (a, b) { return (a.t || 0) - (b.t || 0); });
      if (toggle) {
        var label = items.length ? ('弹幕开关（已加载 ' + items.length + ' 条' + (j.source_name ? ' · ' + j.source_name : '') + '）') : '弹幕开关（暂无弹幕）';
        if (j.message && !items.length) label += '：' + j.message;
        toggle.title = label;
      }
      resetTo(video.currentTime || 0);
    }).catch(function () {
      if (toggle) toggle.title = '弹幕加载失败';
    });
  }

  if (toggle) {
    toggle.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      setEnabled(!enabled);
    });
  }
  if (toggleBar) {
    toggleBar.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      setEnabled(!enabled);
    });
  }

  video.addEventListener('pause', pauseAll);
  video.addEventListener('play', resumeAll);
  video.addEventListener('seeking', clearAll);
  video.addEventListener('seeked', function () { resetTo(video.currentTime || 0); });
  video.addEventListener('ratechange', function () {
    var rate = video.playbackRate || 1;
    activeAnims.forEach(function (a) {
      try { a.playbackRate = rate; } catch (e) {}
    });
  });

  applyToggleUi();
  applySettings(cfg);
  load();
  rafId = requestAnimationFrame(loop);
  window.addEventListener('pagehide', function () { if (rafId) cancelAnimationFrame(rafId); });
})();
