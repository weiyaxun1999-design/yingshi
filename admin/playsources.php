<?php
/** 播放器管理 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'import_player') {
        $raw = '';
        if (!empty($_FILES['file']) && isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            if ((int)$_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                json_out(['ok' => false, 'msg' => '文件上传失败（错误码 ' . (int)$_FILES['file']['error'] . '）'], 400);
            }
            if ((int)$_FILES['file']['size'] > 1024 * 1024) {
                json_out(['ok' => false, 'msg' => '文件不能超过 1MB'], 400);
            }
            $raw = (string)file_get_contents($_FILES['file']['tmp_name']);
        } elseif (trim(input_str('content')) !== '') {
            $raw = (string)input_str('content');
        }
        if (trim($raw) === '') {
            json_out(['ok' => false, 'msg' => '请选择要导入的播放器文件'], 400);
        }
        $parsed = player_export_parse($raw);
        if (!empty($parsed['ok'])) {
            // 检查编码是否已存在，给出提示（不阻止填写）
            $code = $parsed['fields']['code'];
            $dup = $pdo->prepare('SELECT name FROM play_sources WHERE code = ?');
            $dup->execute([$code]);
            $exists = $dup->fetchColumn();
            if ($exists !== false) {
                $parsed['warn'] = "播放器编码 {$code} 已存在（{$exists}），保存时会覆盖更新该播放器";
            }
        }
        json_out($parsed, !empty($parsed['ok']) ? 200 : 400);
    }
    if ($action === 'save') {
        $id = input_int('id');
        $code = preg_replace('/[^A-Za-z0-9_\-]/', '', input_str('code'));
        $name = clean_text(input_str('name'), 40);
        $sort = input_int('sort', 50);
        $status = input_int('status', 1) ? 1 : 0;
        if ($code === '' || $name === '') {
            flash('err', '播放器编码和名称不能为空');
        } else {
            $dup = $pdo->prepare('SELECT id FROM play_sources WHERE code = ? AND id <> ?');
            $dup->execute([$code, $id]);
            if ($dup->fetchColumn()) {
                flash('err', '播放器编码已存在：' . $code);
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE play_sources SET code=?, name=?, sort=?, status=? WHERE id=?')->execute([$code, $name, $sort, $status, $id]);
                flash('ok', '播放器已更新');
            } else {
                $pdo->prepare('INSERT INTO play_sources(code, name, sort, status) VALUES(?,?,?,?)')->execute([$code, $name, $sort, $status]);
                flash('ok', '播放器已添加');
            }
        }
    } elseif ($action === 'delete') {
        $id = input_int('id');
        $pdo->prepare('DELETE FROM play_sources WHERE id = ?')->execute([$id]);
        flash('ok', '播放器已删除（已入库影片中的线路不受影响）');
    }
    play_source_map(true);
    redirect(admin_url('playsources.php'));
}

$editing = null;
$editId = input_int('edit');
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM play_sources WHERE id = ?');
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
}
$list = $pdo->query('SELECT * FROM play_sources ORDER BY sort DESC, id ASC')->fetchAll();
$playSourceCounts = admin_stats_cached('play_source_counts', 600);
foreach ($list as &$pRow) {
    $pRow['video_count'] = (int)($playSourceCounts[(string)$pRow['code']] ?? 0);
}
unset($pRow);
admin_header('播放器管理', 'playsources.php');
?>
<div class="bento bento-2col">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2><?= $editing ? '编辑播放器' : '添加播放器' ?></h2>
      <?php if ($editing): ?><a class="link" href="<?= e(admin_url('playsources.php')) ?>">取消编辑</a><?php endif; ?>
    </div>
    <form method="post" action="<?= e(admin_url('playsources.php')) ?>" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
      <div class="form-row-2">
        <div class="field">
          <span>播放器编码（from）</span>
          <div class="input-addon">
            <input type="text" name="code" value="<?= e($editing['code'] ?? '') ?>" placeholder="例如：lzm3u8" required maxlength="30">
            <button type="button" class="btn btn-ghost btn-sm" id="player-import-btn" title="导入采集站下载的播放器文件，自动识别并填写">导入</button>
          </div>
          <input type="file" id="player-import-file" accept=".txt,.json,.dat,.php,text/plain,application/json" hidden>
          <small class="hint">点「导入」选择从采集站下载的播放器文件（如 <code>mac_1080zyk.txt</code>），自动识别 Base64 / JSON / 序列化编码并填写编码、名称、排序、状态。</small>
        </div>
        <label class="field"><span>显示名称</span><input type="text" name="name" value="<?= e($editing['name'] ?? '') ?>" placeholder="例如：量子m3u8" required maxlength="40"></label>
      </div>
      <div class="form-row-2">
        <label class="field"><span>排序（越大越靠前）</span><input type="number" name="sort" value="<?= e((string)($editing['sort'] ?? 50)) ?>"></label>
        <label class="field"><span>状态</span>
          <select name="status">
            <option value="1" <?= !$editing || (int)$editing['status'] === 1 ? 'selected' : '' ?>>启用</option>
            <option value="0" <?= $editing && (int)$editing['status'] === 0 ? 'selected' : '' ?>>停用</option>
          </select>
        </label>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $editing ? '保存修改' : '添加播放器' ?></button></div>
    </form>
  </section>
  <section class="panel-card">
    <div class="panel-card-head"><h2>说明</h2></div>
    <div class="guide-list">
      <div class="guide-item"><span class="guide-num">1</span><div><strong>编码对应接口的 from</strong><p>采集解析时，<code>vod_play_from</code> / XML 的 <code>dd flag</code> 就是播放器编码，例如 <code>lzm3u8</code>。</p></div></div>
      <div class="guide-item"><span class="guide-num">2</span><div><strong>自动登记</strong><p>采集时遇到未登记的播放器会自动创建，这里可以修改它的显示名称与顺序。</p></div></div>
      <div class="guide-item"><span class="guide-num">3</span><div><strong>线路切换</strong><p>同一部影片有多个播放器时，播放页会自动显示线路切换。</p></div></div>
    </div>
  </section>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head"><h2>全部播放器</h2><span class="muted">共 <?= count($list) ?> 个</span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>编码</th><th>显示名称</th><th>排序</th><th>关联影片</th><th>状态</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php foreach ($list as $p): ?>
        <tr>
          <td class="mono"><?= e($p['code']) ?></td>
          <td><strong><?= e($p['name']) ?></strong></td>
          <td><?= (int)$p['sort'] ?></td>
          <td><?= (int)$p['video_count'] ?></td>
          <td><span class="pill <?= (int)$p['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$p['status'] === 1 ? '启用' : '停用' ?></span></td>
          <td class="td-actions"><div class="ops">
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('playsources.php')) ?>?edit=<?= (int)$p['id'] ?>">编辑</a>
            <form method="post" action="<?= e(admin_url('playsources.php')) ?>" class="inline-form" data-confirm="删除播放器「<?= e($p['name']) ?>」？" data-confirm-title="删除播放器" data-confirm-ok="确认删除" data-confirm-danger="1">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-danger btn-xs" type="submit">删除</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php admin_footer(); ?>
