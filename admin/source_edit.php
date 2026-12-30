<?php
/** 编辑采集源 */
require __DIR__ . '/inc.php';
$id = input_int('id');
$source = find_source($id);
if (!$source) {
    flash('err', '采集源不存在');
    redirect(admin_url('sources.php'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = clean_text(input_str('name'), 40);
    $baseUrl = trim(input_str('base_url'));
    $apiType = in_array(input_str('api_type', 'auto'), ['auto', 'xml', 'json'], true) ? input_str('api_type', 'auto') : 'auto';
    $opt = (int)input_str('opt', '0');
    $filterWords = clean_text(input_str('filter_words'), 200);
    $param = trim(input_str('param'));
    $status = input_int('status', 1) ? 1 : 0;
    if ($name === '' || !preg_match('#^https?://#i', $baseUrl) || !http_url_allowed($baseUrl)) {
        flash('err', '请填写正确的名称和采集地址（不能指向内网 / 本机地址）');
    } else {
        db()->prepare('UPDATE sources SET name=?, base_url=?, api_type=?, opt=?, filter_words=?, param=?, status=? WHERE id=?')
            ->execute([$name, $baseUrl, $apiType, $opt, $filterWords, $param, $status, $id]);
        flash('ok', '采集源已保存');
        if (input_str('sync_after') === '1') {
            $cls = fetch_source_classes(find_source($id));
            if ($cls['ok']) {
                $stat = auto_match_source_categories($id, $cls['classes']);
                flash('ok', "分类同步完成：自动匹配 {$stat['matched']} 个分类" . ($stat['unmatched'] > 0 ? "，{$stat['unmatched']} 个待手动绑定" : ''));
            } else {
                flash('warn', '保存成功，但拉取分类失败：' . $cls['msg']);
            }
        }
        redirect(admin_url('source_edit.php') . '?id=' . $id);
    }
}
$source = find_source($id);
admin_header('编辑采集源', 'sources.php');
?>
<div class="stack-2">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>编辑「<?= e($source['name']) ?>」</h2>
      <div class="head-tools">
        <a class="btn btn-primary btn-sm" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= (int)$id ?>">进入采集中心</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(admin_url('sources.php')) ?>">返回列表</a>
      </div>
    </div>
    <form method="post" action="" class="form-grid">
      <?= csrf_field() ?>
      <label class="field"><span>采集源名称</span><input type="text" name="name" value="<?= e($source['name']) ?>" required maxlength="40"></label>
      <label class="field"><span>采集接口地址</span><input type="text" name="base_url" value="<?= e($source['base_url']) ?>" required></label>
      <div class="form-row-2">
        <label class="field"><span>接口类型</span>
          <select name="api_type">
            <?php foreach (['auto' => '自动识别（推荐）', 'xml' => 'XML', 'json' => 'JSON'] as $k => $v): ?>
              <option value="<?= $k ?>" <?= $source['api_type'] === $k ? 'selected' : '' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>入库规则</span>
          <select name="opt">
            <?php foreach ([0 => '新增 + 更新（推荐）', 1 => '仅新增', 2 => '仅更新'] as $k => $v): ?>
              <option value="<?= $k ?>" <?= (int)$source['opt'] === $k ? 'selected' : '' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <div class="form-row-2">
        <label class="field"><span>过滤词（逗号分隔）</span><input type="text" name="filter_words" value="<?= e($source['filter_words']) ?>"></label>
        <label class="field"><span>附加参数</span><input type="text" name="param" value="<?= e($source['param']) ?>"></label>
      </div>
      <label class="field"><span>状态</span>
        <select name="status">
          <option value="1" <?= (int)$source['status'] === 1 ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= (int)$source['status'] === 0 ? 'selected' : '' ?>>停用</option>
        </select>
      </label>
      <label class="check-line"><input type="checkbox" name="sync_after" value="1"> <span>保存后立即重新匹配分类（只匹配未绑定的分类，不会覆盖已绑定结果）</span></label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存修改</button>
        <a class="btn btn-ghost" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= $id ?>">进入采集中心</a>
      </div>
    </form>
  </section>
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>分类绑定</h2>
      <div class="head-tools">
        <button type="button" class="btn btn-accent btn-sm" id="btn-automatch" data-source-id="<?= $id ?>">自动匹配未绑定分类</button>
      </div>
    </div>
    <?php
    $st = db()->prepare('SELECT sc.*, c.name AS local_name FROM source_categories sc LEFT JOIN categories c ON c.id = sc.local_category_id WHERE sc.source_id = ? ORDER BY CAST(sc.remote_type_id AS UNSIGNED) ASC, sc.id ASC');
    $st->execute([$id]);
    $bindRows = $st->fetchAll();
    $catsAll = all_categories();
    $unboundN = 0;
    foreach ($bindRows as &$b) {
        $b['rec'] = ((int)$b['local_category_id'] === 0) ? recommend_local_category((string)$b['remote_type_name']) : null;
        if ((int)$b['local_category_id'] === 0) {
            $unboundN++;
        }
    }
    unset($b);
    ?>
    <?php if ($bindRows): ?>
      <script>window.__YS_CAT_OPTIONS__ = <?= json_encode(category_options_html()) ?>;</script>
      <div class="table-wrap">
        <table class="table bind-table">
          <thead><tr><th>远程分类</th><th>绑定到本地分类</th><th>状态</th><th class="th-actions">操作</th></tr></thead>
          <tbody>
          <?php foreach ($bindRows as $b): $boundId = (int)$b['local_category_id']; $rec = $b['rec']; ?>
            <tr data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>" data-bound="<?= $boundId > 0 ? '1' : '0' ?>">
              <td><strong><?= e($b['remote_type_name']) ?></strong> <span class="mono muted">#<?= e($b['remote_type_id']) ?></span></td>
              <td>
                <select class="bind-select" data-source-id="<?= $id ?>" data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>">
                  <?php if ($rec && $boundId === 0): ?>
                    <option value="<?= (int)$rec['id'] ?>" data-rec="1" selected>★ 推荐匹配：<?= e($rec['name']) ?>（相似度 <?= (int)$rec['score'] ?>%）</option>
                  <?php endif; ?>
                  <option value="0" <?= $boundId === 0 && !$rec ? 'selected' : '' ?>>＋ 新建分类「<?= e($b['remote_type_name']) ?>」并绑定</option>
                  <?php if ($boundId > 0): ?><option value="<?= $boundId ?>" selected><?= e($b['local_name'] ?: ('分类 #' . $boundId)) ?></option><?php endif; ?>
                </select>
              </td>
              <td>
                <span class="pill bind-pill <?= $boundId > 0 ? 'pill-green' : ($rec ? 'pill-blue' : 'pill-amber') ?>">
                  <?= $boundId > 0 ? e($b['local_name'] ?: '已绑定') : ($rec ? '待确认推荐' : '未找到相似分类') ?>
                </span>
              </td>
              <td class="td-actions"><div class="ops">
                <?php if ($boundId === 0): ?>
                  <button type="button" class="btn btn-primary btn-xs js-bind-confirm" data-source-id="<?= $id ?>" data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>"><?= $rec ? '确认绑定推荐分类' : '一键新建并绑定' ?></button>
                <?php else: ?>
                  <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= $id ?>">去采集</a>
                  <button type="button" class="btn btn-ghost btn-xs js-unbind" data-source-id="<?= $id ?>" data-remote-id="<?= e($b['remote_type_id']) ?>" data-remote-name="<?= e($b['remote_type_name']) ?>" data-local-name="<?= e($b['local_name'] ?: '') ?>" title="解除该远程分类与本地分类的绑定，解绑后不再采集">解绑</button>
                <?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="hint" style="margin-top:10px">共 <?= count($bindRows) ?> 个远程分类，其中 <?= $unboundN ?> 个尚未绑定。修改下拉框后会立即保存；已绑定的分类可点击操作列「解绑」解除绑定，解绑后该分类不再采集；未绑定的分类如果系统找到相似本地分类，会自动预选「★ 推荐匹配」，确认即可；没有相似分类时可选择「＋ 新建分类并绑定」，或在下方聚合采集链接中把未绑定分类采集入库前先绑定。</p>
    <?php else: ?>
      <div class="empty-box">
        <p>还没有分类数据。</p>
        <p class="muted">点击上方「自动匹配未绑定分类」或到采集源列表执行「同步分类」拉取远程分类。</p>
      </div>
    <?php endif; ?>
    <div class="cron-box" style="margin-top:16px">
      <div class="cron-box-title">该采集源的自动采集订阅链接（宝塔计划任务 · 访问URL）</div>
      <div class="copy-row">
        <input type="text" readonly value="<?= e(cron_url($id, 24, 2)) ?>" onclick="this.select()">
        <button type="button" class="btn btn-primary btn-sm" onclick="copyText('<?= e(cron_url($id, 24, 2)) ?>')">一键复制订阅链接</button>
      </div>
      <p class="hint">粘贴到宝塔面板「计划任务」→ 任务类型「访问URL」，周期建议每小时；每次执行会按最近 24 小时、最多 2 页自动采集该源，并实时写入采集日志。</p>
    </div>
  </section>
</div>
<?php admin_footer(); ?>
