<?php
/** 后台：添加 / 编辑用户 */
require __DIR__ . '/inc.php';
$pdo = db();
$id = input_int('id', 0);
$user = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $user = $st->fetch() ?: null;
    if (!$user) {
        flash('err', '用户不存在');
        redirect(admin_url('users.php'));
    }
}
$groups = array_values(array_filter(user_groups(true), static fn($g) => (int)($g['is_guest'] ?? 0) !== 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $groupId = input_int('group_id', (int)(default_user_group()['id'] ?? 0));
    $status = input_int('status', 1) ? 1 : 0;
    $maxDevices = max(1, min(50, input_int('max_devices', 2)));
    $inviteCode = clean_text(input_str('invite_code'), 40);
    $kick = input_str('kick') === '1';
    // 账号到期时间（默认一年后；编辑时留空保持原到期时间，新用户留空给一年）
    $expiresRaw = trim((string)($_POST['expires_at'] ?? ''));
    if ($expiresRaw !== '') {
        $expiresTs = strtotime(str_replace('T', ' ', $expiresRaw));
        $expiresAt = $expiresTs !== false ? (int)$expiresTs : -1;
    } else {
        $expiresAt = $user ? (int)($user['expires_at'] ?? 0) : 0;
        if ($expiresAt <= 0) {
            $expiresAt = user_expiry_default();
        }
    }

    $err = '';
    if (($e1 = validate_username($username)) !== '') {
        $err = $e1;
    } elseif ($user && $password === '') {
        // 编辑时密码留空表示不修改
    } elseif (($e2 = validate_password($password)) !== '') {
        $err = $e2;
    } elseif (user_username_taken($username, $id)) {
        $err = '该用户名已被占用';
    }
    if ($err === '' && $expiresAt <= 0) {
        $err = '到期时间格式不正确，请重新选择';
    }
    if ($err === '') {
        $gsel = user_group_find($groupId);
        if (!$gsel || (int)($gsel['is_guest'] ?? 0) === 1) {
            $groupId = (int)(default_user_group()['id'] ?? 0);
        }
    }
    if ($err !== '') {
        flash('err', $err);
    } else {
        if ($user) {
            $sql = 'UPDATE users SET username = ?, group_id = ?, status = ?, expires_at = ?, max_devices = ?, invite_code = ?, updated_at = ?';
            $params = [$username, $groupId, $status, $expiresAt, $maxDevices, $inviteCode, time()];
            $resetToken = false;
            if ($password !== '') {
                $sql .= ', password_hash = ?';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
                $resetToken = true;
            }
            $sql .= ' WHERE id = ?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);
            if ($status === 0 || $kick || $resetToken) {
                user_kick($id);
            } else {
                // 调小最大设备数时，立即按新上限清理多余的旧会话
                $st = $pdo->prepare('SELECT id FROM user_sessions WHERE user_id = ? AND expires_at > ? ORDER BY created_at ASC, id ASC');
                $st->execute([$id, time()]);
                $active = $st->fetchAll(PDO::FETCH_COLUMN);
                $needRemove = count($active) - $maxDevices;
                if ($needRemove > 0) {
                    $remove = array_map('intval', array_slice($active, 0, $needRemove));
                    $ph = implode(',', array_fill(0, count($remove), '?'));
                    $pdo->prepare("DELETE FROM user_sessions WHERE id IN ($ph)")->execute($remove);
                }
            }
            flash('ok', '用户已更新' . ($resetToken || $status === 0 || $kick ? '，原登录已失效' : ''));
        } else {
            $pdo->prepare('INSERT INTO users(username, password_hash, group_id, status, expires_at, max_devices, invite_code, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $groupId, $status, $expiresAt, $maxDevices, $inviteCode, time(), time()]);
            flash('ok', '用户已添加');
        }
        redirect(admin_url('users.php'));
    }
}

$isEdit = (bool)$user;
$val = function (string $k, string $d = '') use ($user) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k])) {
        return (string)$_POST[$k];
    }
    return $user ? (string)($user[$k] ?? $d) : $d;
};
$curGroup = (int)$val('group_id', (string)(default_user_group()['id'] ?? 0));
$groupAllowedId = 0;
foreach ($groups as $g) {
    if ((int)$g['id'] === $curGroup) {
        $groupAllowedId = $curGroup;
        break;
    }
}
if ($groupAllowedId === 0) {
    $curGroup = (int)(default_user_group()['id'] ?? 0);
}
$expiresValTs = 0;
$expiresRawVal = $val('expires_at', '');
if ($expiresRawVal !== '') {
    $expiresValTs = (int)strtotime(str_replace('T', ' ', $expiresRawVal));
}
if ($expiresValTs <= 0) {
    $expiresValTs = ($isEdit && (int)($user['expires_at'] ?? 0) > 0) ? (int)$user['expires_at'] : user_expiry_default();
}
$expiresVal = date('Y-m-d\TH:i', $expiresValTs);
admin_header($isEdit ? '编辑用户' : '添加用户', 'users.php');
?>
<section class="panel-card" style="max-width:760px">
  <div class="panel-card-head">
    <h2><?= $isEdit ? '编辑用户「' . e($user['username']) . '」' : '添加用户' ?></h2>
    <a class="link" href="<?= e(admin_url('users.php')) ?>">返回用户列表</a>
  </div>
  <form method="post" action="<?= e(admin_url('user_edit.php')) ?><?= $isEdit ? '?id=' . (int)$id : '' ?>" class="form-grid">
    <?= csrf_field() ?>
    <div class="form-row-2">
      <label class="field">
        <span>用户名</span>
        <input type="text" name="username" value="<?= e($val('username', $isEdit ? $user['username'] : '')) ?>" maxlength="10" required>
        <small class="hint">3~10 位，支持中文、字母、数字、下划线、短横线</small>
      </label>
      <label class="field">
        <span><?= $isEdit ? '重置密码（留空则不修改）' : '密码' ?></span>
        <input type="text" name="password" value="" maxlength="64" autocomplete="off" placeholder="<?= $isEdit ? '留空保持原密码' : '至少 6 位，任意组合' ?>" <?= $isEdit ? '' : 'required' ?>>
        <small class="hint">至少 6 位，字母 / 数字 / 符号任意组合</small>
      </label>
    </div>
    <div class="form-row-2">
      <label class="field">
        <span>用户组</span>
        <select name="group_id">
          <?php foreach ($groups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= $curGroup === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?><?= (int)$g['is_default'] === 1 ? '（默认）' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <small class="hint">用户组决定该用户可观看哪些视频分类，可在「用户组」页面管理</small>
      </label>
      <label class="field">
        <span>状态</span>
        <select name="status">
          <option value="1" <?= $val('status', '1') === '1' ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= $val('status', '1') === '0' ? 'selected' : '' ?>>停用（禁止登录）</option>
        </select>
      </label>
    </div>
    <div class="form-row-3">
      <label class="field">
        <span>账号到期时间</span>
        <input type="datetime-local" name="expires_at" value="<?= e($expiresVal) ?>" required>
        <small class="hint">默认一年后到期；到期后该账号无法登录（已登录设备也会失效），可在到期前修改续期</small>
      </label>
      <label class="field">
        <span>最大登录设备数</span>
        <input type="number" name="max_devices" value="<?= e($val('max_devices', '2')) ?>" min="1" max="50" required>
        <small class="hint">允许该账号同时在线的设备数量，默认 2；超出上限时最早登录的设备会自动下线</small>
      </label>
      <div class="field">
        <span>当前在线设备</span>
        <div class="rec-status">
          <?php if ($isEdit): ?>
            <span class="pill pill-blue"><?= user_active_session_count((int)$user['id']) ?> 台在线</span>
            <span class="muted small">上限 <?= (int)($user['max_devices'] ?? 2) ?> 台</span>
          <?php else: ?>
            <span class="muted small">新用户默认 2 台设备</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <label class="field">
      <span>邀请码（记录来源，可留空）</span>
      <input type="text" name="invite_code" value="<?= e($val('invite_code', '')) ?>" maxlength="40" placeholder="该用户注册时使用的邀请码">
    </label>
    <?php if ($isEdit): ?>
      <label class="check-line"><input type="checkbox" name="kick" value="1"> <span>保存后强制该用户下线（原设备登录立即失效）</span></label>
      <div class="user-meta-grid">
        <div><span>注册时间</span><strong><?= (int)$user['created_at'] > 0 ? e(date('Y-m-d H:i:s', (int)$user['created_at'])) : '-' ?></strong></div>
        <div><span>最近登录</span><strong><?= (int)$user['last_login_at'] > 0 ? e(date('Y-m-d H:i:s', (int)$user['last_login_at'])) : '从未登录' ?></strong></div>
        <div><span>最近登录 IP</span><strong class="mono"><?= e($user['last_login_ip'] ?: '-') ?></strong></div>
        <div><span>登录到期</span><strong><?= (int)$user['token_expires'] > time() ? e(date('Y-m-d H:i:s', (int)$user['token_expires'])) : '未登录 / 已失效' ?></strong></div>
        <div><span>账号到期</span><strong><?= (int)($user['expires_at'] ?? 0) > 0 ? e(date('Y-m-d H:i', (int)$user['expires_at'])) . (user_is_expired($user) ? '（已到期）' : '') : '永久' ?></strong></div>
        <div class="wide"><span>最近登录设备（UA）</span><strong class="small"><?= e($user['last_login_ua'] ?: '-') ?></strong></div>
      </div>
    <?php endif; ?>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $isEdit ? '保存修改' : '添加用户' ?></button>
      <a class="btn btn-ghost" href="<?= e(admin_url('users.php')) ?>">取消</a>
    </div>
  </form>
</section>
<?php admin_footer(); ?>
