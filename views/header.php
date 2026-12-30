<?php
/**
 * 前台公共头部
 * 期望变量：$pageTitle, $navActive
 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$siteName = setting('site_name', '影视大全');
$pageTitle = $pageTitle ?? $siteName;
$navActive = $navActive ?? 'home';
$logoUrl = site_logo();
$logoExt = strtolower(pathinfo(parse_url($logoUrl, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
$logoType = $logoExt === 'svg' ? 'image/svg+xml' : ($logoExt === 'ico' ? 'image/x-icon' : ($logoExt === 'jpg' || $logoExt === 'jpeg' ? 'image/jpeg' : ($logoExt === 'webp' ? 'image/webp' : 'image/png')));
// 顶部导航：仅显示后台「分类管理」中勾选了「顶部导航」的顶级分类，并按当前用户组权限过滤
$curUser = current_user();
$navTop = array_slice(user_nav_categories($curUser), 0, 9);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<meta name="format-detection" content="telephone=no">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="x5-orientation" content="portrait">
<meta name="screen-orientation" content="portrait">
<title><?= e($pageTitle) ?></title>
<script>
/* 手机端禁止用户缩放画面（iOS 会忽略 user-scalable=no，这里补上手势拦截） */
(function () {
  function prevent(e) { if (e.cancelable) e.preventDefault(); }
  document.addEventListener('gesturestart', prevent, { passive: false });
  document.addEventListener('gesturechange', prevent, { passive: false });
  document.addEventListener('gestureend', prevent, { passive: false });
  document.addEventListener('touchmove', function (e) {
    if (e.touches && e.touches.length > 1) { prevent(e); }
  }, { passive: false });
  var last = 0;
  document.addEventListener('touchend', function (e) {
    var now = Date.now();
    var t = e.target;
    // 交互元素（链接/按钮/输入框）不拦截，避免误伤正常点击；其余区域快速连点用于拦截双击放大
    if (now - last <= 280 && !(t && t.closest && t.closest('a,button,input,textarea,select,label'))) {
      prevent(e);
    }
    last = now;
  }, { passive: false });
})();
</script>
<link rel="stylesheet" href="<?= asset('css/front.css') ?>">
<link rel="icon" href="<?= e($logoUrl) ?>" type="<?= e($logoType) ?>">
<link rel="shortcut icon" href="<?= e($logoUrl) ?>">
<link rel="apple-touch-icon" href="<?= e($logoUrl) ?>">
</head>
<body>
<header class="site-header">
  <div class="container header-inner">
    <a class="logo" href="/" aria-label="<?= e($siteName) ?>">
      <img src="<?= e($logoUrl) ?>" alt="" width="34" height="34">
      <span><?= e($siteName) ?></span>
    </a>
    <nav class="main-nav" aria-label="分类导航">
      <a class="<?= $navActive === 'home' ? 'active' : '' ?>" href="/">首页</a>
      <?php foreach ($navTop as $c): ?>
        <a class="<?= ($navActive === 'cat' && (int)($catId ?? 0) === (int)$c['id']) ? 'active' : '' ?>" href="<?= e(front_url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php $searchAds = search_ads(); ?>
    <form class="search-form<?= $searchAds ? ' has-ads' : '' ?>" action="<?= rewrite_enabled() ? '/search.html' : '/index.php' ?>" method="get" role="search">
      <?php if (!rewrite_enabled()): ?><input type="hidden" name="p" value="search"><?php endif; ?>
      <input type="search" name="wd" value="<?= e($wd ?? '') ?>" placeholder="搜索影片、演员、导演" maxlength="40" aria-label="搜索" autocomplete="off">
      <button type="submit" aria-label="搜索">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      </button>
      <?php if ($searchAds): ?>
      <div class="search-ads" id="search-ads" role="menu" aria-label="推荐搜索" hidden>
        <?php foreach ($searchAds as $ad): ?>
          <a class="search-ad-item" role="menuitem" href="<?= e(front_url('search', ['wd' => $ad['wd']])) ?>">
            <span class="search-ad-label"><?= e($ad['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </form>
    <?php if ($curUser): ?>
      <div class="user-box" title="<?= e($curUser['group_name']) ?> · <?= e($curUser['username']) ?>">
        <button type="button" class="user-trigger" id="user-account-trigger" aria-haspopup="dialog" title="点击修改用户名 / 密码">
          <span class="user-avatar"><?= e(mb_substr((string)$curUser['username'], 0, 1)) ?></span>
          <span class="user-name"><?= e($curUser['username']) ?></span>
        </button>
        <button type="button" class="user-history-trigger" id="user-history-trigger" aria-haspopup="dialog" title="查看播放记录，继续观看">播放记录</button>
        <a class="user-logout" href="<?= e(front_url('logout')) ?>" title="退出登录">退出</a>
      </div>
    <?php else: ?>
      <div class="user-box guest">
        <a class="btn btn-ghost btn-sm" href="<?= e(front_url('login')) ?>">登录</a>
        <a class="btn btn-primary btn-sm" href="<?= e(front_url('register')) ?>">注册</a>
      </div>
    <?php endif; ?>
  </div>
  <div class="mobile-cats">
    <div class="container">
      <a class="<?= $navActive === 'home' ? 'active' : '' ?>" href="/">首页</a>
      <?php foreach ($navTop as $c): ?>
        <a class="<?= ($navActive === 'cat' && (int)($catId ?? 0) === (int)$c['id']) ? 'active' : '' ?>" href="<?= e(front_url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</header>
<?php $notice = trim(setting('site_announcement', '')); ?>
<?php if ($notice !== ''): ?>
<div class="site-notice" role="status" aria-label="站点公告">
  <div class="container site-notice-inner">
    <span class="notice-badge">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l4 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15 8a5 5 0 0 1 0 8"/><path d="M18 5a9 9 0 0 1 0 14"/></svg>
      公告
    </span>
    <div class="notice-viewport" id="notice-viewport">
      <div class="notice-track" id="notice-track"><span class="notice-text" id="notice-text"><?= e($notice) ?></span></div>
    </div>
  </div>
</div>
<script>
(function () {
  var vp = document.getElementById('notice-viewport');
  if (!vp) return;
  var track = document.getElementById('notice-track');
  var text = document.getElementById('notice-text');
  if (!track || !text) return;
  function setup() {
    vp.classList.remove('is-marquee');
    var dup = track.querySelector('.notice-text.dup');
    if (dup) dup.parentNode.removeChild(dup);
    track.style.removeProperty('--notice-shift');
    track.style.removeProperty('--notice-duration');
    var overflow = text.scrollWidth - vp.clientWidth;
    if (overflow > 0) {
      var clone = text.cloneNode(true);
      clone.removeAttribute('id');
      clone.classList.add('dup');
      clone.setAttribute('aria-hidden', 'true');
      track.appendChild(clone);
      var shift = text.scrollWidth + 40;
      track.style.setProperty('--notice-shift', shift + 'px');
      track.style.setProperty('--notice-duration', Math.max(8, Math.round(shift / 45)) + 's');
      vp.classList.add('is-marquee');
    }
  }
  setup();
  if (document.fonts && document.fonts.ready) { document.fonts.ready.then(setup); }
  var timer = null;
  window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(setup, 180); });
})();
</script>
<?php endif; ?>
<?php if ($searchAds): ?>
<script>
(function () {
  var form = document.querySelector('.search-form.has-ads');
  if (!form) return;
  var box = document.getElementById('search-ads');
  var input = form.querySelector('input[name="wd"]');
  if (!box || !input) return;
  var open = function () { box.hidden = false; form.classList.add('ads-open'); };
  var close = function () { box.hidden = true; form.classList.remove('ads-open'); };
  input.addEventListener('focus', open);
  input.addEventListener('click', open);
  document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
<?php endif; ?>
<?php if ($curUser): ?>
<div class="play-login-mask" id="acct-modal" role="dialog" aria-modal="true" aria-labelledby="acct-title" hidden>
  <div class="play-login-card">
    <button type="button" class="play-login-close" id="acct-close" aria-label="关闭账号设置弹窗">×</button>
    <div class="auth-head">
      <span class="auth-badge">账号设置</span>
      <h1 id="acct-title">修改密码</h1>
    </div>
    <form id="acct-form" class="auth-form" autocomplete="off">
      <div class="auth-field">
        <span>当前用户组</span>
        <div class="acct-group-row">
          <span>账号所属用户组</span>
          <strong id="acct-group-name"><?= e((string)($curUser['group_name'] ?? '普通会员')) ?></strong>
        </div>
      </div>
      <div class="auth-field">
        <span>用户名</span>
        <div class="acct-name-box">
          <input type="text" id="acct-username" value="<?= e($curUser['username']) ?>" readonly aria-readonly="true">
          <button type="button" class="acct-name-btn" id="acct-name-open">修改</button>
        </div>
      </div>
      <label class="auth-field">
        <span>新密码</span>
        <input type="password" name="new_password" id="acct-new-pass" maxlength="64" autocomplete="new-password" placeholder="请输入新密码（至少 6 位）" required>
      </label>
      <label class="auth-field">
        <span>确认新密码</span>
        <input type="password" name="confirm_password" id="acct-confirm-pass" maxlength="64" autocomplete="new-password" placeholder="请再次输入新密码" required>
      </label>
      <div class="acct-msg" id="acct-msg" hidden></div>
      <button class="btn btn-primary btn-lg btn-block" type="submit" id="acct-save">保存修改</button>
    </form>
  </div>
</div>

<div class="play-login-mask acct-name-mask" id="acct-name-modal" role="dialog" aria-modal="true" aria-labelledby="acct-name-title" hidden>
  <div class="play-login-card acct-name-card">
    <button type="button" class="play-login-close" id="acct-name-close" aria-label="关闭修改用户名弹窗">×</button>
    <div class="auth-head">
      <span class="auth-badge">修改用户名</span>
      <h1 id="acct-name-title">修改登录用户名</h1>
    </div>
    <form id="acct-name-form" class="auth-form" autocomplete="off">
      <label class="auth-field">
        <span>新用户名</span>
        <input type="text" name="username" id="acct-name-input" maxlength="10" autocomplete="username" placeholder="3~10 位，中文/字母/数字/_-" required>
      </label>
      <div class="acct-msg" id="acct-name-msg" hidden></div>
      <button class="btn btn-primary btn-lg btn-block" type="submit" id="acct-name-save">确认修改</button>
    </form>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('acct-modal');
  if (!modal) return;
  var openBtn = document.getElementById('user-account-trigger');
  var closeBtn = document.getElementById('acct-close');
  var form = document.getElementById('acct-form');
  var msgBox = document.getElementById('acct-msg');
  var saveBtn = document.getElementById('acct-save');
  var userField = document.getElementById('acct-username');
  var passInput = document.getElementById('acct-new-pass');
  var nameOpen = document.getElementById('acct-name-open');
  var nameModal = document.getElementById('acct-name-modal');
  var nameClose = document.getElementById('acct-name-close');
  var nameForm = document.getElementById('acct-name-form');
  var nameInput = document.getElementById('acct-name-input');
  var nameMsg = document.getElementById('acct-name-msg');
  var nameSave = document.getElementById('acct-name-save');
  var lastFocus = null;

  function showMsg(box, text, ok) {
    if (!box) return;
    box.textContent = text;
    box.className = 'acct-msg ' + (ok ? 'is-ok' : 'is-err');
    box.hidden = false;
  }
  function hideMsg(box) {
    if (!box) return;
    box.hidden = true;
    box.textContent = '';
  }
  function showToast(text) {
    var main = document.querySelector('.site-main');
    if (!main) return;
    var wrap = document.createElement('div');
    wrap.className = 'container flash-wrap';
    var alert = document.createElement('div');
    alert.className = 'alert alert-ok';
    alert.textContent = text;
    wrap.appendChild(alert);
    main.insertBefore(wrap, main.firstChild);
    setTimeout(function () {
      alert.classList.add('is-hiding');
      setTimeout(function () { if (wrap.parentNode) wrap.parentNode.removeChild(wrap); }, 380);
    }, 3000);
  }
  function syncUserUi(username, avatar) {
    var box = document.querySelector('.user-box');
    var nameEl = box ? box.querySelector('.user-name') : null;
    var avEl = box ? box.querySelector('.user-avatar') : null;
    if (nameEl) nameEl.textContent = username;
    if (avEl) avEl.textContent = avatar || username.slice(0, 1);
    if (box) box.title = box.title.replace(/·.*$/, '· ' + username);
    if (userField) userField.value = username;
  }

  var openModal = function () {
    lastFocus = document.activeElement;
    form.reset();
    var nameEl = document.querySelector('.user-box .user-name');
    if (userField) userField.value = nameEl ? nameEl.textContent.trim() : userField.value;
    hideMsg(msgBox);
    hideMsg(nameMsg);
    modal.hidden = false;
    document.documentElement.classList.add('play-modal-open');
    document.body.classList.add('play-modal-open');
    setTimeout(function () { try { if (passInput) passInput.focus(); } catch (e) {} }, 60);
  };
  var closeModal = function () {
    modal.hidden = true;
    document.documentElement.classList.remove('play-modal-open');
    document.body.classList.remove('play-modal-open');
    if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
  };
  var openNameModal = function () {
    hideMsg(nameMsg);
    nameForm.reset();
    nameInput.value = userField ? userField.value : '';
    nameModal.hidden = false;
    setTimeout(function () { try { nameInput.focus(); nameInput.select(); } catch (e) {} }, 60);
  };
  var closeNameModal = function () {
    nameModal.hidden = true;
  };

  if (openBtn) openBtn.addEventListener('click', openModal);
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  if (nameOpen) nameOpen.addEventListener('click', openNameModal);
  if (nameClose) nameClose.addEventListener('click', closeNameModal);
  nameModal.addEventListener('click', function (e) { if (e.target === nameModal) closeNameModal(); });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (!nameModal.hidden) { closeNameModal(); return; }
    if (!modal.hidden) closeModal();
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (saveBtn.disabled) return;
    hideMsg(msgBox);
    saveBtn.disabled = true;
    var oldLabel = saveBtn.textContent;
    saveBtn.textContent = '保存中…';
    var fd = new FormData(form);
    if (userField) fd.set('username', userField.value);
    fetch('/index.php?p=account', {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || '', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (j) {
      saveBtn.disabled = false;
      saveBtn.textContent = oldLabel;
      if (!j || !j.ok) {
        showMsg(msgBox, (j && j.error) ? j.error : '保存失败，请稍后重试', false);
        return;
      }
      syncUserUi(j.username, j.avatar);
      if (userField) userField.value = j.username;
      passInput.value = '';
      var cf = document.getElementById('acct-confirm-pass');
      if (cf) cf.value = '';
      showMsg(msgBox, j.msg, true);
      showToast(j.msg);
      setTimeout(closeModal, 900);
    }).catch(function () {
      saveBtn.disabled = false;
      saveBtn.textContent = oldLabel;
      showMsg(msgBox, '网络异常，请稍后重试', false);
    });
  });

  nameForm.addEventListener('submit', function (e) {
    e.preventDefault();
    if (nameSave.disabled) return;
    var newName = (nameInput.value || '').trim();
    if (!newName) {
      showMsg(nameMsg, '请输入新用户名', false);
      return;
    }
    hideMsg(nameMsg);
    nameSave.disabled = true;
    var oldLabel = nameSave.textContent;
    nameSave.textContent = '保存中…';
    var fd = new URLSearchParams();
    fd.append('username', newName);
    fetch('/index.php?p=account', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: fd.toString()
    }).then(function (r) { return r.json(); }).then(function (j) {
      nameSave.disabled = false;
      nameSave.textContent = oldLabel;
      if (!j || !j.ok) {
        showMsg(nameMsg, (j && j.error) ? j.error : '修改失败，请稍后重试', false);
        return;
      }
      syncUserUi(j.username, j.avatar);
      showMsg(msgBox, j.msg, true);
      showToast(j.msg);
      closeNameModal();
    }).catch(function () {
      nameSave.disabled = false;
      nameSave.textContent = oldLabel;
      showMsg(nameMsg, '网络异常，请稍后重试', false);
    });
  });
})();
</script>
<?php endif; ?>
<?php if ($curUser): ?>
<div class="play-login-mask" id="ph-modal" role="dialog" aria-modal="true" aria-labelledby="ph-title" hidden>
  <div class="play-login-card ph-card">
    <button type="button" class="play-login-close" id="ph-close" aria-label="关闭播放记录">×</button>
    <div class="auth-head">
      <span class="auth-badge">播放记录</span>
      <h1 id="ph-title">我的播放历史</h1>
      <p>记录每部影片最近观看的线路、集数与播放进度；点「继续观看」自动选择线路并跳到上次记忆的进度。</p>
    </div>
    <div class="ph-body" id="ph-body"></div>
  </div>
