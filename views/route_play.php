<?php
/** 播放页 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$id = input_int('id');
$v = $id > 0 ? find_video($id) : null;
if (!$v || (int)$v['status'] !== 1) {
    http_response_code(404);
    include __DIR__ . '/notfound.php';
    return;
}

// 未登录访客：若游客用户组允许观看该影片分类则直接播放；否则不跳转离开，在当前播放页弹出登录弹窗
if (!current_user() && !guest_can_watch_category((int)$v['category_id'])) {
    $gateParams = ['id' => $id];
    $gateFrom = input_str('from');
    if ($gateFrom !== '') {
        $gateParams['from'] = $gateFrom;
    }
    $gateEp = input_int('ep', 0);
    if ($gateEp > 0) {
        $gateParams['ep'] = $gateEp;
    }
    $gateSelfUrl = front_url('play', $gateParams);
    $gateError = '';
    $gateUsername = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'play_login') {
        $gateUsername = trim((string)($_POST['username'] ?? ''));
        if (!csrf_check()) {
            $gateError = '页面已过期，请刷新后重试';
        } else {
            $wait = login_throttle_blocked_for('user', $gateUsername);
            if ($wait > 0) {
                $gateError = '尝试次数过多，请 ' . max(1, (int)ceil($wait / 60)) . ' 分钟后再试';
            } else {
                $gateRes = user_authenticate($gateUsername, (string)($_POST['password'] ?? ''));
                if (!empty($gateRes['ok'])) {
                    $gateUser = $gateRes['user'];
                    login_throttle_clear('user', $gateUsername);
                    user_login_session($gateUser);
                    flash('ok', '登录成功，欢迎回来 ' . $gateUser['username']);
                    redirect($gateSelfUrl);
                }
                login_throttle_fail('user', $gateUsername);
                $gateError = (string)($gateRes['error'] ?? '登录失败，请重试');
            }
        }
    }
    $pageTitle = '登录后观看 - ' . $v['name'] . ' - ' . $siteName;
    $navActive = '';
    include __DIR__ . '/header.php';
    ?>
    <div class="container play-gate-wrap">
      <div class="play-gate-card">
        <div class="play-gate-cover">
          <?php if ((string)$v['pic'] !== ''): ?><img src="<?= e(poster_url((string)$v['pic'])) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
        </div>
        <div class="play-gate-info">
          <span class="auth-badge">登录后观看</span>
          <h1><?= e($v['name']) ?></h1>
          <p>该影片需要登录后才能播放，登录成功后将自动停留在当前播放页面并开始播放。</p>
          <div class="play-gate-actions">
            <button type="button" class="btn btn-primary btn-lg" onclick="document.getElementById('play-login-modal').hidden=false;document.documentElement.classList.add('play-modal-open');document.body.classList.add('play-modal-open');var i=document.querySelector('#play-login-modal input[name=username]');if(i)setTimeout(function(){i.focus();},50);">立即登录</button>
            <a class="btn btn-ghost" href="<?= e(front_url('detail', ['id' => $id])) ?>">返回详情页</a>
          </div>
        </div>
      </div>
    </div>
    <div class="play-login-mask" id="play-login-modal" role="dialog" aria-modal="true" aria-labelledby="play-login-title">
      <div class="play-login-card">
        <button type="button" class="play-login-close" id="play-login-close" aria-label="关闭登录弹窗">×</button>
        <div class="auth-head">
          <span class="auth-badge">会员登录</span>
          <h1 id="play-login-title">请先登录</h1>
          <p>观看《<?= e($v['name']) ?>》需要登录账号，登录后自动停留在当前播放页。</p>
        </div>
        <?php if ($gateError !== ''): ?><div class="alert alert-err"><?= e($gateError) ?></div><?php endif; ?>
        <form method="post" action="<?= e($gateSelfUrl) ?>" class="auth-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="play_login">
          <label class="auth-field">
            <span>用户名</span>
            <input type="text" name="username" value="<?= e($gateUsername) ?>" maxlength="10" autocomplete="username" placeholder="请输入用户名" required autofocus>
          </label>
          <label class="auth-field">
            <span>密码</span>
            <input type="password" name="password" maxlength="64" autocomplete="current-password" placeholder="请输入密码" required>
          </label>
          <button class="btn btn-primary btn-lg btn-block" type="submit">登录并继续观看</button>
        </form>
        <p class="auth-foot">还没有账号？<a href="<?= e(front_url('register', ['redirect' => $gateSelfUrl])) ?>">立即注册</a>（注册需填写邀请码）</p>
      </div>
    </div>
    <script>
    (function () {
      /* 未登录进入播放页默认弹出登录弹窗；关闭后可查看页面信息，点击「立即登录」可再次打开 */
      document.documentElement.classList.add('play-modal-open');
      document.body.classList.add('play-modal-open');
      var modal = document.getElementById('play-login-modal');
      var closeBtn = document.getElementById('play-login-close');
      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          modal.hidden = true;
          document.documentElement.classList.remove('play-modal-open');
          document.body.classList.remove('play-modal-open');
        });
      }
      var first = modal.querySelector('input[name="username"]');
      if (first) { setTimeout(function () { try { first.focus(); } catch (e) {} }, 80); }
    })();
    </script>
    <?php
    include __DIR__ . '/footer.php';
    return;
}

