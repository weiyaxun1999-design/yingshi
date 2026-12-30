<?php
/** 前台用户注册 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
if (current_user()) {
    redirect('/');
}
$redirect = safe_redirect_target((string)($_POST['redirect'] ?? input_str('redirect', '/')));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $inviteCode = trim((string)($_POST['invite_code'] ?? ''));

    $err = '';
    $regWait = 0;
    if (!csrf_check()) {
        $err = '页面已过期，请刷新后重试';
    } elseif (($regWait = login_throttle_blocked_for('register')) > 0) {
        $err = '提交过于频繁，请 ' . max(1, (int)ceil($regWait / 60)) . ' 分钟后再试';
    } elseif (($e1 = validate_username($username)) !== '') {
        $err = $e1;
    } elseif (($e2 = validate_password($password)) !== '') {
        $err = $e2;
    } elseif ($password !== $password2) {
        $err = '两次输入的密码不一致';
    } elseif ($inviteCode === '') {
        $err = '请填写邀请码';
    } elseif (user_username_taken($username)) {
        $err = '该用户名已被注册，请更换';
    }

    $inv = null;
    if ($err === '') {
        $inv = invite_find($inviteCode);
        if (!$inv || !invite_is_usable($inv)) {
            $err = '邀请码无效、已停用或使用次数已用完';
        }
    }
    if ($err !== '') {
        if ($regWait === 0 && (mb_strpos($err, '邀请码') !== false || mb_strpos($err, '已被注册') !== false)) {
            login_throttle_fail('register');
        }
        flash('err', $err);
    } else {
        $pdo = db();
        $group = default_user_group();
        try {
            $pdo->beginTransaction();
            // 事务内再次校验邀请码余量
            $st = $pdo->prepare('SELECT * FROM invite_codes WHERE id = ? FOR UPDATE');
            $st->execute([(int)$inv['id']]);
            $invRow = $st->fetch();
            if (!$invRow || !invite_is_usable($invRow)) {
                $pdo->rollBack();
                flash('err', '邀请码无效、已停用或使用次数已用完');
            } else {
                // 邀请码指定了用户组则使用该用户组，否则用默认用户组
                $regGroupId = (int)($group['id'] ?? 0);
                $invGid = (int)($invRow['group_id'] ?? 0);
                if ($invGid > 0) {
                    $gst = $pdo->prepare('SELECT id FROM user_groups WHERE id = ? AND is_guest = 0 LIMIT 1');
                    $gst->execute([$invGid]);
                    $gidOk = (int)$gst->fetchColumn();
                    if ($gidOk > 0) {
                        $regGroupId = $gidOk;
                    }
                }
                $st = $pdo->prepare('INSERT INTO users(username, password_hash, password_plain, group_id, status, expires_at, invite_code, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)');
                $st->execute([
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    user_password_plain_store($password),
                    $regGroupId,
                    1,
                    user_expiry_default(),
                    (string)$invRow['code'],
                    time(),
                    time(),
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE invite_codes SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$invRow['id']]);
                $pdo->commit();
                user_login_session(['id' => $newId]);
                flash('ok', '注册成功，已自动登录，欢迎加入' . $siteName);
                redirect($redirect);
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (strpos($ex->getMessage(), 'Duplicate') !== false) {
                flash('err', '该用户名已被注册，请更换');
            } else {
                flash('err', '注册失败，请稍后重试');
            }
        }
    }
}
$pageTitle = '用户注册 - ' . $siteName;
$navActive = '';
include __DIR__ . '/header.php';
?>
<div class="container auth-wrap">
  <section class="auth-card">
    <div class="auth-head">
      <span class="auth-badge">新用户注册</span>
      <h1>创建账号</h1>
      <p>用户名 3~10 位（支持中文、字母、数字、_、-）；密码至少 6 位；必须填写邀请码。</p>
    </div>
    <form method="post" action="<?= e(front_url('register')) ?>" class="auth-form">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <label class="auth-field">
        <span>用户名</span>
        <input type="text" name="username" value="<?= e((string)($_POST['username'] ?? '')) ?>" placeholder="3~10 位，支持中文" maxlength="10" autocomplete="username" required autofocus>
      </label>
      <label class="auth-field">
        <span>密码</span>
        <input type="password" name="password" placeholder="至少 6 位，字母/数字/符号任意组合" maxlength="64" autocomplete="new-password" required>
      </label>
      <label class="auth-field">
        <span>确认密码</span>
        <input type="password" name="password2" placeholder="请再次输入密码" maxlength="64" autocomplete="new-password" required>
      </label>
      <label class="auth-field">
        <span>邀请码 <em>必填</em></span>
        <input type="text" name="invite_code" value="<?= e((string)($_POST['invite_code'] ?? '')) ?>" placeholder="请输入管理员提供的邀请码" maxlength="40" required>
      </label>
      <button class="btn btn-primary btn-lg btn-block" type="submit">注册并登录</button>
    </form>
    <p class="auth-foot">已有账号？<a href="<?= e(front_url('login', $redirect !== '/' ? ['redirect' => $redirect] : [])) ?>">直接登录</a></p>
  </section>
</div>
<?php include __DIR__ . '/footer.php'; ?>