</div>
<div class="ph-confirm-mask" id="ph-confirm" role="alertdialog" aria-modal="true" aria-labelledby="ph-confirm-text" hidden>
  <div class="ph-confirm-card">
    <div class="ph-confirm-icon">!</div>
    <p class="ph-confirm-text" id="ph-confirm-text"></p>
    <div class="ph-confirm-ops">
      <button type="button" class="ph-confirm-cancel" id="ph-confirm-cancel">取消</button>
      <button type="button" class="ph-confirm-ok" id="ph-confirm-ok">删除</button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('ph-modal');
  if (!modal) return;
  var openBtn = document.getElementById('user-history-trigger');
  var closeBtn = document.getElementById('ph-close');
  var body = document.getElementById('ph-body');
  var confirmMask = document.getElementById('ph-confirm');
  var confirmText = document.getElementById('ph-confirm-text');
  var confirmOk = document.getElementById('ph-confirm-ok');
  var confirmCancel = document.getElementById('ph-confirm-cancel');
  var lastFocus = null;
  var confirmResolve = null;
  var toastTimer = null;

  function toastMsg(text) {
    var el = document.querySelector('.ph-toast');
    if (!el) { el = document.createElement('div'); el.className = 'ph-toast'; document.body.appendChild(el); }
    el.textContent = text;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 2200);
  }
  function askConfirm(text, okLabel) {
    return new Promise(function (resolve) {
      confirmText.textContent = text;
      confirmOk.textContent = okLabel || '删除';
      confirmMask.hidden = false;
      confirmResolve = resolve;
      setTimeout(function () { try { confirmCancel.focus(); } catch (e) {} }, 30);
    });
  }
  function finishConfirm(yes) {
    confirmMask.hidden = true;
    if (confirmResolve) { var r = confirmResolve; confirmResolve = null; r(!!yes); }
  }
  confirmOk.addEventListener('click', function () { finishConfirm(true); });
  confirmCancel.addEventListener('click', function () { finishConfirm(false); });
  confirmMask.addEventListener('click', function (e) { if (e.target === confirmMask) finishConfirm(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !confirmMask.hidden) { e.stopPropagation(); finishConfirm(false); }
  }, true);

  function postDelete(payload) {
    var fd = new URLSearchParams();
    Object.keys(payload || {}).forEach(function (k) { fd.append(k, payload[k]); });
    return fetch('/index.php?p=history_delete', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: fd.toString()
    }).then(function (r) { return r.json(); });
  }

  function showMsg(text) {
    body.textContent = '';
    var el = document.createElement('div');
    el.className = 'ph-empty';
    el.textContent = text;
    body.appendChild(el);
  }
  function loadList() {
    showMsg('加载中…');
    fetch('/index.php?p=history', {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok) { showMsg((j && j.error) || '加载失败'); return; }
      if (!j.list || !j.list.length) { showMsg('还没有播放记录，去挑一部影片开始观看吧'); return; }
      body.textContent = '';
      var wrap = document.createElement('div');
      wrap.className = 'ph-list';
      j.list.forEach(function (it) {
        var item = document.createElement('div');
        item.className = 'ph-item';
        var cover = document.createElement('a');
        cover.className = 'ph-cover';
        cover.href = it.continue_url;
        if (it.pic) {
          var img = document.createElement('img');
          img.src = it.pic; img.alt = ''; img.loading = 'lazy';
          img.setAttribute('referrerpolicy', 'no-referrer');
          cover.appendChild(img);
        } else { cover.textContent = '无封面'; }
        item.appendChild(cover);
        var info = document.createElement('div');
        info.className = 'ph-info';
        var name = document.createElement('a');
        name.className = 'ph-name';
        name.href = it.continue_url;
        name.textContent = it.name;
        info.appendChild(name);
        var meta = document.createElement('div');
        meta.className = 'ph-meta';
        var addChip = function (txt) {
          if (!txt) return;
          var sp = document.createElement('span');
          sp.className = 'ph-chip';
          sp.textContent = txt;
          meta.appendChild(sp);
        };
        addChip(it.ep_name || '');
        addChip(it.line_name ? '线路：' + it.line_name : '');
        addChip(it.updated_text || '');
        info.appendChild(meta);
        var prog = document.createElement('div');
        prog.className = 'ph-prog';
        var bar = document.createElement('div');
        bar.className = 'ph-prog-bar';
        var fill = document.createElement('i');
        fill.style.width = (Math.max(0, Math.min(100, parseInt(it.percent, 10) || 0))) + '%';
        bar.appendChild(fill);
        prog.appendChild(bar);
        var ptxt = document.createElement('span');
        ptxt.className = 'ph-prog-text';
        ptxt.textContent = it.progress_text || '';
        prog.appendChild(ptxt);
        info.appendChild(prog);
        item.appendChild(info);
        var ops = document.createElement('div');
        ops.className = 'ph-ops';
        var go = document.createElement('button');
        go.type = 'button';
        go.className = 'ph-go';
        go.textContent = (parseInt(it.progress, 10) > 0) ? '继续观看' : '开始观看';
        go.addEventListener('click', function () { window.location.href = it.continue_url; });
        ops.appendChild(go);
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'ph-del';
        del.textContent = '删除';
        del.addEventListener('click', function () {
          askConfirm('确定删除「' + it.name + '」的播放记录吗？', '删除').then(function (yes) {
            if (!yes) return;
            postDelete({ video_id: it.video_id }).then(function (r) {
              if (!r || !r.ok) { toastMsg((r && r.error) || '删除失败'); return; }
              item.parentNode.removeChild(item);
              if (!wrap.querySelector('.ph-item')) { showMsg('还没有播放记录，去挑一部影片开始观看吧'); }
              toastMsg('已删除该条播放记录');
            }).catch(function () { toastMsg('网络异常，删除失败'); });
          });
        });
        ops.appendChild(del);
        item.appendChild(ops);
        wrap.appendChild(item);
      });
      body.appendChild(wrap);
    }).catch(function () { showMsg('网络异常，加载失败'); });
  }
  function open() {
    lastFocus = document.activeElement;
    modal.hidden = false;
    document.documentElement.classList.add('play-modal-open');
    document.body.classList.add('play-modal-open');
    loadList();
  }
  function close() {
    modal.hidden = true;
    document.documentElement.classList.remove('play-modal-open');
    document.body.classList.remove('play-modal-open');
    if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
  }
  if (openBtn) openBtn.addEventListener('click', open);
  if (closeBtn) closeBtn.addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });
})();
</script>
<?php endif; ?>
<main class="site-main">
<?php if ($msg = flash_render()): ?>
  <div class="container flash-wrap"><?= $msg ?></div>
  <script>
  /* 前台提示消息 3 秒后自动消失 */
  setTimeout(function () {
    document.querySelectorAll('.flash-wrap .alert').forEach(function (el) {
      el.classList.add('is-hiding');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 380);
    });
  }, 3000);
  </script>
<?php endif; ?>