if (!user_can_view_category((int)$v['category_id'])) {
    http_response_code(403);
    $denyTitle = '无权观看该影片';
    $denyMsg = '该影片属于「' . category_name((int)$v['category_id']) . '」分类，当前账号所属用户组无权观看该分类下的视频。';
    include __DIR__ . '/noaccess.php';
    return;
}
$lines = video_play_lines($v);
$activeLine = null;
$from = input_str('from');
if ($lines) {
    foreach ($lines as $l) {
        if ($l['code'] === $from) {
            $activeLine = $l;
            break;
        }
    }
    if (!$activeLine) {
        $activeLine = $lines[0];
    }
}
$episodes = $activeLine['episodes'] ?? [];
$ep = input_int('ep', 0);
if ($ep < 0) {
    $ep = 0;
}
if ($episodes && $ep >= count($episodes)) {
    $ep = count($episodes) - 1;
}
$curEp = $episodes[$ep] ?? null;
$epCount = count($episodes);
$nextEpIndex = ($curEp && $ep < $epCount - 1) ? $ep + 1 : -1;
$nextEp = $nextEpIndex >= 0 ? $episodes[$nextEpIndex] : null;
// 从播放记录「继续观看」进入时的记忆进度（秒），由播放器起播后自动跳到该位置
$resumeT = max(0, input_int('t', 0));
$nextUrl = $nextEp ? front_url('play', ['id' => $id, 'from' => $activeLine['code'], 'ep' => $nextEpIndex]) : '';

// 记录登录用户的播放历史（同一影片只保留最近一次：更新线路 / 集数 / 时间）
if (($hUser = current_user()) && $activeLine && $curEp) {
    user_history_record((int)$hUser['id'], $id, (string)$activeLine['code'], $ep, (string)$curEp['name']);
}

// 线路失败自动切换：当前线路播放失败时，5 秒后切到下一个可用线路（同一集）
$lineCount = count($lines);
$lineIndex = 0;
if ($activeLine) {
    foreach ($lines as $li => $l) {
        if ($l['code'] === $activeLine['code']) {
            $lineIndex = $li;
            break;
        }
    }
}
$failNextLine = ($activeLine && $lineCount > 1) ? $lines[($lineIndex + 1) % $lineCount] : null;
$failNextUrl = '';
$failNextName = '';
if ($failNextLine) {
    $nextLineEp = $ep;
    if (!isset($failNextLine['episodes'][$nextLineEp])) {
        $nextLineEp = 0;
    }
    $failNextUrl = front_url('play', ['id' => $id, 'from' => $failNextLine['code'], 'ep' => $nextLineEp]);
    $failNextName = $failNextLine['name'];
}

$pdo = db();
$pdo->prepare('UPDATE videos SET hits = hits + 1 WHERE id = ?')->execute([$id]);

$catId = (int)$v['category_id'];
$st = $pdo->prepare('SELECT * FROM videos WHERE status = 1 AND category_id = ? AND id <> ?' . user_cat_sql() . ' ORDER BY hits DESC LIMIT 8');
$st->execute([$catId, $id]);
$related = $st->fetchAll();

