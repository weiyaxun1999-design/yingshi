<?php
/** 后台：用户组管理（控制各用户组可观看的视频分类） */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'save') {
        $id = input_int('id');
        $name = clean_text(input_str('name'), 40);
        $isDefault = input_str('is_default') === '1' ? 1 : 0;
        $allCats = all_categories(true);
        $allIds = array_map(static fn($c) => (int)$c['id'], $allCats);
        $picked = [];
        foreach ((array)($_POST['cats'] ?? []) as $cid) {
            $cid = (int)$cid;
            if (in_array($cid, $allIds, true)) {
                $picked[$cid] = $cid;
            }
        }
        $picked = array_values($picked);
        if ($name === '') {
            flash('err', '用户组名称不能为空');
            redirect(admin_url('groups.php') . ($id > 0 ? '?edit=' . $id : ''));
        }
        if ($allIds && count($picked) >= count($allIds)) {
            $allowed = '*';
        } elseif (!$picked) {
            $allowed = '0';
        } else {
            $allowed = implode(',', $picked);
        }
        // 默认用户组只能有一个，且必须保留一个
        $cur = $id > 0 ? user_group_find($id) : null;
        if ($cur && (int)$cur['is_default'] === 1) {
            $isDefault = 1; // 默认组不允许取消默认
        }
        if ($isDefault === 1) {
            $pdo->prepare('UPDATE user_groups SET is_default = 0 WHERE id <> ?')->execute([$id]);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE user_groups SET name = ?, allowed_cats = ?, is_default = ? WHERE id = ?')
                ->execute([$name, $allowed, $isDefault, $id]);
            flash('ok', '用户组已更新');
        } else {
            $pdo->prepare('INSERT INTO user_groups(name, allowed_cats, is_default, created_at) VALUES(?,?,?,?)')
                ->execute([$name, $allowed, $isDefault, time()]);
            flash('ok', '用户组已添加');
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM user_groups WHERE is_default = 1')->fetchColumn() === 0) {
            $first = (int)$pdo->query('SELECT id FROM user_groups ORDER BY id ASC LIMIT 1')->fetchColumn();
            if ($first > 0) {
                $pdo->prepare('UPDATE user_groups SET is_default = 1 WHERE id = ?')->execute([$first]);
            }
        }
        user_groups(true);
    } elseif ($action === 'delete') {
        $id = input_int('id');
        $g = user_group_find($id);
        if (!$g) {
            flash('err', '用户组不存在');
        } elseif ((int)$g['is_default'] === 1) {
            flash('err', '默认用户组不能删除，请先将其他用户组设为默认');
        } else {
            $def = default_user_group();
            $moved = 0;
            if ($def) {
                $st = $pdo->prepare('UPDATE users SET group_id = ?, updated_at = ? WHERE group_id = ?');
                $st->execute([(int)$def['id'], time(), $id]);
                $moved = $st->rowCount();
            }
            $pdo->prepare('DELETE FROM user_groups WHERE id = ?')->execute([$id]);
            flash('ok', '用户组已删除' . ($moved > 0 ? "，{$moved} 个用户已转入默认用户组「{$def['name']}」" : ''));
        }
        user_groups(true);
    }
    redirect(admin_url('groups.php'));
}

