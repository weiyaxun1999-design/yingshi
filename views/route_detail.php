<?php
/** 详情页 */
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
if (!user_can_view_category((int)$v['category_id'])) {
    http_response_code(403);
    $denyTitle = '无权观看该影片';
    $denyMsg = '该影片属于「' . category_name((int)$v['category_id']) . '」分类，当前账号所属用户组无权观看该分类下的视频。';
    include __DIR__ . '/noaccess.php';
    return;
}
$pdo = db();
$pdo->prepare('UPDATE videos SET hits = hits + 1, hits_day = hits_day + 1, hits_week = hits_week + 1, hits_month = hits_month + 1 WHERE id = ?')
    ->execute([$id]);
$v['hits'] = (int)$v['hits'] + 1;
$lines = video_play_lines($v);
$firstLine = $lines[0] ?? null;
$catId = (int)$v['category_id'];
$parentId = (int)(find_category($catId)['parent_id'] ?? 0);

$catSql = user_cat_sql();
$st = $pdo->prepare('SELECT * FROM videos WHERE status = 1 AND category_id = ? AND id <> ?' . $catSql . ' ORDER BY hits DESC, time_update DESC LIMIT 8');
$st->execute([$catId, $id]);
$related = $st->fetchAll();
if (count($related) < 8) {
    $st = $pdo->prepare('SELECT * FROM videos WHERE status = 1 AND id <> ?' . $catSql . ' ORDER BY time_update DESC LIMIT 8');
    $st->execute([$id]);
    $related = $st->fetchAll();
}

$pageTitle = $v['name'] . ($v['year'] ? '(' . $v['year'] . ')' : '') . ' - ' . $siteName;
include __DIR__ . '/header.php';
?>
<div class="container">
  <nav class="breadcrumb" aria-label="面包屑">
    <a href="/">首页</a><span>/</span>
    <a href="<?= e(front_url('category', ['id' => $catId])) ?>"><?= e(category_name($catId)) ?></a><span>/</span>
    <em><?= e($v['name']) ?></em>
  </nav>

  <section class="detail">
    <div class="detail-backdrop" style="--detail-bg:url('<?= e(poster_url($v['pic'])) ?>')"></div>
    <div class="detail-poster">
      <img src="<?= e(poster_url($v['pic'])) ?>" alt="<?= e($v['name']) ?>" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='<?= asset('img/poster.svg') ?>'">
    </div>
    <div class="detail-info">
      <h1><?= e($v['name']) ?><?php if ($v['sub'] !== ''): ?><small><?= e($v['sub']) ?></small><?php endif; ?></h1>
      <div class="detail-meta">
        <?php if ((float)$v['score'] > 0): ?><span class="score">评分 <?= e(number_format((float)$v['score'], 1)) ?></span><?php endif; ?>
        <span><?= e(category_name($catId)) ?></span>
        <?php if ($v['year'] !== ''): ?><span><?= e($v['year']) ?></span><?php endif; ?>
        <?php if ($v['area'] !== ''): ?><span><?= e($v['area']) ?></span><?php endif; ?>
        <?php if ($v['lang'] !== ''): ?><span><?= e($v['lang']) ?></span><?php endif; ?>
        <?php if ($v['remarks'] !== ''): ?><span class="hl"><?= e($v['remarks']) ?></span><?php endif; ?>
        <span><?= (int)$v['hits'] ?> 次播放</span>
        <span>更新于 <?= e(fmt_time((int)$v['time_update'])) ?></span>
      </div>
      <dl class="detail-facts">
        <?php if ($v['director'] !== ''): ?><dt>导演</dt><dd><?= e($v['director']) ?></dd><?php endif; ?>
        <?php if ($v['actor'] !== ''): ?><dt>主演</dt><dd><?= e($v['actor']) ?></dd><?php endif; ?>
        <?php if ($v['serial'] !== ''): ?><dt>连载</dt><dd><?= e($v['serial']) ?></dd><?php endif; ?>
        <dt>线路</dt><dd><?= $lines ? e(implode(' / ', array_map(static fn($l) => $l['name'], $lines))) : '暂无播放源' ?></dd>
      </dl>
      <div class="detail-actions">
        <?php if ($firstLine): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(front_url('play', ['id' => $id, 'from' => $firstLine['code'], 'ep' => 0])) ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M8 5v14l11-7z"/></svg> 立即播放
          </a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-lg" href="<?= e(front_url('search', ['wd' => $v['name']])) ?>">搜索相关</a>
      </div>
      <div class="detail-desc">
        <div class="detail-desc-title">剧情简介</div>
        <div class="desc-text"><?= nl2br(e($v['content'] !== '' ? $v['content'] : '暂无简介')) ?></div>
      </div>
    </div>
  </section>

  <?php if ($lines): ?>
  <section class="panel ep-panel" id="episodes">
    <div class="panel-head">
      <h2>选集播放</h2>
      <span class="muted">共 <?= count($lines) ?> 条线路</span>
    </div>
    <div class="panel-body">
      <?php foreach ($lines as $li => $line): ?>
        <div class="line-block">
          <div class="line-title"><span class="line-badge"><?= e($line['name']) ?></span><span class="muted"><?= count($line['episodes']) ?> 集</span></div>
          <div class="ep-grid">
            <?php foreach (array_slice($line['episodes'], 0, 80) as $ei => $ep): ?>
              <a class="ep <?= ($li === 0 && $ei === 0) ? 'hot' : '' ?>" href="<?= e(front_url('play', ['id' => $id, 'from' => $line['code'], 'ep' => $ei])) ?>" title="<?= e($ep['name']) ?>"><?= e($ep['name']) ?></a>
            <?php endforeach; ?>
            <?php if (count($line['episodes']) > 80): ?>
              <a class="ep ep-more" href="<?= e(front_url('play', ['id' => $id, 'from' => $line['code'], 'ep' => 0])) ?>">还有 <?= count($line['episodes']) - 80 ?> 集，去播放页查看</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($related): ?>
  <section class="section">
    <div class="section-head"><h2><i class="dot"></i>相关推荐</h2></div>
    <div class="grid cards cards-4">
      <?php foreach (array_slice($related, 0, 8) as $r) echo video_card($r); ?>
    </div>
  </section>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
