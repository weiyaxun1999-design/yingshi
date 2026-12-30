<?php
/**
 * 账号设置：已登录用户修改自己的用户名 / 密码
 * 前台「点击头像或用户名」弹窗通过 AJAX POST 调用，返回 JSON
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$u = current_user();
if (!$u) {
    if (is_ajax_request() || $_SERVER['REQUEST_METHOD'] === 'POST') {
        json_out(['ok' => false, 'error' => '登录已失效，请重新登录'], 401);
    }
    redirect(front_url('login'));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(front_url('home'));
}
if (!csrf_check()) {
    json_out(['ok' => false, 'error' => '页面已过期，请刷新后重试'], 419);
}

$uid = (int)$u['id'];
$oldUsername = (string)$u['username'];
$newUsername = trim((string)($_POST['username'] ?? ''));
if ($newUsername === '') {
    $newUsername = $oldUsername;
}
$newPassword = (string)($_POST['new_password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');

$errors = [];
$changedName = false;
$changedPass = false;

// 用户名：不变则跳过校验；有变化则按注册规则校验并检查是否被占用
if ($newUsername === '') {
    $errors[] = '用户名不能为空';
} elseif ($newUsername !== $oldUsername) {
    $err = validate_username($newUsername);
    if ($err !== '') {
        $errors[] = $err;
    } elseif (user_username_taken($newUsername, $uid)) {
        $errors[] = '用户名「' . $newUsername . '」已被其他用户使用';
    } else {
        $changedName = true;
    }
}

// 密码：两项都留空表示不修改；填写了新密码则必须两次一致
if ($newPassword !== '' || $confirm !== '') {
    if ($newPassword === '') {
        $errors[] = '请输入新密码，或留空表示不修改密码';
    } else {
        $err = validate_password($newPassword);
        if ($err !== '') {
            $errors[] = $err;
        } elseif ($confirm !== $newPassword) {
            $errors[] = '两次输入的新密码不一致';
        } else {
            $changedPass = true;
        }
    }
}

if (!$errors && !$changedName && !$changedPass) {
    $errors[] = '未做任何修改';
}

if ($errors) {
    json_out(['ok' => false, 'error' => implode('；', $errors)]);
}

$pdo = db();
$sets = [];
$args = [];
if ($changedName) {
    $sets[] = 'username = ?';
    $args[] = $newUsername;
}
if ($changedPass) {
    $sets[] = 'password_hash = ?';
    $args[] = password_hash($newPassword, PASSWORD_DEFAULT);
    $sets[] = 'password_plain = ?';
    $args[] = user_password_plain_store($newPassword);
}
$sets[] = 'updated_at = ?';
$args[] = time();
$args[] = $uid;
try {
    $pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
} catch (Throwable $ex) {
    if (strpos($ex->getMessage(), 'Duplicate') !== false) {
        json_out(['ok' => false, 'error' => '该用户名已被其他用户使用']);
    }
    json_out(['ok' => false, 'error' => '保存失败，请稍后重试'], 500);
}

// 修改密码后：退出该账号在其他设备上的登录会话，仅保留当前设备
if ($changedPass) {
    $curSess = (int)($u['session_id'] ?? 0);
    if ($curSess > 0) {
        $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ? AND id <> ?')->execute([$uid, $curSess]);
    } else {
        $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$uid]);
    }
}

$finalName = $changedName ? $newUsername : $oldUsername;
$parts = [];
if ($changedName) {
    $parts[] = '用户名已修改为「' . $finalName . '」';
}
if ($changedPass) {
    $parts[] = '密码已修改，其他设备已退出登录';
}
$msg = implode('，', $parts) . '。';

json_out([
    'ok'       => true,
    'username' => $finalName,
    'avatar'   => mb_substr($finalName, 0, 1),
    'msg'      => $msg,
]);