$editing = null;
$editId = input_int('edit');
if ($editId > 0) {
    $editing = user_group_find($editId);
}
$groups = user_groups(true);
$cats = all_categories(true);
$userCounts = [];
foreach ($pdo->query('SELECT group_id, COUNT(*) n FROM users GROUP BY group_id') as $r) {
    $userCounts[(int)$r['group_id']] = (int)$r['n'];
}
if ($editing) {
    $raw = trim((string)$editing['allowed_cats']);
    $allowedAll = ($raw === '*' || $raw === '');
    $allowedIds = $allowedAll ? [] : array_map('intval', array_filter(explode(',', $raw), 'strlen'));
} else {
    $allowedAll = true;
    $allowedIds = [];
}
admin_header('用户组', 'groups.php');
?>
<div class="group-form-wrap">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2><?= $editing ? '编辑用户组「' . e($editing['name']) . '」' : '添加用户组' ?></h2>
      <?php if ($editing): ?><a class="link" href="<?= e(admin_url('groups.php')) ?>">取消编辑</a><?php endif; ?>
    </div>
    <form method="post" action="<?= e(admin_url('groups.php')) ?>" class="form-grid" id="group-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
      <label class="field">
        <span>用户组名称</span>
        <input type="text" name="name" value="<?= e($editing['name'] ?? '') ?>" placeholder="例如：普通用户、VIP 会员" maxlength="40" required>
      </label>
      <label class="check-line">
        <input type="checkbox" name="is_default" value="1" <?= $editing ? ((int)$editing['is_default'] === 1 ? 'checked' : '') : '' ?> <?= $editing && (int)$editing['is_default'] === 1 ? 'disabled' : '' ?>>
        <span>设为默认用户组</span>
      </label>
      <?php if ($editing && (int)$editing['is_default'] === 1): ?><input type="hidden" name="is_default" value="1"><?php endif; ?>
      <div class="field">
        <div class="perm-head">
          <span>可观看的视频分类</span>
          <div class="perm-tools">
            <button type="button" class="btn btn-ghost btn-xs js-cats-all">全选</button>
            <button type="button" class="btn btn-ghost btn-xs js-cats-none">全不选</button>
          </div>
        </div>
        <div class="cat-check-grid">
          <?php if ($cats): ?>
            <?php foreach ($cats as $c): $cid = (int)$c['id']; $checked = $allowedAll || in_array($cid, $allowedIds, true); ?>
              <label class="cat-check <?= (int)$c['parent_id'] > 0 ? 'is-child' : '' ?>">
                <input type="checkbox" name="cats[]" value="<?= $cid ?>" <?= $checked ? 'checked' : '' ?>>
                <span><?= e($c['name']) ?><?php if ((int)$c['parent_id'] > 0): ?><small> · <?= e(category_name((int)$c['parent_id'])) ?></small><?php endif; ?></span>
              </label>
            <?php endforeach; ?>
          <?php else: ?>
            <p class="muted small">还没有视频分类。</p>
          <?php endif; ?>
        </div>
        <small class="hint">默认全部勾选。取消勾选某个分类后，该用户组下的用户不可观看这个分类下的视频（首页 / 分类 / 搜索 / 详情 / 播放均会被过滤或拒绝）。</small>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editing ? '保存修改' : '添加用户组' ?></button>
        <a class="btn btn-ghost" href="<?= e(admin_url('groups.php')) ?>">取消</a>
      </div>
    </form>
  </section>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head"><h2>全部用户组</h2><span class="muted">共 <?= count($groups) ?> 个</span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>用户组名称</th><th>默认</th><th>可观看分类</th><th>用户数</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php foreach ($groups as $g): ?>
        <?php
        $raw = trim((string)$g['allowed_cats']);
        if ($raw === '*' || $raw === '') {
            $catLabel = '<span class="pill pill-green">全部分类</span>';
        } else {
            $ids = array_filter(array_map('intval', explode(',', $raw)));
            if (!$ids) {
                $catLabel = '<span class="pill pill-red">无分类（禁止观看）</span>';
            } else {
                $names = [];
                foreach ($ids as $cid) {
                    $names[] = category_name($cid) ?: ('#' . $cid);
                }
                $catLabel = '<span class="pill pill-blue">' . count($ids) . ' 个分类</span> <span class="muted small" title="' . e(implode('、', $names)) . '">' . e(mb_strimwidth(implode('、', $names), 0, 46, '…')) . '</span>';
            }
        }
        ?>
        <tr>
          <td class="mono"><?= (int)$g['id'] ?></td>
          <td><strong><?= e($g['name']) ?></strong></td>
          <td><?= (int)$g['is_default'] === 1 ? '<span class="pill pill-amber">默认组</span>' : '<span class="muted">-</span>' ?></td>
          <td><?= $catLabel ?></td>
          <td><?= (int)($userCounts[(int)$g['id']] ?? 0) ?></td>
          <td class="td-actions"><div class="ops">
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('groups.php')) ?>?edit=<?= (int)$g['id'] ?>">编辑</a>
            <?php if ((int)$g['is_default'] !== 1): ?>
            <form method="post" action="<?= e(admin_url('groups.php')) ?>" class="inline-form" data-confirm="确定删除用户组「<?= e($g['name']) ?>」？组内用户将转入默认用户组。" data-confirm-title="删除用户组" data-confirm-ok="确认删除" data-confirm-danger="1">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
              <button class="btn btn-danger btn-xs" type="submit">删除</button>
            </form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php admin_footer(); ?>
