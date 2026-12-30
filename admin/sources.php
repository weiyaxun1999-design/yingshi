<?php
/** 采集源管理 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    $id = input_int('id');
    if ($action === 'add') {
        $name = clean_text(input_str('name'), 40);
        $baseUrl = trim(input_str('base_url'));
        $apiType = in_array(input_str('api_type', 'auto'), ['auto', 'xml', 'json'], true) ? input_str('api_type', 'auto') : 'auto';
        $opt = (int)input_str('opt', '0');
        $filterWords = clean_text(input_str('filter_words'), 200);
        $param = trim(input_str('param'));
        if ($name === '' || $baseUrl === '') {
            flash('err', '请填写采集源名称和采集地址');
            redirect(admin_url('sources.php'));
        }
        if (!preg_match('#^https?://#i', $baseUrl) || !http_url_allowed($baseUrl)) {
            flash('err', '采集地址必须以 http:// 或 https:// 开头，且不能指向内网 / 本机地址');
            redirect(admin_url('sources.php'));
        }
        $st = $pdo->prepare('INSERT INTO sources(name, base_url, api_type, opt, filter_words, param, status, created_at) VALUES(?,?,?,?,?,?,1,?)');
        $st->execute([$name, $baseUrl, $apiType, $opt, $filterWords, $param, time()]);
        $sourceId = (int)$pdo->lastInsertId();

        // 首次添加：不自动新建分类；自动匹配已有分类（同名/别名/包含关系），未匹配的留待手动绑定
        $cls = fetch_source_classes(['id' => $sourceId, 'base_url' => $baseUrl, 'api_type' => $apiType, 'param' => $param]);
        if ($cls['ok']) {
            $stat = auto_match_source_categories($sourceId, $cls['classes']);
            flash('ok', "采集源「{$name}」已添加：自动匹配已有分类 {$stat['matched']} 个" . ($stat['unmatched'] > 0 ? "，另有 {$stat['unmatched']} 个分类暂无相似项，请选择推荐分类或一键新建分类" : '，全部分类匹配成功'));
        } else {
            flash('warn', "采集源「{$name}」已添加，但拉取分类失败：{$cls['msg']}。可稍后点击「同步分类」重试。");
        }
        redirect(admin_url('collect.php') . '?source_id=' . $sourceId);
    } elseif ($action === 'delete' && $id > 0) {
        $delData = input_str('delete_videos') === '1';
        $deletedVideos = 0;
        @set_time_limit(0);
        try {
            $pdo->beginTransaction();
            if ($delData) {
                // 大采集源可能已采集十万级影片：分页读取 ID 后分批删除，避免一次性超大 IN(...) 占位符 / 内存耗尽 / 超时导致 500
                $ids = [];
                $st = $pdo->prepare('SELECT DISTINCT video_id FROM video_map WHERE source_id = ? AND video_id > 0');
                $st->execute([$id]);
                while (($vid = $st->fetchColumn()) !== false) {
                    $ids[(int)$vid] = true;
                }
                $st = $pdo->prepare('SELECT id FROM videos WHERE source_id = ?');
                $st->execute([$id]);
                while (($vid = $st->fetchColumn()) !== false) {
                    $ids[(int)$vid] = true;
                }
                $deletedVideos = delete_videos_by_ids($pdo, array_keys($ids));
                unset($ids);
                $pdo->prepare('DELETE FROM video_map WHERE source_id = ?')->execute([$id]);
            }
            $pdo->prepare('DELETE FROM sources WHERE id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM source_categories WHERE source_id = ?')->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[sources/delete] ' . $e->getMessage());
            flash('err', '删除采集源失败，请稍后重试或查看服务器错误日志');
            redirect(admin_url('sources.php'));
        }
        flash('ok', $delData ? "采集源已删除，同时删除了该源已采集的 {$deletedVideos} 部影片数据" : '采集源已删除（已入库的影片保留）');
    } elseif ($action === 'toggle' && $id > 0) {
        $st = $pdo->prepare('SELECT status FROM sources WHERE id = ?');
        $st->execute([$id]);
        $cur = (int)$st->fetchColumn();
        $pdo->prepare('UPDATE sources SET status = ? WHERE id = ?')->execute([$cur === 1 ? 0 : 1, $id]);
        flash('ok', '采集源状态已更新');
    } elseif ($action === 'sync' && $id > 0) {
        $source = find_source($id);
        if (!$source) {
            flash('err', '采集源不存在');
        } else {
            $cls = fetch_source_classes($source);
            if (!$cls['ok']) {
                flash('warn', '拉取分类失败：' . $cls['msg']);
            } else {
                $stat = auto_match_source_categories($id, $cls['classes']);
                flash('ok', "分类同步完成：已自动匹配 {$stat['matched']} 个分类" . ($stat['unmatched'] > 0 ? "，{$stat['unmatched']} 个暂无相似分类待手动绑定" : ''));
            }
        }
    } elseif ($action === 'sync_all') {
        $all = $pdo->query('SELECT * FROM sources WHERE status = 1')->fetchAll();
        $okN = 0; $failN = 0; $matchN = 0; $unmatchN = 0;
        foreach ($all as $s) {
            $cls = fetch_source_classes($s);
            if ($cls['ok']) {
                $stat = auto_match_source_categories((int)$s['id'], $cls['classes']);
                $matchN += $stat['matched'];
                $unmatchN += $stat['unmatched'];
                $okN++;
            } else {
                $failN++;
            }
        }
        flash($failN ? 'warn' : 'ok', "全部分类同步完成：成功 {$okN} 个源，失败 {$failN} 个；自动匹配 {$matchN} 个分类，待手动绑定 {$unmatchN} 个");
    }
    redirect(admin_url('sources.php'));
}

$sources = $pdo->query('SELECT * FROM sources ORDER BY id DESC')->fetchAll();
$srcCatStat = [];
foreach ($pdo->query('SELECT source_id, COUNT(*) AS n, SUM(CASE WHEN local_category_id = 0 THEN 1 ELSE 0 END) AS u FROM source_categories GROUP BY source_id') as $r) {
    $srcCatStat[(int)$r['source_id']] = ['n' => (int)$r['n'], 'u' => (int)$r['u']];
}
$sourceVideoCounts = admin_stats_cached('source_video_counts', 300);
foreach ($sources as &$srcRow) {
    $sid = (int)$srcRow['id'];
    $srcRow['cat_count'] = $srcCatStat[$sid]['n'] ?? 0;
    $srcRow['unbound_count'] = $srcCatStat[$sid]['u'] ?? 0;
    $srcRow['video_count'] = (int)($sourceVideoCounts[$sid] ?? 0);
}
unset($srcRow);
$typeLabels = ['auto' => '自动识别', 'xml' => 'XML', 'json' => 'JSON'];
$optLabels = [0 => '新增 + 更新', 1 => '仅新增', 2 => '仅更新'];
admin_header('采集源', 'sources.php');
?>
<div class="bento bento-2col">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>添加采集源</h2>
      <span class="muted">首次添加自动新建视频分类并绑定</span>
    </div>
    <form method="post" action="<?= e(admin_url('sources.php')) ?>" class="form-grid" id="add-source-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <label class="field">
        <span>采集源名称</span>
        <input type="text" name="name" id="src-name" placeholder="例如：量子m3u8" maxlength="40" required>
      </label>
      <label class="field">
        <span>采集接口地址</span>
        <input type="text" name="base_url" id="src-url" placeholder="https://cj.lziapi.com/api.php/provide/vod/from/lzm3u8/at/xml/" required>
        <small class="hint">支持苹果CMS v10 的 XML / JSON 采集接口，如量子资源的 at/xml 地址。</small>
      </label>
      <div class="form-row-2">
        <label class="field">
          <span>接口类型</span>
          <select name="api_type">
            <option value="auto">自动识别（推荐）</option>
            <option value="xml">XML</option>
            <option value="json">JSON</option>
          </select>
        </label>
        <label class="field">
          <span>入库规则</span>
          <select name="opt">
            <option value="0">新增 + 更新（推荐）</option>
            <option value="1">仅新增</option>
            <option value="2">仅更新</option>
          </select>
        </label>
      </div>
      <div class="form-row-2">
        <label class="field">
          <span>过滤词（可选）</span>
          <input type="text" name="filter_words" placeholder="命中片名关键词则跳过，逗号分隔">
        </label>
        <label class="field">
          <span>附加参数（可选）</span>
          <input type="text" name="param" placeholder="例如：ct=1 或 from=xxx">
        </label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">添加采集源</button>
        <span class="muted small">添加后会立即拉取远程分类并自动匹配已有本地分类；未匹配的在「编辑/绑定」中手动绑定或一键新建。</span>
      </div>
    </form>
  </section>

  <section class="panel-card">
    <div class="panel-card-head">
      <h2>采集源说明</h2>
    </div>
    <div class="guide-list">
      <div class="guide-item"><span class="guide-num">1</span><div><strong>添加即自动匹配分类</strong><p>添加采集源时读取远程分类（<code>ac=list</code>），自动匹配已有本地分类（同名 / 别名 / 包含关系）；匹配不到的不会自动新建，进入采集中心可查看推荐分类并手动绑定或一键新建。</p></div></div>
      <div class="guide-item"><span class="guide-num">2</span><div><strong>兼容苹果CMS协议</strong><p>支持 <code>/at/xml/</code> 的 XML 接口与默认 JSON 接口，参数遵循 <code>ac / t / pg / h / wd / ids</code>。</p></div></div>
      <div class="guide-item"><span class="guide-num">3</span><div><strong>多源自动合并</strong><p>同名同分类的影片按播放线路合并：同线路更新地址，新线路自动追加，不会重复建片。</p></div></div>
      <div class="guide-item"><span class="guide-num">4</span><div><strong>只存地址不存资源</strong><p>系统不下载封面、不保存视频文件，仅保存接口返回的播放地址，播放走第三方线路。</p></div></div>
    </div>
    <div class="cron-box">
      <div class="cron-box-title">自动采集 · 宝塔计划任务</div>
      <p class="cron-box-desc">复制下方订阅链接 → 宝塔面板「计划任务」→ 任务类型选「访问URL」→ 周期建议每小时（或每天低峰）→ 粘贴链接。任务到点自动采集全部启用源，结果实时写入「采集日志」。</p>
      <div class="copy-row">
        <input type="text" readonly value="<?= e(cron_url(0, 24, 2)) ?>" id="cron-all-url" onclick="this.select()">
        <button type="button" class="btn btn-primary btn-sm" onclick="copyText('<?= e(cron_url(0, 24, 2)) ?>')">一键复制全部源订阅链接</button>
      </div>
    </div>
  </section>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head">
    <h2>已添加的采集源</h2>
    <span class="muted">共 <?= count($sources) ?> 个</span>
  </div>
  <?php if ($sources): ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>采集源</th><th>类型 / 规则</th><th>分类绑定</th><th>映射影片</th><th>最近采集</th><th>状态</th></tr></thead>
      <tbody>
      <?php foreach ($sources as $s): ?>
        <tr class="src-main">
          <td>
            <div class="cell-title"><?= e($s['name']) ?></div>
            <div class="cell-sub mono src-url" title="<?= e($s['base_url']) ?>"><?= e($s['base_url']) ?></div>
          </td>
          <td>
            <span class="pill pill-blue"><?= e($typeLabels[$s['api_type']] ?? '自动') ?></span>
            <span class="pill pill-gray"><?= e($optLabels[(int)$s['opt']] ?? '') ?></span>
          </td>
          <td>
            <?= (int)$s['cat_count'] ?> 个
            <?php if ((int)$s['unbound_count'] > 0): ?><a class="pill pill-amber pill-link" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= (int)$s['id'] ?>" title="点击进入采集中心并切换到该采集源处理待绑定分类"><?= (int)$s['unbound_count'] ?> 待绑定</a><?php endif; ?>
          </td>
          <td><?= (int)$s['video_count'] ?></td>
          <td class="nowrap"><?= (int)$s['last_collect_at'] > 0 ? e(time_ago((int)$s['last_collect_at'])) : '未采集' ?></td>
          <td><span class="pill <?= (int)$s['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$s['status'] === 1 ? '启用' : '停用' ?></span></td>
        </tr>
        <tr class="src-ops">
          <td colspan="6">
            <div class="ops ops-left">
              <a class="btn btn-primary btn-xs" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= (int)$s['id'] ?>">采集</a>
              <button type="button" class="btn btn-ghost btn-xs" onclick="copyText('<?= e(cron_url((int)$s['id'], 24, 2)) ?>')">复制订阅链接</button>
              <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('source_edit.php')) ?>?id=<?= (int)$s['id'] ?>">编辑/绑定</a>
              <button type="button" class="btn btn-ghost btn-xs" onclick="testSource(<?= (int)$s['id'] ?>, this)">测试</button>
              <form method="post" action="<?= e(admin_url('sources.php')) ?>" class="inline-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <button class="btn btn-ghost btn-xs" type="submit">同步分类</button>
              </form>
              <form method="post" action="<?= e(admin_url('sources.php')) ?>" class="inline-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <button class="btn btn-ghost btn-xs" type="submit"><?= (int)$s['status'] === 1 ? '停用' : '启用' ?></button>
              </form>
              <form method="post" action="<?= e(admin_url('sources.php')) ?>" class="inline-form js-del-source-form" data-name="<?= e($s['name']) ?>" data-videos="<?= (int)$s['video_count'] ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="delete_videos" value="0">
                <button class="btn btn-danger btn-xs" type="submit">删除</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty-box">
      <p>还没有采集源。</p>
      <p class="muted">使用上方的表单添加第一个采集源，例如量子m3u8资源接口。</p>
    </div>
  <?php endif; ?>
</section>
<div class="modal-mask" id="del-source-modal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="del-source-title">
    <h3 id="del-source-title">删除采集源</h3>
    <p class="modal-desc">确定要删除采集源「<strong id="del-source-name"></strong>」吗？</p>
    <label class="check-line modal-check">
      <input type="checkbox" id="del-source-data">
      <span>同时删除该采集源已采集的所有影片数据（<b id="del-source-count">0</b> 部，含已合并的播放线路，删除后不可恢复）</span>
    </label>
    <p class="hint">不勾选时只删除采集源与分类绑定，已入库的影片会保留。</p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="del-source-cancel">取消</button>
      <button type="button" class="btn btn-danger" id="del-source-confirm">确认删除</button>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
