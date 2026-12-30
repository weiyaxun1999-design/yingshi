<?php
/** 首页（Bento Grid 布局）：显示哪些模块与模块顺序由后台「页面布局」控制 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$pdo = db();
// 首页顶部三个图片推荐位：后台「页面布局 → 首页推荐位」设置，新推荐自动顶替旧推荐
$slots = [1 => null, 2 => null, 3 => null];
$catSql = user_cat_sql();
$slotRows = $pdo->query("SELECT * FROM videos WHERE status = 1 AND recommend IN (1, 2, 3)" . $catSql . " ORDER BY recommend ASC")->fetchAll();
foreach ($slotRows as $row) {
    $n = (int)$row['recommend'];
    if (array_key_exists($n, $slots) && $slots[$n] === null) {
        $slots[$n] = $row;
    }
}
// 未设置的推荐位用最新影片补齐：取最新 60 条再在 PHP 里优先选有封面的，避免 ORDER BY 表达式整表 filesort 拖慢首页
$fillerPool = $pdo->query("SELECT * FROM videos WHERE status = 1" . $catSql . " ORDER BY time_update DESC, id DESC LIMIT 60")->fetchAll();
usort($fillerPool, static function (array $a, array $b): int {
    $pa = ((string)$a['pic'] !== '') ? 0 : 1;
    $pb = ((string)$b['pic'] !== '') ? 0 : 1;
    if ($pa !== $pb) {
        return $pa <=> $pb;
    }
    $ta = (int)$a['time_update'];
    $tb = (int)$b['time_update'];
    return $ta === $tb ? ((int)$b['id'] <=> (int)$a['id']) : ($tb <=> $ta);
});
$fillers = array_slice($fillerPool, 0, 6);
$usedIds = [];
foreach ($slots as $r) {
    if ($r) {
        $usedIds[(int)$r['id']] = true;
    }
}
$fillIdx = 0;
foreach ([1, 2, 3] as $n) {
    if ($slots[$n] !== null) {
        continue;
    }
    while ($fillIdx < count($fillers) && isset($usedIds[(int)$fillers[$fillIdx]['id']])) {
        $fillIdx++;
    }
    if ($fillIdx < count($fillers)) {
        $slots[$n] = $fillers[$fillIdx];
        $usedIds[(int)$fillers[$fillIdx]['id']] = true;
        $fillIdx++;
    }
}
$featured = array_values(array_filter($slots));
$latest = $pdo->query("SELECT * FROM videos WHERE status = 1" . $catSql . " ORDER BY time_update DESC, id DESC LIMIT 10")->fetchAll();
$hot = $pdo->query("SELECT * FROM videos WHERE status = 1" . $catSql . " ORDER BY hits DESC, id DESC LIMIT 9")->fetchAll();
$videoTotal = (int)$pdo->query('SELECT COUNT(*) FROM videos WHERE status = 1' . $catSql)->fetchColumn();
$catTotal = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$todayStart = strtotime('today');
$st = $pdo->prepare('SELECT COUNT(*) FROM videos FORCE INDEX (idx_status_time) WHERE status = 1 AND time_update >= ?' . $catSql);
$st->execute([$todayStart]);
$todayUpdated = (int)$st->fetchColumn();

// 当前用户可见的顶级分类（首页分类模块只展示可见分类）
$visibleRootCats = [];
foreach (user_visible_categories() as $c) {
    if ((int)$c['parent_id'] === 0) {
        $visibleRootCats[(int)$c['id']] = $c;
    }
}
$homeLayout = home_layout_get();

$pageTitle = $siteName . ($siteSub !== '' ? ' - ' . $siteSub : '');
$navActive = 'home';
$hero = $slots[1] ?? null;
$tile2 = $slots[2] ?? null;
$tile3 = $slots[3] ?? null;
include __DIR__ . '/header.php';
?>
<div class="container">
<?php foreach ($homeLayout as $mod): ?>
  <?php if ((int)($mod['show'] ?? 1) !== 1) { continue; } ?>
  <?php if ($mod['type'] === 'hero'): ?>
  <?php if ($hero): ?>
  <section class="bento-grid bento-hero" aria-label="精选推荐">
    <a class="tile tile-anchor b2x2" href="<?= e(front_url('detail', ['id' => (int)$hero['id']])) ?>">
      <div class="tile-bg" style="background-image:url('<?= e(poster_url($hero['pic'])) ?>')"></div>
      <div class="tile-shade"></div>
      <div class="tile-content">
        <span class="tile-tag"><?= e(category_name((int)$hero['category_id'])) ?> · 编辑精选</span>
        <h1 class="tile-title-xl"><?= e($hero['name']) ?></h1>
        <div class="tile-meta">
          <?php if ($hero['year'] !== ''): ?><span><?= e($hero['year']) ?></span><?php endif; ?>
          <?php if ($hero['area'] !== ''): ?><span><?= e($hero['area']) ?></span><?php endif; ?>
          <?php if ($hero['remarks'] !== ''): ?><span class="hl"><?= e($hero['remarks']) ?></span><?php endif; ?>
          <?php if ((float)$hero['score'] > 0): ?><span>评分 <?= e(number_format((float)$hero['score'], 1)) ?></span><?php endif; ?>
        </div>
        <p class="tile-desc"><?= e(mb_substr((string)($hero['blurb'] ?: $hero['content']), 0, 90)) ?></p>
        <div class="tile-actions">
          <span class="btn btn-light">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M8 5v14l11-7z"/></svg> 立即播放
          </span>
          <span class="btn btn-anchor-ghost">查看详情</span>
        </div>
      </div>
    </a>

    <?php if ($tile2): ?>
    <a class="tile tile-wide b2x1" href="<?= e(front_url('detail', ['id' => (int)$tile2['id']])) ?>">
      <div class="tile-bg" style="background-image:url('<?= e(poster_url($tile2['pic'])) ?>')"></div>
      <div class="tile-shade"></div>
      <div class="tile-content tile-content-bottom">
        <span class="tile-tag"><?= e(category_name((int)$tile2['category_id'])) ?> · 最新上线</span>
        <h2 class="tile-title-lg"><?= e($tile2['name']) ?></h2>
        <div class="tile-meta">
          <?php if ($tile2['year'] !== ''): ?><span><?= e($tile2['year']) ?></span><?php endif; ?>
          <?php if ($tile2['remarks'] !== ''): ?><span class="hl"><?= e($tile2['remarks']) ?></span><?php endif; ?>
        </div>
      </div>
    </a>
    <?php endif; ?>

    <?php if ($tile3): ?>
    <a class="tile tile-small b1x1" href="<?= e(front_url('detail', ['id' => (int)$tile3['id']])) ?>">
      <div class="tile-bg" style="background-image:url('<?= e(poster_url($tile3['pic'])) ?>')"></div>
      <div class="tile-shade"></div>
      <div class="tile-content tile-content-bottom">
        <span class="tile-tag"><?= e(category_name((int)$tile3['category_id'])) ?></span>
        <h3 class="tile-title-md"><?= e($tile3['name']) ?></h3>
      </div>
    </a>
    <?php endif; ?>

    <div class="tile tile-data b1x1">
      <div class="data-sticker">每日更新</div>
      <div class="data-num"><?= number_format($videoTotal) ?></div>
      <div class="data-label">部影片在线观看</div>
      <div class="data-sub"><?= number_format($catTotal) ?> 个分类 · 今日更新 <?= number_format($todayUpdated) ?> 部</div>
    </div>
  </section>
  <?php endif; ?>

  <?php elseif ($mod['type'] === 'hot'): ?>
  <?php if ($hot): ?>
  <section class="section">
    <div class="section-head">
      <h2>热门推荐</h2>
      <span class="section-sub">按播放热度排序 · Bento 精选</span>
    </div>
    <div class="bento-grid bento-hot">
      <?php foreach ($hot as $i => $v): ?>
        <a class="tile tile-hot <?= $i === 0 ? 'tile-anchor b2x2' : 'b1x1' ?>" href="<?= e(front_url('detail', ['id' => (int)$v['id']])) ?>">
          <div class="tile-bg" style="background-image:url('<?= e(poster_url($v['pic'])) ?>')"></div>
          <div class="tile-shade"></div>
          <span class="rank-badge <?= $i < 3 ? 'top' : '' ?>"><?= $i + 1 ?></span>
          <div class="tile-content tile-content-bottom">
            <span class="tile-tag"><?= e(category_name((int)$v['category_id'])) ?><?= $v['year'] !== '' ? ' · ' . e($v['year']) : '' ?></span>
            <h3 class="<?= $i === 0 ? 'tile-title-xl' : 'tile-title-sm' ?>"><?= e($v['name']) ?></h3>
            <?php if ($i === 0): ?>
              <div class="tile-meta">
                <?php if ($v['remarks'] !== ''): ?><span class="hl"><?= e($v['remarks']) ?></span><?php endif; ?>
                <span><?= number_format((int)$v['hits']) ?> 次播放</span>
                <?php if ((float)$v['score'] > 0): ?><span>评分 <?= e(number_format((float)$v['score'], 1)) ?></span><?php endif; ?>
              </div>
              <p class="tile-desc"><?= e(mb_substr((string)($v['blurb'] ?: $v['content']), 0, 80)) ?></p>
            <?php endif; ?>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php elseif ($mod['type'] === 'latest'): ?>
  <section class="section">
    <div class="section-head">
      <h2>最近更新</h2>
    </div>
    <?php if ($latest): ?>
      <div class="grid cards cards-5">
        <?php foreach ($latest as $v) echo video_card($v); ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <p>暂时没有可观看的影片。</p>
        <p class="muted">当前用户组可访问的分类下暂无影片，或影片尚未采集入库。</p>
      </div>
    <?php endif; ?>
  </section>

  <?php elseif ($mod['type'] === 'category'): ?>
  <?php
    $cid = (int)($mod['id'] ?? 0);
    if (!isset($visibleRootCats[$cid])) {
        continue;
    }
    $cat = $visibleRootCats[$cid];
    $ids = user_filter_category_ids(category_with_children_ids($cid));
    if (!$ids) {
        continue;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM videos FORCE INDEX (idx_cat_status_time) WHERE status = 1 AND category_id IN ($ph) ORDER BY time_update DESC, id DESC LIMIT 5");
    $st->execute($ids);
    $list = $st->fetchAll();
    if (!$list) {
        continue;
    }
  ?>
    <section class="section">
      <div class="section-head">
        <h2><?= e($cat['name']) ?></h2>
        <a class="more" href="<?= e(front_url('category', ['id' => (int)$cat['id']])) ?>">更多 →</a>
      </div>
      <div class="grid cards cards-5">
        <?php foreach ($list as $v) echo video_card($v); ?>
      </div>
    </section>
  <?php endif; ?>
<?php endforeach; ?>
</div>
<?php
// 首页弹窗公告（后台「页面布局 → 首页弹窗公告」控制开关与内容，访问首页时弹出）
$popupEnabled = setting('home_popup_enable', '1') === '1';
$popupHtml = $popupEnabled ? sanitize_popup_html(setting('home_popup_content', '')) : '';
if ($popupHtml !== ''):
?>
<div class="home-popup-mask" id="home-popup" role="dialog" aria-modal="true" aria-labelledby="home-popup-title">
  <div class="home-popup-card">
    <div class="home-popup-head">
      <span class="home-popup-badge">公告</span>
      <h2 id="home-popup-title">站点公告</h2>
      <button type="button" class="home-popup-close" id="home-popup-close" aria-label="关闭公告">×</button>
    </div>
    <div class="home-popup-body"><?= $popupHtml ?></div>
    <div class="home-popup-foot">
      <button type="button" class="btn btn-primary home-popup-ok" id="home-popup-ok">我知道了</button>
    </div>
  </div>
</div>
<script>
(function () {
  var mask = document.getElementById('home-popup');
  if (!mask) return;
  var close = function () {
    mask.classList.add('is-closing');
    document.documentElement.classList.remove('home-popup-open');
    document.body.classList.remove('home-popup-open');
    setTimeout(function () { if (mask.parentNode) mask.parentNode.removeChild(mask); }, 220);
  };
  document.documentElement.classList.add('home-popup-open');
  document.body.classList.add('home-popup-open');
  var x = document.getElementById('home-popup-close');
  var ok = document.getElementById('home-popup-ok');
  if (x) x.addEventListener('click', close);
  if (ok) ok.addEventListener('click', close);
  mask.addEventListener('click', function (e) { if (e.target === mask) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.contains(mask)) close(); });
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
