<?php
/** 后台控制台 */
require __DIR__ . '/inc.php';

$pdo = db();
$stats = admin_stats_cached('dashboard', 120);
$videoTotal = (int)($stats['video_total'] ?? 0);
$videoPub = (int)($stats['video_pub'] ?? 0);
$catTotal = (int)($stats['cat_total'] ?? 0);
$srcTotal = (int)($stats['src_total'] ?? 0);
$srcOn = (int)($stats['src_on'] ?? 0);
$todayAdded = (int)($stats['today_added'] ?? 0);
$unbound = (int)($stats['unbound'] ?? 0);
$playSourcesCount = (int)($stats['play_sources'] ?? 0);

// 每个采集源最近一次采集记录（与采集源状态合并展示在同一行）
$latestLogs = [];
foreach ($pdo->query('SELECT l.* FROM collect_logs l INNER JOIN (SELECT source_id, MAX(id) AS mid FROM collect_logs GROUP BY source_id) t ON t.mid = l.id') as $r) {
    $latestLogs[(int)$r['source_id']] = $r;
}
$sources = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM source_categories c WHERE c.source_id = s.id) AS cat_count FROM sources s ORDER BY s.id DESC LIMIT 5')->fetchAll();
$sourceVideoCounts = admin_stats_cached('source_video_counts', 300);
foreach ($sources as &$srcRow) {
    $srcRow['video_count'] = (int)($sourceVideoCounts[(int)$srcRow['id']] ?? 0);
}
unset($srcRow);

admin_header('控制台', 'index.php');
?>
<div class="bento bento-dash">
  <section class="bento-tile anchor-tile b2x2 is-clickable">
    <a class="tile-cover" href="<?= e(admin_url('videos.php')) ?>" aria-label="进入视频库" title="进入视频库"></a>
    <div class="anchor-icon"><?= admin_icon('video') ?></div>
    <div class="tile-label">影片总量</div>
    <div class="tile-huge"><?= number_format($videoTotal) ?></div>
    <p class="anchor-desc">已发布 <?= number_format($videoPub) ?> 部 · 今日新增 <?= number_format($todayAdded) ?> 部</p>
    <div class="anchor-actions">
      <a class="btn btn-light" href="<?= e(admin_url('collect.php')) ?>">立即采集</a>
      <a class="btn btn-anchor-ghost" href="<?= e(admin_url('sources.php')) ?>">管理采集源</a>
    </div>
  </section>

  <a class="bento-tile stat-tile" href="<?= e(admin_url('categories.php')) ?>" title="进入分类管理">
    <div class="tile-icon blue"><?= admin_icon('category') ?></div>
    <div class="tile-label">视频分类</div>
    <div class="tile-num"><?= number_format($catTotal) ?></div>
    <div class="tile-foot">自动建分类已启用</div>
  </a>

  <a class="bento-tile stat-tile" href="<?= e(admin_url('sources.php')) ?>" title="进入采集源">
    <div class="tile-icon violet"><?= admin_icon('source') ?></div>
    <div class="tile-label">采集源</div>
    <div class="tile-num"><?= number_format($srcOn) ?><small>/<?= number_format($srcTotal) ?></small></div>
    <div class="tile-foot"><?= $unbound > 0 ? '有 ' . $unbound . ' 个分类待绑定' : '全部分类已绑定' ?></div>
  </a>

  <section class="bento-tile stat-tile gradient-tile">
    <div class="tile-label">今日新增 / 更新</div>
    <div class="tile-num"><?= number_format($todayAdded) ?></div>
    <div class="tile-foot"><?= $todayAdded > 0 ? '数据正在持续增长' : '还没有今日数据，去采集一批吧' ?></div>
  </section>

  <a class="bento-tile stat-tile" href="<?= e(admin_url('playsources.php')) ?>" title="进入播放器管理">
    <div class="tile-label">播放器</div>
    <div class="tile-num"><?= $playSourcesCount ?></div>
    <div class="tile-foot">未知播放器会自动登记</div>
  </a>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head">
    <h2>采集源状态 <span class="muted">含最近一次采集记录</span></h2>
    <div class="head-tools">
      <a class="link" href="<?= e(admin_url('logs.php')) ?>">全部日志</a>
      <a class="link" href="<?= e(admin_url('sources.php')) ?>">管理</a>
    </div>
  </div>
  <?php if ($sources): ?>
    <div class="source-mini-list">
      <?php foreach ($sources as $s): $lg = $latestLogs[(int)$s['id']] ?? null; ?>
        <div class="source-mini source-mini-merged">
          <div class="source-mini-avatar"><?= e(mb_substr($s['name'], 0, 1)) ?></div>
          <div class="source-mini-main">
            <strong><?= e($s['name']) ?></strong>
            <span class="muted"><?= (int)$s['cat_count'] ?> 个分类 · <?= (int)$s['video_count'] ?> 条映射</span>
          </div>
          <div class="source-mini-log">
            <?php if ($lg): ?>
              <span class="muted small">最近采集 第 <?= (int)$lg['page'] ?> 页</span>
              <span class="pill pill-green">+<?= (int)$lg['added'] ?></span>
              <span class="pill pill-blue">~<?= (int)$lg['updated'] ?></span>
              <span class="muted small">跳过 <?= (int)$lg['skipped'] ?> · <?= e(date('m-d H:i', (int)$lg['created_at'])) ?></span>
            <?php else: ?>
              <span class="muted small">暂无采集记录</span>
            <?php endif; ?>
          </div>
          <span class="muted small source-mini-ago"><?= (int)$s['last_collect_at'] > 0 ? e(time_ago((int)$s['last_collect_at'])) : '未采集' ?></span>
          <span class="pill source-mini-status <?= (int)$s['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$s['status'] === 1 ? '启用' : '停用' ?></span>
          <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= (int)$s['id'] ?>">采集</a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-box">
      <p>还没有采集源。</p>
      <p class="muted">支持苹果CMS v10 的 XML / JSON 采集接口，例如量子资源。</p>
      <a class="btn btn-primary btn-sm" href="<?= e(admin_url('sources.php')) ?>">添加第一个采集源</a>
    </div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