$pageTitle = ($curEp ? $curEp['name'] . ' - ' : '') . $v['name'] . ' - ' . $siteName . '在线播放';
$navActive = 'cat';
include __DIR__ . '/header.php';
?>
<div class="container">
  <nav class="breadcrumb" aria-label="面包屑">
    <a href="/">首页</a><span>/</span>
    <a href="<?= e(front_url('category', ['id' => $catId])) ?>"><?= e(category_name($catId)) ?></a><span>/</span>
    <a href="<?= e(front_url('detail', ['id' => $id])) ?>"><?= e($v['name']) ?></a><span>/</span>
    <em>在线播放</em>
  </nav>

  <?php if (!$activeLine || !$curEp): ?>
    <div class="empty-state">
      <p>该影片暂时没有可用的播放地址。</p>
      <p><a class="btn btn-primary" href="<?= e(front_url('detail', ['id' => $id])) ?>">返回详情页</a></p>
    </div>
  <?php else: ?>
  <div class="play-layout">
    <div class="play-main">
      <div class="play-stage">
        <div class="player-box" id="player" data-src="<?= e($curEp['url']) ?>" data-from="<?= e($activeLine['code']) ?>" data-title="<?= e($v['name'] . ' ' . $curEp['name']) ?>" data-poster="<?= e(poster_url($v['pic'])) ?>" data-epid="<?= $ep ?>" data-epcount="<?= $epCount ?>" data-epname="<?= e($curEp['name']) ?>" data-next-url="<?= e($nextUrl) ?>" data-next-name="<?= e($nextEp['name'] ?? '') ?>" data-next-ep="<?= $nextEpIndex ?>" data-video-name="<?= e($v['name']) ?>" data-line-count="<?= $lineCount ?>" data-line-name="<?= e($activeLine['name']) ?>" data-line-index="<?= $lineIndex ?>" data-fail-next-url="<?= e($failNextUrl) ?>" data-fail-next-name="<?= e($failNextName) ?>" data-video-id="<?= (int)$id ?>" data-start="<?= (int)$resumeT ?>" data-progress-url="/index.php?p=history_progress" data-danmaku-url="/index.php?p=danmaku" data-danmaku-default="<?= danmaku_config()['default_on'] ? '1' : '0' ?>">
          <video id="video" controls playsinline webkit-playsinline x-webkit-airplay="allow" preload="metadata" poster="<?= e(poster_url($v['pic'])) ?>"></video>
          <?php if (danmaku_enabled()): ?>
          <div class="danmaku-layer" id="danmaku-layer" aria-hidden="true"></div>
          <button type="button" class="danmaku-toggle" id="danmaku-toggle" aria-pressed="true" title="开关弹幕">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 0 1 8-8h2a8 8 0 0 1 8 8z"/><path d="M8 11h8M8 15h5"/></svg>
            <span>弹幕</span>
          </button>
          <?php endif; ?>
          <div class="player-tip" id="player-tip" hidden></div>
          <div class="player-loading" id="player-loading"><span></span>正在加载播放器…</div>
          <div class="autonext" id="autonext" hidden>
            <div class="autonext-card">
              <p class="autonext-label" id="autonext-label">即将自动播放下一集</p>
              <p class="autonext-name" id="autonext-name"></p>
              <div class="autonext-actions">
                <button type="button" class="btn btn-accent btn-sm" id="autonext-play">立即播放</button>
                <button type="button" class="btn btn-ghost btn-sm" id="autonext-cancel">取消</button>
              </div>
              <p class="autonext-count" id="autonext-count"></p>
            </div>
          </div>
          <div class="autonext playfail" id="playfail" hidden>
            <div class="autonext-card">
              <p class="autonext-label" id="playfail-label">视频加载失败</p>
              <p class="autonext-name" id="playfail-name"></p>
              <div class="autonext-actions">
                <button type="button" class="btn btn-accent btn-sm" id="playfail-switch">立即切换线路</button>
                <button type="button" class="btn btn-ghost btn-sm" id="playfail-cancel">取消</button>
              </div>
              <p class="autonext-count" id="playfail-count"></p>
            </div>
          </div>
        </div>
      </div>
      <?php $playNoticeList = play_notices(); if ($playNoticeList): ?>
      <div class="play-notice" role="status" aria-label="播放页公告">
        <span class="play-notice-badge">
          <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l4 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15 8a5 5 0 0 1 0 8"/><path d="M18 5a9 9 0 0 1 0 14"/></svg>
          公告
        </span>
        <div class="play-notice-viewport" id="play-notice-viewport">
          <div class="play-notice-track" id="play-notice-track">
            <span class="play-notice-content" id="play-notice-content">
              <?php foreach ($playNoticeList as $pi => $pn): ?><span class="play-notice-text"><?= e($pn) ?></span><?php if ($pi < count($playNoticeList) - 1): ?><span class="play-notice-sep">·</span><?php endif; ?><?php endforeach; ?>
            </span>
          </div>
        </div>
      </div>
      <script>
      (function () {
        var vp = document.getElementById('play-notice-viewport');
        if (!vp) return;
        var track = document.getElementById('play-notice-track');
        var content = document.getElementById('play-notice-content');
        if (!track || !content) return;
        function setup() {
          vp.classList.remove('is-marquee');
          var dup = track.querySelector('.play-notice-content.dup');
          if (dup) dup.parentNode.removeChild(dup);
          track.style.removeProperty('--play-notice-shift');
          track.style.removeProperty('--play-notice-duration');
          var overflow = content.scrollWidth - vp.clientWidth;
          if (overflow > 0) {
            var clone = content.cloneNode(true);
            clone.removeAttribute('id');
            clone.classList.add('dup');
            clone.setAttribute('aria-hidden', 'true');
            track.appendChild(clone);
            var shift = content.scrollWidth + 40;
            track.style.setProperty('--play-notice-shift', shift + 'px');
            track.style.setProperty('--play-notice-duration', Math.max(8, Math.round(shift / 45)) + 's');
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
      <div class="play-titlebar">
        <div>
          <h1><?= e($v['name']) ?> <small><?= e($curEp['name']) ?></small></h1>
          <div class="play-submeta">
            <span><?= e(category_name($catId)) ?></span>
            <?php if ($v['year'] !== ''): ?><span><?= e($v['year']) ?></span><?php endif; ?>
            <?php if ($v['area'] !== ''): ?><span><?= e($v['area']) ?></span><?php endif; ?>
            <?php if ($v['remarks'] !== ''): ?><span class="hl"><?= e($v['remarks']) ?></span><?php endif; ?>
            <span class="mono">来源线路：<?= e($activeLine['name']) ?></span>
          </div>
        </div>
        <div class="play-nav">
          <?php if (danmaku_enabled()): ?>
          <button type="button" class="btn btn-ghost dm-toolbar-btn" id="danmaku-toolbar-btn" aria-pressed="true" title="点击开启或关闭弹幕">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 0 1 8-8h2a8 8 0 0 1 8 8z"/><path d="M8 11h8M8 15h5"/></svg>
            <span>弹幕：开</span>
          </button>
          <?php endif; ?>
          <button type="button" class="btn btn-accent cast-btn" id="cast-open" aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 16.1A5 5 0 0 1 5.9 20"/><path d="M2 12.05A9 9 0 0 1 9.95 20"/><path d="M2 8V6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-6"/><path d="M2 20h.01"/></svg>
            投屏到电视
          </button>
          <?php if ($ep > 0): ?>
            <a class="btn btn-ghost" href="<?= e(front_url('play', ['id' => $id, 'from' => $activeLine['code'], 'ep' => $ep - 1])) ?>">上一集</a>
          <?php else: ?>
            <span class="btn btn-ghost disabled">上一集</span>
          <?php endif; ?>
          <?php if ($ep < count($episodes) - 1): ?>
            <a class="btn btn-primary" href="<?= e(front_url('play', ['id' => $id, 'from' => $activeLine['code'], 'ep' => $ep + 1])) ?>">下一集</a>
          <?php else: ?>
            <span class="btn btn-ghost disabled">已是最后一集</span>
          <?php endif; ?>
        </div>
      </div>

      <div class="panel ep-panel">
        <div class="panel-head">
          <h2>播放线路</h2>
          <span class="muted">共 <?= count($lines) ?> 条</span>
        </div>
        <div class="panel-body">
          <div class="line-tabs">
            <?php foreach ($lines as $l): ?>
              <a class="line-tab <?= $l['code'] === $activeLine['code'] ? 'active' : '' ?>" href="<?= e(front_url('play', ['id' => $id, 'from' => $l['code'], 'ep' => 0])) ?>"><?= e($l['name']) ?> <small><?= count($l['episodes']) ?>集</small></a>
            <?php endforeach; ?>
          </div>
          <div class="ep-grid ep-grid-lg">
            <?php foreach ($episodes as $ei => $e2): ?>
              <a class="ep <?= $ei === $ep ? 'active' : '' ?>" href="<?= e(front_url('play', ['id' => $id, 'from' => $activeLine['code'], 'ep' => $ei])) ?>"><?= e($e2['name']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head"><h2>影片信息</h2></div>
        <div class="panel-body">
          <dl class="detail-facts">
            <?php if ($v['director'] !== ''): ?><dt>导演</dt><dd><?= e($v['director']) ?></dd><?php endif; ?>
            <?php if ($v['actor'] !== ''): ?><dt>主演</dt><dd><?= e($v['actor']) ?></dd><?php endif; ?>
            <dt>状态</dt><dd><?= e($v['remarks'] ?: '未知') ?><?= $v['serial'] !== '' ? '（' . e($v['serial']) . '）' : '' ?></dd>
            <dt>更新时间</dt><dd><?= e(fmt_time((int)$v['time_update'])) ?></dd>
          </dl>
          <div class="desc-text"><?= nl2br(e($v['content'] !== '' ? $v['content'] : '暂无简介')) ?></div>
        </div>
      </div>
    </div>

    <aside class="play-side">
      <div class="panel side-panel">
        <div class="panel-head"><h2>选集</h2><span class="muted"><?= e($activeLine['name']) ?> · <?= count($episodes) ?> 集</span></div>
        <div class="side-ep-list" id="side-ep-list">
          <?php foreach ($episodes as $ei => $e2): ?>
            <a class="side-ep <?= $ei === $ep ? 'active' : '' ?>" href="<?= e(front_url('play', ['id' => $id, 'from' => $activeLine['code'], 'ep' => $ei])) ?>"><?= e($e2['name']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </aside>
  </div>

  <?php if ($related): ?>
  <section class="section">
    <div class="section-head"><h2><i class="dot"></i>猜你喜欢</h2></div>
    <div class="grid cards cards-4">
      <?php foreach (array_slice($related, 0, 8) as $r) echo video_card($r); ?>
    </div>
  </section>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php if ($activeLine && $curEp): ?>
<div class="cast-modal-mask" id="cast-modal" hidden>
  <div class="cast-modal" role="dialog" aria-modal="true" aria-labelledby="cast-title">
    <button type="button" class="cast-close" id="cast-close" aria-label="关闭">×</button>
    <div class="cast-head">
      <span class="cast-icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 16.1A5 5 0 0 1 5.9 20"/><path d="M2 12.05A9 9 0 0 1 9.95 20"/><path d="M2 8V6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-6"/><path d="M2 20h.01"/></svg></span>
      <div>
        <h3 id="cast-title">投屏到电视 / 其他设备</h3>
        <p class="cast-sub">让手机保持与电视连接同一 Wi-Fi，然后选择下面的方式</p>
      </div>
    </div>
    <div class="cast-options">
      <button type="button" class="cast-option" id="cast-remote-btn">
        <span class="cast-option-ico">📺</span>
        <span class="cast-option-text"><strong>系统设备投屏 <em class="cast-tag" id="cast-remote-tag">检测中</em></strong><small>调用手机系统的无线显示 / AirPlay / 投屏设备（Remote Playback）</small></span>
        <span class="cast-arrow">→</span>
      </button>
      <button type="button" class="cast-option" id="cast-chrome-btn">
        <span class="cast-option-ico">🔴</span>
        <span class="cast-option-text"><strong>Chromecast / Google Cast 设备</strong><small>投射到支持 Google Cast 的电视、盒子或投影仪</small></span>
        <span class="cast-arrow">→</span>
      </button>
      <button type="button" class="cast-option" id="cast-share-btn">
        <span class="cast-option-ico">📤</span>
        <span class="cast-option-text"><strong>分享到其他设备 / 应用</strong><small>调用系统分享，发送到电视端 App 或附近设备</small></span>
        <span class="cast-arrow">→</span>
      </button>
      <button type="button" class="cast-option" id="cast-copy-btn">
        <span class="cast-option-ico">🔗</span>
        <span class="cast-option-text"><strong>复制播放页面地址</strong><small>在电视端浏览器 / 投屏 App 中粘贴打开</small></span>
        <span class="cast-arrow">→</span>
      </button>
      <button type="button" class="cast-option" id="cast-copy-m3u8-btn">
        <span class="cast-option-ico">🎬</span>
        <span class="cast-option-text"><strong>复制视频流地址（m3u8）</strong><small>粘贴到电视播放器 / 投屏 App 的「网络串流」中直接播放</small></span>
        <span class="cast-arrow">→</span>
      </button>
    </div>
    <div class="cast-status" id="cast-status" hidden></div>
    <div class="cast-tips">
      <p><strong>没有出现设备按钮？</strong></p>
      <p>· iPhone：确保手机与电视同一 Wi-Fi，可点击播放器右下角 AirPlay 图标，或使用电视自带投屏 App。</p>
      <p>· 安卓：下拉系统控制中心，点击「投屏 / 无线显示 / Smart View」，再把本页面视频全屏播放。</p>
      <p>· 电视 / 盒子：用电视浏览器打开复制的播放地址，或把地址粘贴到支持网络播放的播放器。</p>
    </div>
  </div>
</div>
<script src="<?= asset('js/player.js') ?>"></script>
<?php if (danmaku_enabled()): ?><script src="<?= asset('js/danmaku.js') ?>"></script><?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
