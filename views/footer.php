<?php
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$siteName = setting('site_name', '影视大全');
$footerText = setting('footer_text', '');
$copyright = footer_copyright_text();
?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <div class="footer-brand">
      <img src="<?= e(site_logo()) ?>" alt="" width="26" height="26" style="object-fit:contain;border-radius:6px">
      <span><?= e($siteName) ?></span>
    </div>
    <p class="footer-note"><?= e($footerText !== '' ? $footerText : '本站所有内容均来源于互联网公开接口，仅供学习交流。') ?></p>
    <p class="footer-note footer-copy"><?= e($copyright) ?> <span class="footer-version"><?= e(app_version_label()) ?></span></p>
  </div>
</footer>
</body>
</html>
