/* 播放页脚本：m3u8 播放（本地 hls.js 优先）+ 自动下一集 + 投屏（Remote Playback / AirPlay / Chromecast / 分享 / 复制地址） */
(function () {
  'use strict';

  var box = document.getElementById('player');
  var video = box ? box.querySelector('video') : null;
  if (!box || !video) return;

  var src = (box.getAttribute('data-src') || '').trim();
  var title = box.getAttribute('data-title') || document.title;
  var poster = box.getAttribute('data-poster') || '';
  var nextUrl = (box.getAttribute('data-next-url') || '').trim();
  var nextName = (box.getAttribute('data-next-name') || '').trim();
  var epName = (box.getAttribute('data-epname') || '').trim();
  var videoName = (box.getAttribute('data-video-name') || '').trim();
  var epCount = parseInt(box.getAttribute('data-epcount') || '0', 10) || 0;
  var tip = document.getElementById('player-tip');
  var hls = null;
  var isM3u8 = /\.m3u8(\?|#|$)/i.test(src);
  var hlsUrls = [
    '/assets/js/hls.min.js',
    'https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js',
    'https://unpkg.com/hls.js@1.5.17/dist/hls.min.js',
    'https://cdn.bootcdn.net/ajax/libs/hls.js/1.5.17/hls.min.js'
  ];

  /* ======================= 播放记录：续播定位 + 单集进度保存（同账号跨设备） ======================= */
  var historyVideoId = parseInt(box.getAttribute('data-video-id') || '0', 10) || 0;
  var historyFrom = (box.getAttribute('data-from') || '').trim();
  var historyEp = parseInt(box.getAttribute('data-epid') || '0', 10) || 0;
  var historyEpName = (box.getAttribute('data-epname') || '').trim();
  var startAt = parseFloat(box.getAttribute('data-start') || '0') || 0;
  var progressUrl = box.getAttribute('data-progress-url') || '/index.php?p=history_progress';
  var csrfToken = ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');
  var lastSavedAt = 0;
  var lastSavedTime = -1;
  var resumeApplied = false;

  function applyResume() {
    if (resumeApplied || startAt <= 1) { return; }
    var d = video.duration;
    if (isFinite(d) && d > 0) {
      resumeApplied = true;
      var target = Math.min(startAt, Math.max(0, d - 1));
      if (target > 1) {
        try { video.currentTime = target; } catch (e) {}
      }
    }
  }
  video.addEventListener('loadedmetadata', applyResume);

  function historyPayload() {
    if (!historyVideoId) { return ''; }
    var t = video.currentTime || 0;
    if (video.ended) { t = 0; }
    var d = video.duration;
    d = (isFinite(d) && d > 0) ? Math.round(d) : 0;
    var sec = Math.max(0, Math.floor(t));
    if (d > 0 && sec > d) { sec = d; }
    return 'video_id=' + encodeURIComponent(historyVideoId)
      + '&from=' + encodeURIComponent(historyFrom)
      + '&ep=' + encodeURIComponent(historyEp)
      + '&ep_name=' + encodeURIComponent(historyEpName)
      + '&time=' + encodeURIComponent(sec)
      + '&duration=' + encodeURIComponent(d)
      + '&_token=' + encodeURIComponent(csrfToken);
  }
  function saveProgress(force, useBeacon) {
    if (!historyVideoId) { return; }
    var qs = historyPayload();
    if (!qs) { return; }
    var now = Date.now();
    var cur = video.ended ? 0 : Math.floor(video.currentTime || 0);
    if (!force && (now - lastSavedAt < 5000 || Math.abs(cur - lastSavedTime) < 2)) { return; }
    lastSavedAt = now;
    lastSavedTime = cur;
    if (useBeacon && navigator.sendBeacon) {
      try {
        if (navigator.sendBeacon(progressUrl, new Blob([qs], { type: 'application/x-www-form-urlencoded;charset=UTF-8' }))) { return; }
      } catch (e) {}
    }
    try {
      fetch(progressUrl, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: qs
      }).catch(function () {});
    } catch (e) {}
  }
  video.addEventListener('timeupdate', function () { if (!video.paused) { saveProgress(false, false); } });
  video.addEventListener('pause', function () { saveProgress(true, false); });
  video.addEventListener('seeked', function () { saveProgress(true, false); });
  video.addEventListener('ended', function () { saveProgress(true, true); });
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { saveProgress(true, true); } });
  window.addEventListener('pagehide', function () { saveProgress(true, true); });
  window.addEventListener('beforeunload', function () { saveProgress(true, true); });

  function showTip(msg) { if (!tip) return; tip.textContent = msg; tip.hidden = false; }
  function hideTip() { if (tip) tip.hidden = true; }
  function ready() { box.classList.add('is-ready'); clearWatchdog(); }

  /* ======================= 自动下一集（默认开启，无开关） ======================= */
  var overlay = document.getElementById('autonext');
  var overlayLabel = document.getElementById('autonext-label');
  var overlayName = document.getElementById('autonext-name');
  var overlayCount = document.getElementById('autonext-count');
  var overlayPlay = document.getElementById('autonext-play');
  var overlayCancel = document.getElementById('autonext-cancel');
  var countTimer = null;
  var endedHandled = false;

  function stopCountdown() {
    if (countTimer) { clearInterval(countTimer); countTimer = null; }
  }
  function hideOverlay() {
    stopCountdown();
    if (overlay) overlay.hidden = true;
  }
  function replay() {
    hideOverlay();
    try { video.currentTime = 0; video.play(); } catch (e) {}
  }
  function goNext() {
    stopCountdown();
    if (nextUrl) { window.location.href = nextUrl; return; }
    replay();
  }
  function showOverlay(label, name, countdown, primaryText, showCancel) {
    if (!overlay) return;
    if (overlayLabel) overlayLabel.textContent = label;
    if (overlayName) overlayName.textContent = name || '';
    if (overlayPlay) overlayPlay.textContent = primaryText || '立即播放';
    if (overlayCancel) overlayCancel.hidden = !showCancel;
    if (overlayCount) overlayCount.textContent = countdown > 0 ? (countdown + ' 秒后自动播放') : '';
    overlay.hidden = false;
  }
  function startCountdown(seconds) {
    stopCountdown();
    var left = seconds;
    if (overlayCount) overlayCount.textContent = left + ' 秒后自动播放';
    countTimer = setInterval(function () {
      left--;
      if (left <= 0) {
        stopCountdown();
        if (overlayCount) overlayCount.textContent = '正在切换下一集…';
        goNext();
        return;
      }
      if (overlayCount) overlayCount.textContent = left + ' 秒后自动播放';
    }, 1000);
  }
  function onEnded() {
    if (endedHandled) return;
    endedHandled = true;
    if (nextUrl) {
      // 有下一集：倒计时自动播放下一集
      showOverlay('即将自动播放下一集', nextName || '下一集', 3, '立即播放', true);
      startCountdown(3);
    } else {
      // 电影 / 最后一集：提示已播放完毕，可重播
      var finishedName = epCount > 1
        ? ((videoName ? videoName + ' · ' : '') + (epName || '') + ' 已播放完毕')
        : ((videoName ? videoName + ' ' : '') + '已播放完毕');
      showOverlay('已播放完毕', finishedName, 0, '重播', false);
    }
  }

  video.addEventListener('ended', onEnded);
  video.addEventListener('play', function () {
    if (endedHandled) { endedHandled = false; hideOverlay(); }
  });
  video.addEventListener('seeking', function () {
    if (endedHandled && video.currentTime < (video.duration || 0) - 1.5) { endedHandled = false; hideOverlay(); }
  });
  if (overlayPlay) {
    overlayPlay.addEventListener('click', function () {
      stopCountdown();
      if (nextUrl) { window.location.href = nextUrl; } else { replay(); }
    });
  }
  if (overlayCancel) {
    overlayCancel.addEventListener('click', function () { hideOverlay(); });
  }

  /* ======================= 线路失败：5 秒后自动切到下一个源 ======================= */
  var failNextUrl = (box.getAttribute('data-fail-next-url') || '').trim();
  var failNextName = (box.getAttribute('data-fail-next-name') || '').trim();
  var lineCount = parseInt(box.getAttribute('data-line-count') || '1', 10) || 1;
  var lineName = box.getAttribute('data-line-name') || '';
  var failOverlay = document.getElementById('playfail');
  var failLabel = document.getElementById('playfail-label');
  var failName = document.getElementById('playfail-name');
  var failCount = document.getElementById('playfail-count');
  var failSwitchBtn = document.getElementById('playfail-switch');
  var failCancelBtn = document.getElementById('playfail-cancel');
  var failTimer = null;
  var failHandled = false;
  var watchdog = null;
  var retryNet = 0;
  var retryMedia = 0;

  function clearWatchdog() {
    if (watchdog) { clearTimeout(watchdog); watchdog = null; }
  }
  function startWatchdog(ms) {
    clearWatchdog();
    watchdog = setTimeout(function () {
      if (!box.classList.contains('is-ready')) { triggerFail(); }
    }, ms || 12000);
  }
  function hideFail() {
    if (failTimer) { clearInterval(failTimer); failTimer = null; }
    if (failOverlay) failOverlay.hidden = true;
  }
  function triggerFail() {
    if (failHandled) return;
    failHandled = true;
    clearWatchdog();
    stopCountdown();
    hideOverlay();
    hideTip();
    ready();
    if (failOverlay) failOverlay.hidden = false;
    if (lineCount > 1 && failNextUrl) {
      if (failLabel) failLabel.textContent = '当前线路播放失败';
      if (failName) failName.textContent = '「' + (lineName || '当前线路') + '」不可用，5 秒后自动切换到「' + (failNextName || '下一条线路') + '」';
      if (failSwitchBtn) { failSwitchBtn.hidden = false; failSwitchBtn.textContent = '立即切换'; }
      if (failCancelBtn) failCancelBtn.hidden = false;
      var left = 5;
      if (failCount) failCount.textContent = left + ' 秒后自动切换线路';
      failTimer = setInterval(function () {
        left--;
        if (left <= 0) {
          clearInterval(failTimer); failTimer = null;
          if (failCount) failCount.textContent = '正在切换线路…';
          window.location.href = failNextUrl;
          return;
        }
        if (failCount) failCount.textContent = left + ' 秒后自动切换线路';
      }, 1000);
    } else {
      // 只有一个源：直接告知用户加载失败
      if (failLabel) failLabel.textContent = '视频加载失败';
      if (failName) failName.textContent = '可能线路失效或存在跨域限制';
      if (failSwitchBtn) failSwitchBtn.hidden = true;
      if (failCancelBtn) failCancelBtn.hidden = true;
      if (failCount) failCount.textContent = '';
    }
  }
  if (failSwitchBtn) {
    failSwitchBtn.addEventListener('click', function () {
      if (failNextUrl) window.location.href = failNextUrl;
    });
  }
  if (failCancelBtn) {
    failCancelBtn.addEventListener('click', function () { hideFail(); });
  }

  /* ======================= 播放器 ======================= */
  function nativePlay() {
    if (!src) return;
    startWatchdog(12000);
    video.src = src;
    video.addEventListener('loadedmetadata', ready, { once: true });
    video.addEventListener('error', function () {
      if (video.error || !video.currentSrc) { triggerFail(); }
      else { ready(); }
    });
    var p = video.play();
    if (p && p.catch) { p.catch(function () {}); }
  }

  function attachHls() {
    if (!window.Hls || !window.Hls.isSupported()) { nativePlay(); return; }
    try {
      startWatchdog(12000);
      hls = new window.Hls({ maxBufferLength: 30, maxMaxBufferLength: 60, enableWorker: true, lowLatencyMode: false });
      hls.loadSource(src);
      hls.attachMedia(video);
      hls.on(window.Hls.Events.MANIFEST_PARSED, function () {
        ready(); hideTip();
        var p = video.play();
        if (p && p.catch) { p.catch(function () {}); }
      });
      hls.on(window.Hls.Events.ENDED, onEnded);
      hls.on(window.Hls.Events.ERROR, function (evt, data) {
        if (!data || !data.fatal) return;
        if (data.type === window.Hls.ErrorTypes.NETWORK_ERROR) {
          retryNet++;
          if (retryNet <= 2 && !failHandled) {
            showTip('网络异常，正在尝试重新连接播放地址…');
            try { hls.startLoad(); } catch (e) {}
          } else {
            try { hls.destroy(); } catch (e) {}
            triggerFail();
          }
        } else if (data.type === window.Hls.ErrorTypes.MEDIA_ERROR) {
          retryMedia++;
          if (retryMedia <= 2 && !failHandled) {
            showTip('媒体解码异常，正在尝试恢复…');
            try { hls.recoverMediaError(); } catch (e) {}
          } else {
            try { hls.destroy(); } catch (e) {}
            triggerFail();
          }
        } else {
          try { hls.destroy(); } catch (e) {}
          triggerFail();
        }
      });
    } catch (e) { nativePlay(); }
  }

  function loadHlsScript(idx) {
    if (window.Hls) { attachHls(); return; }
    if (idx >= hlsUrls.length) { nativePlay(); return; }
    var s = document.createElement('script');
    s.src = hlsUrls[idx];
    s.async = true;
    s.onload = function () { attachHls(); };
    s.onerror = function () { loadHlsScript(idx + 1); };
    document.head.appendChild(s);
  }

  if (!src) {
    ready();
    showTip('没有可用的播放地址');
  } else if (isM3u8) {
    // m3u8 一律优先用 hls.js 播放：部分浏览器（如 Windows Edge）canPlayType 返回 "maybe" 但原生 HLS 实际无法解码（如豪华云的加密流）
    // hls.js 脚本加载失败或不支持 MSE 时，loadHlsScript / attachHls 内部会自动回退到 nativePlay()
    loadHlsScript(0);
  } else {
    nativePlay();
  }

  /* 当前集自动定位到选集列表中间 */
  var active = document.querySelector('.side-ep.active');
  if (active && active.scrollIntoView) {
    var list = document.getElementById('side-ep-list');
    if (list && list.scrollHeight > list.clientHeight + 4) {
      list.scrollTop = Math.max(0, active.offsetTop - list.offsetTop - list.clientHeight / 2 + active.clientHeight);
    }
  }

  /* ======================= 投屏 ======================= */
  var castModal = document.getElementById('cast-modal');
  if (!castModal) return;
  var statusEl = document.getElementById('cast-status');
  var remoteTag = document.getElementById('cast-remote-tag');
  var castReady = false;
  var castLoading = false;
  var castFailed = false;

  function setStatus(msg, isErr) {
    if (!statusEl) return;
    statusEl.hidden = false;
    statusEl.textContent = msg;
    statusEl.className = 'cast-status' + (isErr ? ' err' : '');
    try { statusEl.scrollIntoView({ block: 'nearest' }); } catch (e) {}
  }
  function bodyLock(on) {
    try {
      document.documentElement.classList.toggle('modal-open', on);
      document.body.classList.toggle('modal-open', on);
    } catch (e) {}
  }
  function openModal() {
    castModal.hidden = false;
    bodyLock(true);
    refreshCastSupport();
  }
  function closeModal() {
    castModal.hidden = true;
    bodyLock(false);
  }
  function refreshCastSupport() {
    if (!remoteTag) return;
    if (hasRemote()) { remoteTag.textContent = '可用'; remoteTag.className = 'cast-tag ok'; }
    else if (typeof video.webkitShowPlaybackTargetPicker === 'function') { remoteTag.textContent = 'AirPlay 可用'; remoteTag.className = 'cast-tag ok'; }
    else { remoteTag.textContent = '当前设备不支持'; remoteTag.className = 'cast-tag off'; }
  }
  function hasRemote() {
    try { return !!(video.remote && typeof video.remote.prompt === 'function'); } catch (e) { return false; }
  }
  function hasAirPlay() {
    return typeof video.webkitShowPlaybackTargetPicker === 'function';
  }

  /* 全局事件委托：确保任何情况下点击按钮都有响应 */
  document.addEventListener('click', function (e) {
    var t = e.target && e.target.closest ? e.target.closest('#cast-open,#cast-close,#cast-remote-btn,#cast-chrome-btn,#cast-share-btn,#cast-copy-btn,#cast-copy-m3u8-btn,#cast-modal') : null;
    if (!t) return;
    if (t.id === 'cast-open') { openModal(); return; }
    if (t.id === 'cast-close') { closeModal(); return; }
    if (t.id === 'cast-modal') { if (e.target === castModal) closeModal(); return; }
    if (t.id === 'cast-remote-btn') { doRemoteCast(); return; }
    if (t.id === 'cast-chrome-btn') { doChromeCast(); return; }
    if (t.id === 'cast-share-btn') { doShare(); return; }
    if (t.id === 'cast-copy-btn') { doCopyPage(); return; }
    if (t.id === 'cast-copy-m3u8-btn') { doCopyStream(); return; }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !castModal.hidden) closeModal(); });

  function doRemoteCast() {
    if (hasRemote()) {
      setStatus('请在弹出的设备列表中选择要投屏的电视…', false);
      try {
        video.remote.prompt().then(function () {
          setStatus('已连接投屏设备，正在电视上播放。', false);
        }).catch(function () {
          setStatus('已取消投屏或附近没有找到可用设备。请确认手机与电视在同一 Wi-Fi，或使用下方的复制地址方式。', true);
        });
      } catch (e) {
        setStatus('调起系统投屏失败，请使用下方的复制地址方式。', true);
      }
      return;
    }
    if (hasAirPlay()) {
      try {
        video.webkitShowPlaybackTargetPicker();
        setStatus('已调起 AirPlay 设备列表，请选择要投屏的电视 / 盒子。', false);
      } catch (e) {
        setStatus('调起 AirPlay 失败，请点击视频播放器右下角的 AirPlay 图标。', true);
      }
      return;
    }
    setStatus('当前浏览器不支持系统设备投屏。请改用：复制视频流地址，粘贴到电视端播放器的「网络串流」；或使用电视自带的投屏 App。', true);
  }

  function loadCastSdk() {
    if (castReady) return Promise.resolve(true);
    if (castFailed) return Promise.resolve(false);
    return new Promise(function (resolve) {
      var done = false;
      var finish = function (ok) {
        if (done) return;
        done = true; castLoading = false;
        if (ok) {
          try {
            var ctx = window.cast.framework.CastContext.getInstance();
            ctx.setOptions({
              receiverApplicationId: window.chrome.cast.media.DEFAULT_MEDIA_RECEIVER_APP_ID,
              autoJoinPolicy: window.chrome.cast.AutoJoinPolicy.ORIGIN_SCOPED
            });
            castReady = true;
            resolve(true);
            return;
          } catch (e) {}
        }
        castFailed = true;
        resolve(false);
      };
      if (window.chrome && window.cast && window.cast.framework) { finish(true); return; }
      if (castLoading) { setTimeout(function () { finish(castReady); }, 4000); return; }
      castLoading = true;
      var s = document.createElement('script');
      s.src = 'https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1';
      s.async = true;
      s.onload = function () { finish(!!(window.cast && window.cast.framework)); };
      s.onerror = function () { finish(false); };
      document.head.appendChild(s);
      setTimeout(function () { finish(!!(window.cast && window.cast.framework)); }, 6000);
    });
  }

  function doChromeCast() {
    if (!castReady) setStatus('正在加载 Chromecast 组件，请稍候…', false);
    loadCastSdk().then(function (ok) {
      if (!ok) {
        setStatus('Chromecast 组件加载失败（国内网络通常无法访问 Google Cast），请使用系统投屏或复制视频流地址。', true);
        return;
      }
      var ctx = window.cast.framework.CastContext.getInstance();
      ctx.requestSession().then(function () {
        var type = isM3u8 ? 'application/x-mpegURL' : 'video/mp4';
        var mediaInfo = new window.chrome.cast.media.MediaInfo(src, type);
        var meta = new window.chrome.cast.media.GenericMediaMetadata();
        meta.title = title;
        if (poster) { try { meta.images = [new window.chrome.cast.Image(poster)]; } catch (e) {} }
        mediaInfo.metadata = meta;
        var req = new window.chrome.cast.media.LoadRequest(mediaInfo);
        req.autoplay = true;
        return ctx.getCurrentSession().loadMedia(req);
      }).then(function () {
        setStatus('已连接 Chromecast 设备，正在电视上播放。', false);
      }).catch(function (err) {
        var d = err && (err.description || err.message) ? (err.description || err.message) : '已取消或连接失败';
        setStatus('投屏未连接：' + d + '。可尝试系统投屏或复制视频流地址。', true);
      });
    });
  }

  function doShare() {
    if (!navigator.share) {
      setStatus('当前浏览器不支持系统分享，请使用「复制播放页面地址」。', true);
      return;
    }
    try {
      navigator.share({ title: title, url: location.href }).then(function () {
        setStatus('已调起系统分享，可选择电视端应用或设备。', false);
      }).catch(function () {});
    } catch (e) {
      setStatus('调起系统分享失败，请使用「复制播放页面地址」。', true);
    }
  }

  function copyText(text) {
    return new Promise(function (resolve) {
      function fallback() {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        ta.style.top = '0';
        document.body.appendChild(ta);
        ta.select();
        ta.setSelectionRange(0, text.length);
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        resolve(ok);
      }
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () { resolve(true); }).catch(fallback);
      } else {
        fallback();
      }
    });
  }

  function doCopyPage() {
    copyText(location.href).then(function (ok) {
      if (ok) setStatus('已复制播放页面地址，可在电视端浏览器或投屏 App 中粘贴打开。', false);
      else setStatus('复制失败，请长按地址栏手动复制：' + location.href, true);
    });
  }
  function doCopyStream() {
    if (!src) { setStatus('当前没有可复制的播放地址。', true); return; }
    copyText(src).then(function (ok) {
      if (ok) setStatus('已复制视频流地址（m3u8），粘贴到电视端播放器的「网络串流 / 添加 URL」即可播放。', false);
      else setStatus('复制失败，请长按手动复制：' + src, true);
    });
  }

  /* 返回/页面恢复时确保不会残留锁定滚动 */
  window.addEventListener('pageshow', function () { if (!castModal.hidden) closeModal(); bodyLock(false); });
  window.addEventListener('popstate', function () { if (!castModal.hidden) closeModal(); bodyLock(false); });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && castModal.hidden) bodyLock(false);
  });
})();
