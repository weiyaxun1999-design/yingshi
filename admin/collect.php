<?php
/** 采集中心 */
require __DIR__ . '/inc.php';
$pdo = db();

$sources = $pdo->query('SELECT * FROM sources ORDER BY id DESC')->fetchAll();
if (!$sources) {
    admin_header('采集中心', 'collect.php');
    echo '<div class="panel-card"><div class="empty-box"><p>还没有采集源。</p><p class="muted">添加采集源时系统会自动拉取远程分类并新建本地视频分类。</p><a class="btn btn-primary" href="' . e(admin_url('sources.php')) . '">去添加采集源</a></div></div>';
    admin_footer();
    exit;
}
$sourceId = input_int('source_id');
$source = $sourceId > 0 ? find_source($sourceId) : null;
if (!$source) {
    $source = $sources[0];
}
$sid = (int)$source['id'];

$st = $pdo->prepare('SELECT sc.*, c.name AS local_name FROM source_categories sc LEFT JOIN categories c ON c.id = sc.local_category_id WHERE sc.source_id = ? ORDER BY CAST(sc.remote_type_id AS UNSIGNED) ASC, sc.id ASC');
$st->execute([$sid]);
$binds = $st->fetchAll();
$boundN = 0;
$unboundN = 0;
foreach ($binds as &$b) {
    if ((int)$b['local_category_id'] > 0) {
        $boundN++;
        $b['rec'] = null;
    } else {
        $unboundN++;
        $b['rec'] = recommend_local_category((string)$b['remote_type_name']);
    }
}
unset($b);
$mapped = 0;
$st = $pdo->prepare('SELECT COUNT(*) FROM video_map WHERE source_id = ?');
$st->execute([$sid]);
$mapped = (int)$st->fetchColumn();
$allCats = all_categories();
$catsJson = json_encode(array_map(static fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $allCats), JSON_UNESCAPED_UNICODE);
admin_header('采集中心', 'collect.php');
?>
<div id="collect-app" data-source-id="<?= $sid ?>" data-source-status="<?= (int)$source['status'] ?>" data-csrf="<?= e(csrf_token()) ?>">
  <div class="collect-toolbar panel-card">
    <div class="toolbar-left">
      <label class="inline-field">
        <span>切换采集源</span>
        <select id="source-switch" onchange="location.href='<?= e(admin_url('collect.php')) ?>?source_id=' + this.value">
          <?php foreach ($sources as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $sid ? 'selected' : '' ?>><?= e($s['name']) ?>（<?= (int)$s['status'] === 1 ? '启用' : '停用' ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="inline-field">
        <span>每类采集页数</span>
        <input type="number" id="collect-pages" value="2" min="0" max="2000" title="0 表示采集全部分页（谨慎）">
      </label>
      <label class="inline-field">
        <span>更新范围</span>
        <select id="collect-hours" title="今日更新采集的时间范围">
          <option value="24" selected>最近 24 小时</option>
          <option value="72">最近 3 天</option>
          <option value="168">最近 7 天</option>
          <option value="720">最近 30 天</option>
        </select>
      </label>
      <button type="button" class="btn btn-ghost btn-sm" id="btn-remote-search" title="用当前采集源按关键字搜索影片，结果可手动采集添加">搜索</button>
      <span class="muted small">接口每页约 20 条；填 0 表示采集到最后一页。「一键采集全部」会自动采集所有已绑定分类的全部分页（不受此页数限制），未绑定分类不采集。</span>
    </div>
    <div class="toolbar-actions">
      <button type="button" class="btn btn-ghost" id="btn-test-source" data-source-id="<?= $sid ?>">测试连接</button>
      <button type="button" class="btn btn-ghost" id="btn-automatch" data-source-id="<?= $sid ?>" title="只对尚未绑定的分类执行自动匹配，不会覆盖已有绑定">自动匹配未绑定</button>
      <button type="button" class="btn btn-ghost" onclick="copyText('<?= e(cron_url($sid, 24, 2)) ?>')" title="复制后粘贴到宝塔：计划任务 → 访问URL">复制订阅链接</button>
      <button type="button" class="btn btn-primary" id="btn-collect-today" data-locked="<?= (int)$source['status'] !== 1 ? '1' : '0' ?>" <?= (int)$source['status'] !== 1 ? 'disabled' : '' ?>>采集今日更新</button>
      <button type="button" class="btn btn-accent" id="btn-collect-all-cats" data-locked="<?= (int)$source['status'] !== 1 ? '1' : '0' ?>" <?= (int)$source['status'] !== 1 ? 'disabled' : '' ?> title="采集所有已绑定分类的全部分页（不限页数、不限数量）；未绑定分类不采集">一键采集全部</button>
      <button type="button" class="btn btn-danger" id="btn-stop" disabled>停止</button>
    </div>
  </div>

  <div class="bento bento-collect-body section-gap">
    <section class="panel-card">
      <div class="panel-card-head">
        <h2>远程分类与本地绑定</h2>
        <div class="head-tools">
          <span class="muted">共 <?= count($binds) ?> 个分类</span>
          <form method="post" action="<?= e(admin_url('sources.php')) ?>" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= $sid ?>">
            <button class="btn btn-ghost btn-xs" type="submit">重新同步分类</button>
          </form>
        </div>
      </div>
      <?php if ($binds): ?>
      <script>window.__YS_CAT_OPTIONS__ = <?= json_encode(category_options_html()) ?>;</script>
      <div class="table-wrap">
        <table class="table" id="cat-table">
          <thead><tr><th>远程分类 ID</th><th>远程分类名称</th><th>本地视频分类</th><th>绑定状态</th><th class="th-actions">采集操作</th></tr></thead>
          <tbody>
          <?php foreach ($binds as $b): ?>
            <?php $rowBound = (int)$b['local_category_id'] > 0; ?>
            <tr data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>" data-bound="<?= $rowBound ? '1' : '0' ?>">
              <td class="mono">#<?= e($b['remote_type_id']) ?></td>
              <td><strong><?= e($b['remote_type_name']) ?></strong></td>
              <?php $boundId = (int)$b['local_category_id']; $rec = $b['rec']; ?>
              <td>
                <select class="bind-select" data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>">
                  <?php if ($rec && $boundId === 0): ?>
                    <option value="<?= (int)$rec['id'] ?>" data-rec="1" selected>★ 推荐匹配：<?= e($rec['name']) ?>（相似度 <?= (int)$rec['score'] ?>%）</option>
                  <?php endif; ?>
                  <option value="0" <?= $boundId === 0 && !$rec ? 'selected' : '' ?>>＋ 新建分类「<?= e($b['remote_type_name']) ?>」并绑定</option>
                  <?php if ($boundId > 0): ?><option value="<?= $boundId ?>" selected><?= e($b['local_name'] ?: ('分类 #' . $boundId)) ?></option><?php endif; ?>
                </select>
              </td>
              <td>
                <button type="button" class="pill bind-pill js-bind-modal pill-toggle <?= $boundId > 0 ? 'pill-green' : ($rec ? 'pill-blue' : 'pill-amber') ?>" data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>" data-local-id="<?= $boundId ?>" data-rec-id="<?= ($rec && $boundId === 0) ? (int)$rec['id'] : 0 ?>" title="点击修改分类绑定"><?= $boundId > 0 ? e($b['local_name'] ?: '已绑定') : ($rec ? '待确认推荐' : '未找到相似分类') ?></button>
              </td>
              <td class="td-actions">
                <button type="button" class="btn btn-primary btn-xs js-collect-cat<?= $rowBound ? '' : ' is-unbound' ?>" data-t="<?= e($b['remote_type_id']) ?>" data-name="<?= e($b['remote_type_name']) ?>" <?= ((int)$source['status'] !== 1 || !$rowBound) ? 'disabled' : '' ?> title="<?= $rowBound ? '' : '未绑定本地分类，不采集' ?>"><?= $rowBound ? '采集此分类' : '未绑定不采集' ?></button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="empty-box">
          <p>该采集源还没有远程分类数据。</p>
          <p class="muted">可能是接口暂时不可用，点击上方「重新同步分类」再试一次。</p>
        </div>
      <?php endif; ?>
    </section>

    <section class="panel-card console-card">
      <div class="panel-card-head">
        <h2>采集控制台</h2>
        <span class="pill pill-blue" id="console-state">空闲</span>
      </div>
      <div class="console-log" id="console-log" aria-live="polite">
        <div class="log-line sub">等待开始… 点击右侧「采集今日更新」或某个分类的「采集此分类」。</div>
      </div>
      <div class="console-foot">
        <span class="muted small">提示：未绑定本地分类的远程分类一律不采集（导入时也会跳过）；请先在上方绑定后，再「采集此分类」或「一键采集全部」。</span>
      </div>
    </section>
  </div>
</div>
<script>window.__CATS__ = <?= $catsJson ?>;</script>

<!-- 修改分类绑定：二级弹窗 -->
<div class="modal-mask" id="bind-modal" hidden>
  <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="bind-modal-title">
    <div class="modal-head">
      <div>
        <h3 id="bind-modal-title">修改分类绑定</h3>
        <p class="modal-sub">远程分类「<strong id="bind-modal-remote"></strong>」绑定到本地分类后才会被采集，保存后立即生效；未绑定的分类一律不采集。</p>
      </div>
      <button type="button" class="modal-x" id="bind-modal-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="bind-modal-form" class="form-grid">
      <input type="hidden" id="bind-modal-remote-id" value="">
      <label class="field"><span>绑定到本地分类</span>
        <select id="bind-modal-select">
          <option value="0" id="bind-modal-new-opt">＋ 新建分类并绑定</option>
          <?= category_options_html() ?>
        </select>
        <small class="hint">可选择已有本地分类，或选择「＋ 新建分类」按远程分类名称新建并绑定；保存后列表与状态立即更新，不会刷新页面或改变当前滚动位置。</small>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="bind-modal-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="bind-modal-save">保存绑定</button>
      </div>
    </form>
  </div>
</div>
<!-- 搜索采集源影片：二级弹窗 -->
<div class="modal-mask" id="rs-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="rs-title">
    <div class="modal-head">
      <div>
        <h3 id="rs-title">搜索采集源影片</h3>
        <p class="modal-sub">当前采集源：<strong><?= e($source['name']) ?></strong>　输入关键字搜索远程接口，结果可逐条手动采集添加（未绑定本地分类的分类不采集）。</p>
      </div>
      <button type="button" class="modal-x" id="rs-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="rs-form" class="rs-searchbar">
      <input type="text" id="rs-wd" placeholder="输入要搜索的影片关键字，例如：庆余年" maxlength="60" autocomplete="off">
      <button type="submit" class="btn btn-primary btn-sm" id="rs-go">搜索</button>
    </form>
    <div class="rs-status" id="rs-status">输入关键字后点击「搜索」，搜索当前采集源的远程影片</div>
    <div class="rs-body" id="rs-body"></div>
    <div class="modal-foot rs-foot">
      <div class="rs-pager" id="rs-pager" hidden>
        <button type="button" class="btn btn-ghost btn-sm" id="rs-prev">上一页</button>
        <span class="muted small" id="rs-page-info"></span>
        <button type="button" class="btn btn-ghost btn-sm" id="rs-next">下一页</button>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" id="rs-close-btn">关闭</button>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
