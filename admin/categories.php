<?php
/** 分类管理 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'save') {
        $ajax = is_ajax_request();
        $id = input_int('id');
        $name = clean_text(input_str('name'), 60);
        $parentId = input_int('parent_id');
        $sort = input_int('sort');
        // 顶部导航显示状态已移至「页面布局」管理：本页不提交 is_nav 时保留原值（新分类默认不显示）
        $hasNavInput = array_key_exists('is_nav', $_POST);
        $isNavInput = $hasNavInput && input_str('is_nav') === '1' ? 1 : 0;
        $isNav = 0;
        $saveFail = function (string $msg) use ($ajax) {
            if ($ajax) {
                json_out(['ok' => false, 'msg' => $msg]);
            }
            flash('err', $msg);
            redirect(admin_url('categories.php'));
        };
        if ($name === '') {
            $saveFail('分类名称不能为空');
        } elseif ($parentId === $id && $id > 0) {
            $saveFail('父级分类不能选择自己');
        }
        // 防环：父级不能是自己的子孙
        if ($parentId > 0 && $id > 0) {
            $cats = category_map();
            $cur = $parentId;
            $guard = 0;
            while ($cur > 0 && $guard++ < 50) {
                if ($cur === $id) {
                    if ($ajax) {
                        json_out(['ok' => false, 'msg' => '父级分类不能选择自己的子分类']);
                    }
                    flash('err', '父级分类不能选择自己的子分类');
                    redirect(admin_url('categories.php'));
                }
                $cur = (int)($cats[$cur]['parent_id'] ?? 0);
            }
        }
        if ($id > 0) {
            $existing = find_category($id);
            $oldParentId = (int)($existing['parent_id'] ?? 0);
            $isNav = $hasNavInput ? $isNavInput : (int)($existing['is_nav'] ?? 0);
            // 迁移前先取当前分类 + 所有子分类的 ID（移动后树结构会变）
            $subtreeIds = category_subtree_ids($id);
            $movedVideos = 0;
            $movedBindings = 0;
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE categories SET name=?, parent_id=?, is_nav=?, sort=? WHERE id=?')->execute([$name, $parentId, $isNav, $sort, $id]);
                // 分类被移动到其他分类的下级后：该分类（含其所有子分类）下的影视数据与采集源绑定一并迁移到新的父分类
                if ($parentId > 0 && $parentId !== $oldParentId) {
                    $ph = implode(',', array_fill(0, count($subtreeIds), '?'));
                    $st = $pdo->prepare("UPDATE videos SET category_id = ? WHERE category_id IN ($ph)");
                    $st->execute(array_merge([$parentId], $subtreeIds));
                    $movedVideos = $st->rowCount();
                    $sb = $pdo->prepare("UPDATE source_categories SET local_category_id = ? WHERE local_category_id IN ($ph)");
                    $sb->execute(array_merge([$parentId], $subtreeIds));
                    $movedBindings = $sb->rowCount();
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[categories/save] ' . $e->getMessage());
                $saveFail('保存失败，请稍后重试');
            }
            $msg = '分类已更新';
            if ($parentId > 0 && $parentId !== $oldParentId && ($movedVideos > 0 || $movedBindings > 0)) {
                $msg = '分类已更新：已迁移 ' . $movedVideos . ' 部影视数据' . ($movedBindings > 0 ? '、' . $movedBindings . ' 个采集源绑定' : '') . '到「' . category_name($parentId) . '」';
            }
            $newId = $id;
        } else {
            $isNav = $hasNavInput ? $isNavInput : 0;
            $pdo->prepare('INSERT INTO categories(name, parent_id, is_nav, sort, created_at) VALUES(?,?,?,?,?)')->execute([$name, $parentId, $isNav, $sort, time()]);
            $msg = '分类已添加';
            $newId = (int)$pdo->lastInsertId();
            category_append_to_restricted_groups($newId);
        }
        all_categories(true);
        if ($ajax) {
            $depth = 0;
            $curP = $parentId;
            $guardP = 0;
            $catMap = category_map();
            while ($curP > 0 && $guardP++ < 100 && isset($catMap[$curP])) {
                $depth++;
                $curP = (int)$catMap[$curP]['parent_id'];
            }
            // 受影响分类的最新绑定数 + 全部分类影片数（含子孙汇总，供前端原地刷新「影片数」列）
            $affected = array_values(array_unique(array_merge([$newId, $parentId], $subtreeIds ?? [$newId])));
            $affected = array_values(array_filter($affected, static fn($x) => (int)$x > 0));
            $bindsNow = [];
            $directNow = category_video_direct_counts();
            $countsNow = category_video_counts_inclusive($directNow);
            if ($affected) {
                $phA = implode(',', array_fill(0, count($affected), '?'));
                $stB = $pdo->prepare("SELECT local_category_id, COUNT(*) FROM source_categories WHERE local_category_id IN ($phA) GROUP BY local_category_id");
                $stB->execute($affected);
                foreach ($stB->fetchAll(PDO::FETCH_NUM) as $r) { $bindsNow[(int)$r[0]] = (int)$r[1]; }
                foreach ($affected as $aid) {
                    if (!isset($bindsNow[$aid])) { $bindsNow[$aid] = 0; }
                }
            }
            json_out([
                'ok'   => true,
                'msg'  => $msg,
                'moved_videos' => $movedVideos ?? 0,
                'moved_bindings' => $movedBindings ?? 0,
                'counts' => $countsNow,
                'direct_counts' => $directNow,
                'bind_counts' => $bindsNow,
                'cat'  => [
                    'id'          => $newId,
                    'name'        => $name,
                    'parent_id'   => $parentId,
                    'parent_name' => $parentId > 0 ? category_name($parentId) : '',
                    'depth'       => $depth,
                    'is_nav'      => $isNav,
                    'sort'        => $sort,
                ],
            ]);
        }
        flash('ok', $msg);
    } elseif ($action === 'toggle_nav') {
        $id = input_int('id');
        $pdo->prepare('UPDATE categories SET is_nav = 1 - is_nav WHERE id = ?')->execute([$id]);
        all_categories(true);
        flash('ok', '顶部导航显示状态已切换');
    } elseif ($action === 'delete') {
        $ajax = is_ajax_request();
        $catFail = function (string $msg) use ($ajax) {
            if ($ajax) {
                json_out(['ok' => false, 'msg' => $msg]);
            }
            flash('err', $msg);
            redirect(admin_url('categories.php'));
        };
        $id = input_int('id');
        $mode = input_str('mode');
        $targetId = input_int('target_id');
        $cat = find_category($id);
        if (!$cat) {
            $catFail('分类不存在');
        }
        if (!in_array($mode, ['move', 'purge'], true)) {
            $catFail('删除分类前必须二选一：迁移影片到其他分类，或删除影片并解绑采集源');
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE category_id = ?');
        $st->execute([$id]);
        $n = (int)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ?');
        $st->execute([$id]);
        $children = (int)$st->fetchColumn();
        if ($children > 0) {
            $catFail('该分类下还有子分类，请先删除或迁移子分类后再删除');
        }
        if ($mode === 'move') {
            $target = $targetId > 0 ? find_category($targetId) : null;
            if (!$target || $targetId === $id) {
                $catFail('请选择要迁移到的目标分类（不能是当前分类本身）');
            }
            $targetName = (string)$target['name'];
            $pdo->beginTransaction();
            try {
                $u1 = $pdo->prepare('UPDATE videos SET category_id = ? WHERE category_id = ?');
                $u1->execute([$targetId, $id]);
                $moved = $u1->rowCount();
                $u2 = $pdo->prepare('UPDATE source_categories SET local_category_id = ? WHERE local_category_id = ?');
                $u2->execute([$targetId, $id]);
                $rebound = $u2->rowCount();
                $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $catFail('删除失败：' . $e->getMessage());
            }
            all_categories(true);
            $msg = "分类「{$cat['name']}」已删除：{$moved} 部影片已迁移到「{$targetName}」，{$rebound} 个采集源分类已改绑到「{$targetName}」";
            if ($ajax) {
                $delDirect = category_video_direct_counts();
                json_out(['ok' => true, 'msg' => $msg, 'id' => $id, 'mode' => 'move', 'target_id' => $targetId, 'moved' => $moved, 'rebound' => $rebound, 'parent_id' => (int)$cat['parent_id'], 'counts' => category_video_counts_inclusive($delDirect), 'direct_counts' => $delDirect]);
            }
            flash('ok', $msg);
        } else {
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare('SELECT id FROM videos WHERE category_id = ?');
                $st->execute([$id]);
                $vids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
                if ($vids) {
                    delete_videos_by_ids($pdo, $vids);
                }
                $u = $pdo->prepare('UPDATE source_categories SET local_category_id = 0 WHERE local_category_id = ?');
                $u->execute([$id]);
                $unbound = $u->rowCount();
                $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $catFail('删除失败：' . $e->getMessage());
            }
            all_categories(true);
            $delN = count($vids);
            $msg = "分类「{$cat['name']}」已删除：{$delN} 部影片数据已删除，{$unbound} 个采集源分类已解绑（后续采集会跳过）";
            if ($ajax) {
                $delDirect = category_video_direct_counts();
                json_out(['ok' => true, 'msg' => $msg, 'id' => $id, 'mode' => 'purge', 'deleted' => $delN, 'unbound' => $unbound, 'parent_id' => (int)$cat['parent_id'], 'counts' => category_video_counts_inclusive($delDirect), 'direct_counts' => $delDirect]);
            }
            flash('ok', $msg);
        }
    }
    redirect(admin_url('categories.php'));
}

$maxSort = (int)$pdo->query('SELECT COALESCE(MAX(sort), 0) FROM categories')->fetchColumn();
// 影片数：分类自身 + 所有子孙分类的影片总数；删除弹窗里仍使用仅直属影片数
$directCounts = admin_stats_cached('category_video_direct_counts', 60);
$counts = category_video_counts_inclusive($directCounts);
$bindCounts = [];
foreach ($pdo->query('SELECT local_category_id, COUNT(*) AS n FROM source_categories WHERE local_category_id > 0 GROUP BY local_category_id') as $row) {
    $bindCounts[(int)$row['local_category_id']] = (int)$row['n'];
}
$childCounts = [];
foreach ($pdo->query('SELECT parent_id, COUNT(*) AS n FROM categories WHERE parent_id > 0 GROUP BY parent_id') as $row) {
    $childCounts[(int)$row['parent_id']] = (int)$row['n'];
}
$cats = all_categories();
admin_header('分类管理', 'categories.php');
?>
<div class="bento bento-2col">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>添加分类</h2>
    </div>
    <form method="post" action="<?= e(admin_url('categories.php')) ?>" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="0">
      <label class="field"><span>分类名称</span><input type="text" name="name" value="" required maxlength="60" placeholder="例如：电影 / 连续剧 / 动漫"></label>
      <div class="form-row-2">
        <label class="field"><span>父级分类</span>
          <select name="parent_id">
            <?= category_options_html(0, '顶级分类', true) ?>
          </select>
        </label>
        <label class="field"><span>排序（越小越靠前）</span><input type="number" name="sort" value="<?= $maxSort + 1 ?>"></label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">添加分类</button>
      </div>
    </form>
  </section>
  <section class="panel-card">
    <div class="panel-card-head"><h2>分类说明</h2></div>
    <div class="guide-list">
      <div class="guide-item"><span class="guide-num">1</span><div><strong>顶部导航</strong><p>顶部导航显示开关已移至「页面布局 → 顶部导航」统一管理（顶级分类与子分类均可显示）；排序值决定导航顺序。</p></div></div>
      <div class="guide-item"><span class="guide-num">2</span><div><strong>同名复用</strong><p>不同采集源的同名分类会绑定到同一个本地分类，影片自动合并。</p></div></div>
      <div class="guide-item"><span class="guide-num">3</span><div><strong>安全删除</strong><p>分类下存在影片或子分类时无法删除，避免误删数据。</p></div></div>
      <div class="guide-item"><span class="guide-num">4</span><div><strong>归类迁移</strong><p>编辑分类把它的父级改为其他分类后，该分类及其所有子分类下的影视数据、采集源绑定会一并迁移到新的父分类。</p></div></div>
    </div>
  </section>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head"><h2>全部分类</h2><span class="muted" id="cat-total">共 <?= count($cats) ?> 个</span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>分类名称</th><th>父级分类</th><th>排序</th><th>影片数</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php
      // 按父子层级深度优先展示：所有子分类都紧跟在其父分类下面（多级子分类逐级缩进）
      $renderCatRow = function (array $c, int $depth, int $tone = 1, bool $alt = false) use (&$renderCatRow, $counts, $directCounts, $bindCounts, $childCounts) {
          $cid = (int)$c['id'];
          $pid = (int)$c['parent_id'];
          $navOn = (int)($c['is_nav'] ?? 1) === 1;
          $hasKids = !empty($c['children']);
          $rowClass = 'cat-row cat-tone-' . $tone . ' cat-d' . min($depth, 6);
          if ($alt && $depth > 0) {
              $rowClass .= ' cat-alt';
          }
          if ($depth > 0) {
              $rowClass .= ' is-row-hidden';
          }
          ?>
        <tr data-cat-id="<?= $cid ?>" data-depth="<?= $depth ?>" data-parent-id="<?= $pid ?>" class="<?= $rowClass ?>">
          <td class="mono"><?= $cid ?></td>
          <td>
            <?php if ($depth > 0): ?><span class="tree-indent" style="margin-left:<?= ($depth - 1) * 18 ?>px">└</span><?php endif; ?>
            <?php if ($hasKids): ?>
              <button type="button" class="cat-toggle js-cat-toggle" data-id="<?= $cid ?>" aria-expanded="false" aria-label="展开子分类" title="展开 / 收起子分类"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>
            <?php else: ?>
              <span class="cat-toggle-space" aria-hidden="true"></span>
            <?php endif; ?>
            <strong><?= e($c['name']) ?></strong>
          </td>
          <td><?= $pid > 0 ? e(category_name($pid)) : '<span class="cat-top-label">顶级</span>' ?></td>
          <td><?= (int)$c['sort'] ?></td>
          <td><?= $counts[$cid] ?? 0 ?></td>
          <td class="td-actions">
            <div class="ops">
              <button type="button" class="btn btn-ghost btn-xs js-cat-edit" data-id="<?= $cid ?>" data-name="<?= e($c['name']) ?>" data-parent="<?= $pid ?>" data-sort="<?= (int)$c['sort'] ?>" data-is-nav="<?= (int)($c['is_nav'] ?? 1) ?>" data-children="<?= (int)($childCounts[$cid] ?? 0) ?>">编辑</button>
              <button type="button" class="btn btn-danger btn-xs js-cat-del" data-id="<?= $cid ?>" data-name="<?= e($c['name']) ?>" data-videos="<?= (int)($directCounts[$cid] ?? 0) ?>" data-bindings="<?= (int)($bindCounts[$cid] ?? 0) ?>" data-children="<?= (int)($childCounts[$cid] ?? 0) ?>">删除</button>
            </div>
          </td>
        </tr>
          <?php
          if ($hasKids) {
              foreach (array_values($c['children']) as $k => $ch) {
                  $renderCatRow($ch, $depth + 1, $tone, ($k % 2) === 1);
              }
          }
      };
      foreach (array_values(category_tree()) as $rootIdx => $rootCat) {
          $renderCatRow($rootCat, 0, ($rootIdx % 5) + 1, false);
      }
      ?>
      </tbody>
    </table>
  </div>
</section>
<!-- 编辑分类：二级弹窗 -->
<div class="modal-mask" id="cat-edit-modal" hidden>
  <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="cat-edit-title">
    <div class="modal-head">
      <div>
        <h3 id="cat-edit-title">编辑分类</h3>
        <p class="modal-sub">修改分类名称、父级分类与排序；保存后立即生效（顶部导航开关在「页面布局」中设置）。把分类移动到其他分类的下级后，该分类及其子分类下的所有影视数据与采集源绑定会自动迁移到新的父分类。</p>
      </div>
      <button type="button" class="modal-x" id="cat-edit-close" aria-label="关闭弹窗">×</button>
    </div>
    <form method="post" action="<?= e(admin_url('categories.php')) ?>" class="form-grid" id="cat-edit-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="cat-edit-id" value="0">
      <label class="field"><span>分类名称</span><input type="text" name="name" id="cat-edit-name" value="" required maxlength="60" placeholder="例如：电影 / 连续剧 / 动漫"></label>
      <div class="form-row-2">
        <div class="field"><span>父级分类</span>
          <select name="parent_id" id="cat-edit-parent">
            <option value="0" data-parent="0">顶级分类</option>
            <?php
            $walkEdit = function (array $nodes, int $depth) use (&$walkEdit) {
                foreach ($nodes as $c) {
                    $prefix = $depth > 0 ? str_repeat('　', $depth) . '└ ' : '';
                    echo '<option value="' . (int)$c['id'] . '" data-parent="' . (int)$c['parent_id'] . '">' . $prefix . e($c['name']) . '</option>';
                    if (!empty($c['children'])) {
                        $walkEdit($c['children'], $depth + 1);
                    }
                }
            };
            $walkEdit(category_tree(), 0);
            ?>
          </select>
          <small class="hint">父级不能选择当前分类自己或其子分类；支持输入关键词搜索</small>
        </div>
        <label class="field"><span>排序（越小越靠前）</span><input type="number" name="sort" id="cat-edit-sort" value="0"></label>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="cat-edit-cancel">取消</button>
        <button type="submit" class="btn btn-primary">保存修改</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-mask" id="cat-del-modal" hidden>
  <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="cat-del-title">
    <h3 id="cat-del-title">删除分类</h3>
    <p class="modal-desc">确定要删除分类「<strong id="cat-del-name"></strong>」吗？请选择处理方式（<b>必须二选一</b>）：</p>
    <div class="del-blockers" id="cat-del-blockers" hidden></div>
    <form method="post" action="<?= e(admin_url('categories.php')) ?>" id="cat-del-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" id="cat-del-id" value="0">
      <input type="hidden" name="mode" id="cat-del-mode" value="">
      <input type="hidden" name="target_id" id="cat-del-target" value="">
      <label class="del-option" data-mode="move">
        <input type="radio" name="cat_del_pick" value="move">
        <div class="del-option-body">
          <strong>① 删除分类，迁移影片到其他分类</strong>
          <p>该分类下 <b id="cat-del-videos-move">0</b> 部影片移动到所选分类；绑定到该分类的 <b id="cat-del-bind-move">0</b> 个采集源分类也会改绑到所选分类，后续采集仍正常入库。</p>
          <div class="del-target-row">
            <span>迁移到：</span>
            <select id="cat-del-target-select" disabled>
              <option value="">请选择目标分类</option>
              <?= category_options_html() ?>
            </select>
          </div>
        </div>
      </label>
      <label class="del-option" data-mode="purge">
        <input type="radio" name="cat_del_pick" value="purge">
        <div class="del-option-body">
          <strong>② 删除分类，删除影片并解绑采集源</strong>
          <p>永久删除该分类下的 <b id="cat-del-videos-purge">0</b> 部影片数据（不可恢复）；同时解绑绑定到该分类的 <b id="cat-del-bind-purge">0</b> 个采集源分类，后续采集会跳过这些远程分类。</p>
        </div>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="cat-del-cancel">取消</button>
        <button type="submit" class="btn btn-danger" id="cat-del-confirm" disabled>确认删除</button>
      </div>
    </form>
  </div>
</div>
<?php admin_footer(); ?>
