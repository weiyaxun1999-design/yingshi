<?php
/** 搜索页 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$wd = input_str('wd');
$per = 24;
$page = max(1, input_int('page', 1));
$list = [];
$total = 0;
$pagecount = 0;
$searchTooShort = ($wd !== '' && mb_strlen($wd, 'UTF-8') < 2);
if ($wd !== '' && !$searchTooShort) {
    $pdo = db();
    $search = video_search_sql($wd);
    $catSql = user_cat_sql();
    $st = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE status = 1 AND ' . $search['sql'] . $catSql);
    $st->execute($search['params']);
    $total = (int)$st->fetchColumn();
    $pagecount = (int)ceil($total / $per);
    if ($page > $pagecount && $pagecount > 0) {
        $page = $pagecount;
    }
    $offset = ($page - 1) * $per;
    $st = $pdo->prepare("SELECT * FROM videos WHERE status = 1 AND " . $search['sql'] . $catSql . " ORDER BY CASE WHEN name = ? THEN 0 ELSE 1 END, time_update DESC LIMIT $per OFFSET $offset");
    $st->execute(array_merge($search['params'], [$wd]));
    $list = $st->fetchAll();
}
$pageTitle = ($wd !== '' ? '搜索：' . $wd . ' - ' : '搜索 - ') . $siteName;
$navActive = '';
include __DIR__ . '/header.php';
?>
<div class="container">
  <div class="search-hero">
    <h1>搜索影片</h1>
    <form class="search-big" action="/index.php" method="get">
      <input type="hidden" name="p" value="search">
      <input type="search" name="wd" value="<?= e($wd) ?>" placeholder="输入影片名称、演员或导演" maxlength="40" autofocus>
      <button class="btn btn-primary" type="submit">搜索</button>
    </form>
    <?php if ($wd !== '' && $searchTooShort): ?>
      <p class="muted">请输入至少 2 个字再搜索</p>
    <?php elseif ($wd !== ''): ?>
      <p class="muted">“<?= e($wd) ?>” 找到 <strong><?= $total ?></strong> 部影片</p>
    <?php endif; ?>
  </div>

  <?php if ($searchTooShort): ?>
    <div class="empty-state"><p class="muted">搜索关键词至少需要 2 个字，请补充后重试。</p></div>
  <?php elseif ($wd !== '' && $list): ?>
    <div class="grid cards cards-5">
      <?php foreach ($list as $v) echo video_card($v); ?>
    </div>
    <?= pagination_html($page, $pagecount, ['p' => 'search', 'wd' => $wd]) ?>
  <?php elseif ($wd !== ''): ?>
    <div class="empty-state">
      <p>没有找到与“<?= e($wd) ?>”相关的影片。</p>
      <p class="muted">换个关键词试试，或直接浏览分类。</p>
    </div>
  <?php else: ?>
    <div class="empty-state"><p class="muted">请输入关键词开始搜索。</p></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
