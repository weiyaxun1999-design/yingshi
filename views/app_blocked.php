<?php
/** 微信 / QQ / 支付宝内置浏览器访问拦截页 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$blockedAppName = $blockedApp ?? app_in_app_browser();
if ($blockedAppName === '') {
    $blockedAppName = '当前应用';
}
$blockedSiteName = setting('site_name', '影视大全');
$blockedHomeUrl = site_home_url();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>请在浏览器中打开 - <?= e($blockedSiteName) ?></title>
<link rel="icon" href="<?= e(site_logo()) ?>">
<link rel="shortcut icon" href="<?= e(site_logo()) ?>">
<link rel="apple-touch-icon" href="<?= e(site_logo()) ?>">
<style>
  * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
  html, body { margin: 0; padding: 0; min-height: 100%; }
  body { font-family: -apple-system, BlinkMacSystemFont, "PingFang SC", "Microsoft YaHei", "Segoe UI", sans-serif; background: linear-gradient(160deg, #f8fafc 0%, #eef4ff 55%, #f5f3ff 100%); color: #18181b; padding: 28px 16px; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
  .block-card { width: 100%; max-width: 420px; background: #fff; border: 1px solid #e4e4e7; border-radius: 24px; padding: 28px 22px 24px; box-shadow: 0 24px 60px rgba(24, 24, 27, .12); text-align: center; }
  .block-logo { width: 56px; height: 56px; border-radius: 16px; margin: 0 auto 14px; background: #f4f4f5; display: flex; align-items: center; justify-content: center; overflow: hidden; }
  .block-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .block-app { display: inline-block; padding: 4px 12px; border-radius: 999px; background: #fff7ed; color: #c2410c; font-size: 12px; font-weight: 600; margin-bottom: 12px; }
  h1 { font-size: 21px; line-height: 1.4; margin: 0 0 10px; font-weight: 700; letter-spacing: -.01em; }
  .block-desc { font-size: 14px; line-height: 1.8; color: #52525b; margin: 0 0 18px; }
  .block-url-box { display: flex; align-items: center; gap: 8px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 14px; padding: 10px 10px 10px 14px; margin-bottom: 16px; }
  .block-url { flex: 1; min-width: 0; text-align: left; font-size: 13px; font-weight: 600; color: #1d4ed8; word-break: break-all; line-height: 1.5; }
  .block-copy { flex-shrink: 0; border: 0; border-radius: 10px; background: #18181b; color: #fff; font-size: 12.5px; font-weight: 500; padding: 9px 14px; cursor: pointer; font-family: inherit; }
  .block-copy:active { transform: scale(.97); }
  .block-copy.done { background: #16a34a; }
  .block-tips { text-align: left; background: #f8fafc; border-radius: 14px; padding: 12px 14px; margin-top: 4px; }
  .block-tips strong { display: block; font-size: 12.5px; color: #3f3f46; margin-bottom: 6px; }
  .block-tips ol { margin: 0; padding-left: 18px; color: #52525b; font-size: 12.5px; line-height: 1.9; }
  .block-foot { font-size: 11.5px; color: #a1a1aa; margin-top: 14px; }
</style>
</head>
<body>
  <main class="block-card">
    <div class="block-logo"><img src="<?= e(site_logo()) ?>" alt="" onerror="this.style.display='none'"></div>
    <span class="block-app"><?= e($blockedAppName) ?> 内置浏览器</span>
    <h1>请在浏览器中打开</h1>
    <p class="block-desc">该站点不支持该应用直接打开，请通过浏览器访问以下网址：</p>
    <div class="block-url-box">
      <span class="block-url" id="block-url"><?= e($blockedHomeUrl) ?></span>
      <button type="button" class="block-copy" id="block-copy">复制网址</button>
    </div>
    <div class="block-tips">
      <strong>打开方法</strong>
      <ol>
        <li>点击右上角「···」菜单</li>
        <li>选择「在浏览器中打开」或「在默认浏览器中打开」</li>
        <li>在浏览器中粘贴网址即可正常访问</li>
      </ol>
    </div>
    <p class="block-foot"><?= e($blockedSiteName) ?> · 本站不支持在 <?= e($blockedAppName) ?> 内直接打开</p>
  </main>
  <script>
  (function () {
    var btn = document.getElementById('block-copy');
    var urlEl = document.getElementById('block-url');
    if (!btn || !urlEl) return;
    var url = urlEl.textContent.trim();
    var done = function () {
      var old = btn.textContent;
      btn.textContent = '已复制';
      btn.classList.add('done');
      setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, 1800);
    };
    btn.addEventListener('click', function () {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done, function () { fallback(); });
      } else { fallback(); }
    });
    function fallback() {
      try {
        var ta = document.createElement('textarea');
        ta.value = url;
        ta.setAttribute('readonly', 'readonly');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        ta.setSelectionRange(0, url.length);
        var ok = document.execCommand('copy');
        document.body.removeChild(ta);
        if (ok) done();
      } catch (e) {}
    }
  })();
  </script>
</body>
</html>
