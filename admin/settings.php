<?php
/** 系统设置 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'logo_reset') {
        save_settings(['site_logo' => '']);
        flash('ok', '已恢复默认 Logo 与标签图标');
        redirect(admin_url('settings.php'));
    }
    if ($action === 'site') {
        // Logo 上传：修改 Logo 的同时自动同步网站标签图标（favicon）
        if (!empty($_FILES['logo_file']['tmp_name']) && is_uploaded_file($_FILES['logo_file']['tmp_name'])) {
            $file = $_FILES['logo_file'];
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            $allow = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico'];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                flash('err', 'Logo 上传失败（错误码 ' . (int)$file['error'] . '）');
                redirect(admin_url('settings.php'));
            }
            if (!in_array($ext, $allow, true)) {
                flash('err', 'Logo 仅支持 png / jpg / jpeg / webp / gif / ico 格式（不支持 SVG）');
                redirect(admin_url('settings.php'));
            }
            if ((int)$file['size'] > 2 * 1024 * 1024 || (int)$file['size'] <= 0) {
                flash('err', 'Logo 文件不能超过 2MB');
                redirect(admin_url('settings.php'));
            }
            // 校验真实文件内容，防止伪装成图片的脚本文件
            $tmpPath = (string)$file['tmp_name'];
            $mimeMap = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];
            $okImage = false;
            if ($ext === 'ico') {
                $head = (string)@file_get_contents($tmpPath, false, null, 0, 4);
                $okImage = ($head === "\x00\x00\x01\x00");
            } else {
                $info = @getimagesize($tmpPath);
                if (is_array($info) && isset($info['mime']) && ($mimeMap[$ext] ?? '') === $info['mime']) {
                    $okImage = true;
                } elseif (function_exists('finfo_open')) {
                    $fi = @finfo_open(FILEINFO_MIME_TYPE);
                    if ($fi) {
                        $mime = (string)@finfo_file($fi, $tmpPath);
                        @finfo_close($fi);
                        $okImage = (($mimeMap[$ext] ?? '') === $mime);
                    }
                }
            }
            if (!$okImage) {
                flash('err', 'Logo 文件内容与格式不符，请上传真实的图片文件');
                redirect(admin_url('settings.php'));
            }
            $uploadDir = APP_ROOT . '/assets/uploads';
            if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
                flash('err', '无法创建 uploads 目录，请检查站点目录写权限');
                redirect(admin_url('settings.php'));
            }
            // 上传目录禁止执行脚本
            $upHt = $uploadDir . '/.htaccess';
            if (!is_file($upHt)) {
                @file_put_contents($upHt, "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(?i:php[0-9]?|phtml|phar|pl|py|cgi|sh|asp|aspx|jsp|htaccess)\$\">\nRequire all denied\n</FilesMatch>\n");
            }
            $newName = 'logo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!@move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $newName)) {
                flash('err', 'Logo 保存失败，请检查 assets/uploads 目录权限');
                redirect(admin_url('settings.php'));
            }
            @chmod($uploadDir . '/' . $newName, 0644);
            save_settings(['site_logo' => '/assets/uploads/' . $newName]);
            flash('ok', 'Logo 已更新，网站顶部导航、后台 Logo 与网站标签图标（favicon）已自动同步');
        }
        save_settings([
            'site_name'        => clean_text(input_str('site_name'), 40),
            'site_sub'         => clean_text(input_str('site_sub'), 80),
            'footer_text'      => clean_text(input_str('footer_text'), 200),
            'footer_copyright' => clean_text(input_str('footer_copyright'), 200),
        ]);
        flash('ok', '站点设置已保存');
    } elseif ($action === 'api') {
        save_settings([
            'api_open'     => input_int('api_open', 1) ? '1' : '0',
            'api_pagesize' => (string)max(1, min(50, input_int('api_pagesize', 20))),
            'admin_title'  => clean_text(input_str('admin_title'), 30),
        ]);
        flash('ok', '接口与后台设置已保存');
    } elseif ($action === 'rewrite') {
        save_settings(['rewrite_enable' => input_int('rewrite_enable', 1) ? '1' : '0']);
        flash('ok', '伪静态设置已保存（当前：' . (setting('rewrite_enable', '1') === '1' ? '已开启' : '已关闭') . '）');
    } elseif ($action === 'admin_entry') {
        // 修改后台入口：重命名后台目录 + 更新设置，所有后台链接通过 admin_url() 自动跟随
        $oldEntry = admin_entry();
        $newEntry = trim(input_str('admin_entry'));
        if ($newEntry === $oldEntry) {
            flash('ok', '后台入口未变化，当前入口：/' . $oldEntry . '/');
            redirect(admin_url('settings.php'));
        }
        $entryErr = admin_entry_error($newEntry);
        if ($entryErr !== '') {
            flash('err', $entryErr);
            redirect(admin_url('settings.php'));
        }
        $oldDir = APP_ROOT . '/' . $oldEntry;
        $newDir = APP_ROOT . '/' . $newEntry;
        if (!is_dir($oldDir)) {
            flash('err', '当前后台目录不存在：/' . $oldEntry . '/，无法修改入口');
            redirect(admin_url('settings.php'));
        }
        if (file_exists($newDir)) {
            flash('err', '目标名称「' . $newEntry . '」已被占用，请更换其他后台入口名称');
            redirect(admin_url('settings.php'));
        }
        if (!@rename($oldDir, $newDir)) {
            flash('err', '修改后台入口失败：无法重命名后台目录，请检查站点根目录写权限');
            redirect(admin_url('settings.php'));
        }
        save_settings(['admin_entry' => $newEntry]);
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
        $newUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/' . $newEntry . '/';
        flash('ok', '后台入口已从 /' . $oldEntry . '/ 修改为 /' . $newEntry . '/，所有后台链接已自动更新，旧入口已失效。新后台地址：' . $newUrl);
        redirect(admin_url('settings.php'));
    } elseif ($action === 'admin_add') {
        // 添加管理员（系统允许多个管理员）
        $uname = trim(input_str('username'));
        $pass = (string)($_POST['password'] ?? '');
        $pass2 = (string)($_POST['password2'] ?? '');
        $err = '';
        if (strlen($uname) < 3 || strlen($uname) > 20) {
            $err = '管理员账号长度需为 3~20 位';
        } elseif (!preg_match('/^[A-Za-z0-9_\-]+$/', $uname)) {
            $err = '管理员账号只能包含字母、数字、下划线、短横线';
        } else {
            $st = $pdo->prepare('SELECT id FROM admins WHERE username = ?');
            $st->execute([$uname]);
            if ($st->fetchColumn()) {
                $err = '管理员账号已存在：' . $uname;
            }
        }
        if ($err === '' && (strlen($pass) < 6 || strlen($pass) > 64)) {
            $err = '管理员密码至少 6 位（最多 64 位）';
        }
        if ($err === '' && $pass !== $pass2) {
            $err = '两次输入的密码不一致';
        }
        if ($err !== '') {
            flash('err', $err);
        } else {
            $pdo->prepare('INSERT INTO admins(username, password_hash, created_at) VALUES(?,?,?)')
                ->execute([$uname, password_hash($pass, PASSWORD_DEFAULT), time()]);
            flash('ok', '管理员「' . $uname . '」已添加');
        }
        redirect(admin_url('settings.php') . '#admin-manage');
    } elseif ($action === 'admin_update') {
        // 修改管理员账号（可同时重置密码；密码留空则保持不变）
        $aid = input_int('admin_id');
        $st = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
        $st->execute([$aid]);
        $target = $st->fetch();
        $uname = trim(input_str('username'));
        $pass = (string)($_POST['password'] ?? '');
        $pass2 = (string)($_POST['password2'] ?? '');
        $err = '';
        if (!$target) {
            $err = '管理员不存在';
        } elseif (strlen($uname) < 3 || strlen($uname) > 20) {
            $err = '管理员账号长度需为 3~20 位';
        } elseif (!preg_match('/^[A-Za-z0-9_\-]+$/', $uname)) {
            $err = '管理员账号只能包含字母、数字、下划线、短横线';
        } else {
            $dup = $pdo->prepare('SELECT id FROM admins WHERE username = ? AND id <> ?');
            $dup->execute([$uname, $aid]);
            if ($dup->fetchColumn()) {
                $err = '管理员账号已存在：' . $uname;
            }
        }
        if ($err === '' && $pass !== '') {
            if (strlen($pass) < 6 || strlen($pass) > 64) {
                $err = '管理员密码至少 6 位（最多 64 位）';
            } elseif ($pass !== $pass2) {
                $err = '两次输入的新密码不一致';
            }
        }
        if ($err !== '') {
            flash('err', $err);
        } else {
            if ($pass !== '') {
                $pdo->prepare('UPDATE admins SET username = ?, password_hash = ? WHERE id = ?')
                    ->execute([$uname, password_hash($pass, PASSWORD_DEFAULT), $aid]);
                flash('ok', '管理员信息已保存（账号：' . $uname . '，密码已重置）');
            } else {
                $pdo->prepare('UPDATE admins SET username = ? WHERE id = ?')->execute([$uname, $aid]);
                flash('ok', '管理员账号已修改为：' . $uname);
            }
        }
        redirect(admin_url('settings.php') . '#admin-manage');
    } elseif ($action === 'admin_delete') {
        // 删除管理员：至少保留最后一个管理员，且不能删除当前登录账号
        $aid = input_int('admin_id');
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        $st = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
        $st->execute([$aid]);
        $target = $st->fetch();
        if (!$target) {
            flash('err', '管理员不存在');
        } elseif ($cnt <= 1) {
            flash('err', '系统至少需要保留一个管理员，最后一个管理员不可删除');
        } elseif ($aid === (int)($_SESSION['admin_id'] ?? 0)) {
            flash('err', '不能删除当前登录的管理员账号，请先用其他管理员账号登录后再删除');
        } else {
            $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$aid]);
            flash('ok', '管理员「' . $target['username'] . '」已删除');
        }
        redirect(admin_url('settings.php') . '#admin-manage');
    }
    redirect(admin_url('settings.php'));
}

$admins = $pdo->query('SELECT id, username, created_at FROM admins ORDER BY id ASC')->fetchAll();
$adminCount = count($admins);
$editAdmin = null;
$editAdminId = input_int('edit_admin');
if ($editAdminId > 0) {
    foreach ($admins as $a) {
        if ((int)$a['id'] === $editAdminId) {
            $editAdmin = $a;
            break;
        }
    }
}
$curAdminId = (int)($_SESSION['admin_id'] ?? 0);

$apiUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/api.php/provide/vod/';
admin_header('系统设置', 'settings.php');
?>
<div class="bento bento-2col">
  <section class="panel-card">
    <div class="panel-card-head"><h2>站点设置</h2></div>
    <form method="post" action="<?= e(admin_url('settings.php')) ?>" class="form-grid" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="site">
      <div class="logo-setting">
        <div class="logo-preview"><img src="<?= e(site_logo()) ?>" alt="当前 Logo" id="logo-preview-img"></div>
        <div class="logo-fields">
          <span class="logo-title">网站 Logo / 网站标签图标（favicon）</span>
          <div class="logo-upload">
            <input type="file" name="logo_file" id="logo-file" class="logo-file-input" accept=".png,.jpg,.jpeg,.webp,.gif,.svg,.ico,image/*">
            <label for="logo-file" class="btn btn-ghost btn-sm logo-upload-btn" id="logo-upload-btn">选择图片</label>
            <span class="logo-file-name" id="logo-file-name">未选择文件</span>
          </div>
          <small class="hint">支持 png / jpg / jpeg / webp / gif / ico（不支持 SVG），建议正方形（≥64×64），不超过 2MB。修改 Logo 后顶部导航 Logo、后台 Logo 与浏览器标签页图标会自动同步更换，保存站点设置后生效。</small>
        </div>
      </div>
      <div class="form-row-2">
        <label class="field"><span>站点名称</span><input type="text" name="site_name" value="<?= e(setting('site_name')) ?>" maxlength="40"></label>
        <label class="field"><span>站点副标题</span><input type="text" name="site_sub" value="<?= e(setting('site_sub')) ?>" maxlength="80"></label>
      </div>
      <label class="field"><span>页脚声明</span><input type="text" name="footer_text" value="<?= e(setting('footer_text')) ?>" maxlength="200"></label>
      <div class="field">
        <span>页脚版权信息（© 年份 站点名 · Powered by ...）</span>
        <input type="text" name="footer_copyright" value="<?= e(setting('footer_copyright', '© {year} {site} · Powered by ' . APP_BRAND)) ?>" maxlength="200">
        <small class="hint">支持 {year}（当前年份）、{site}（站点名称）占位符，留空恢复默认。当前显示：<?= e(footer_copyright_text()) ?> <?= e(app_version_label()) ?>；末尾版本号由系统自动追加，后台不可修改。</small>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存站点设置</button>
        <button class="btn btn-ghost" type="submit" form="logo-reset-form">恢复默认 Logo</button>
      </div>
    </form>
    <form method="post" action="<?= e(admin_url('settings.php')) ?>" id="logo-reset-form" class="inline-form" data-confirm="恢复为系统默认 Logo 与标签图标？" data-confirm-title="恢复默认 Logo" data-confirm-ok="确认恢复">
      <?= csrf_field() ?><input type="hidden" name="action" value="logo_reset">
    </form>
  </section>

  <section class="panel-card">
    <div class="panel-card-head"><h2>接口与后台</h2></div>
    <form method="post" action="<?= e(admin_url('settings.php')) ?>" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="action" value="api">
      <div class="form-row-2">
        <label class="field"><span>后台名称</span><input type="text" name="admin_title" value="<?= e(setting('admin_title', '影视采集系统')) ?>" maxlength="30"></label>
        <label class="field"><span>对外接口每页数量</span><input type="number" name="api_pagesize" value="<?= e(setting('api_pagesize', '20')) ?>" min="1" max="50"></label>
      </div>
      <label class="field"><span>对外采集接口</span>
        <select name="api_open">
          <option value="1" <?= setting('api_open', '1') === '1' ? 'selected' : '' ?>>开启（其他苹果CMS可采集本站）</option>
          <option value="0" <?= setting('api_open', '1') === '0' ? 'selected' : '' ?>>关闭</option>
        </select>
      </label>
      <div class="field">
        <span>本站对外接口地址（苹果CMS v10 协议）</span>
        <div class="copy-line">
          <input type="text" readonly value="<?= e($apiUrl) ?>" onclick="this.select()">
          <code class="hint">XML：<?= e($apiUrl) ?>at/xml/</code>
        </div>
      </div>
      <div class="field">
        <span>系统版本（随程序更新自动变化，不可修改）</span>
        <div class="copy-line"><input type="text" readonly value="<?= e(APP_BRAND . ' ' . app_version_label()) ?>" onclick="this.select()"></div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">保存接口设置</button></div>
    </form>
  </section>
</div>

<section class="panel-card section-gap">
  <div class="panel-card-head"><h2>后台入口</h2><span class="muted">当前入口：/<?= e(admin_entry()) ?>/</span></div>
  <form method="post" action="<?= e(admin_url('settings.php')) ?>" class="form-grid form-narrow" data-confirm="确定修改后台入口？修改后旧入口立即失效，所有后台链接会自动更新为新入口。" data-confirm-title="修改后台入口" data-confirm-ok="确定修改">
    <?= csrf_field() ?><input type="hidden" name="action" value="admin_entry">
    <label class="field">
      <span>后台入口名称（默认 admin）</span>
      <div class="admin-entry-line">
        <span class="muted"><?= e(rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/')) ?>/</span>
        <input type="text" name="admin_entry" value="<?= e(admin_entry()) ?>" maxlength="20" required pattern="[A-Za-z0-9][A-Za-z0-9_\-]{1,19}" autocomplete="off">
        <span class="muted">/</span>
      </div>
      <small class="hint">2~20 位，只能包含字母、数字、下划线、短横线；不能使用 assets、include、views、data、FaBu、install 等保留名称。保存后系统会自动重命名后台目录并更新后台所有链接，旧入口（/<?= e(admin_entry()) ?>/）立即失效；当前登录保持有效，请用新地址 /新入口/ 登录后台。</small>
    </label>
    <div class="form-actions"><button class="btn btn-primary" type="submit">保存后台入口</button></div>
  </form>
</section>

<section class="panel-card section-gap" id="rewrite-setting">
  <div class="panel-card-head"><h2>伪静态设置</h2><span class="muted">当前状态：<?= rewrite_enabled() ? '已开启' : '已关闭' ?></span></div>
  <form method="post" action="<?= e(admin_url('settings.php')) ?>#rewrite-setting" class="form-grid form-narrow">
    <?= csrf_field() ?><input type="hidden" name="action" value="rewrite">
    <label class="field">
      <span>全站伪静态（前台链接）</span>
      <select name="rewrite_enable">
        <option value="1" <?= setting('rewrite_enable', '1') === '1' ? 'selected' : '' ?>>开启（推荐：/detail/19.html、/play/19-lzm3u8-0.html、/list/1.html）</option>
        <option value="0" <?= setting('rewrite_enable', '1') === '0' ? 'selected' : '' ?>>关闭（使用 /index.php?p=detail&id=19）</option>
      </select>
      <small class="hint">开启后全站前台链接统一输出伪静态地址；关闭后回退为参数地址。Nginx 服务器需先把下方「Nginx 伪静态规则」粘贴到宝塔「网站 → 设置 → 伪静态」并保存（Apache 已自带 .htaccess，无需配置）；规则未配置前请保持关闭，避免前台链接 404。</small>
    </label>
    <div class="form-actions"><button class="btn btn-primary" type="submit">保存伪静态设置</button></div>
  </form>
  <div class="rewrite-rule-grid">
    <div class="rewrite-rule-box">
      <div class="rewrite-rule-head"><strong>Nginx 伪静态规则（宝塔 → 网站 → 设置 → 伪静态）</strong><button type="button" class="btn btn-ghost btn-xs" onclick="copyText(document.getElementById('rewrite-rule-nginx').textContent, '已复制 Nginx 伪静态规则，请粘贴到宝塔「伪静态」并保存')">复制规则</button></div>
      <pre id="rewrite-rule-nginx"><?= e(rewrite_rules_nginx()) ?></pre>
    </div>
    <div class="rewrite-rule-box">
      <div class="rewrite-rule-head"><strong>Apache 伪静态规则（程序根目录 .htaccess 已自带）</strong><button type="button" class="btn btn-ghost btn-xs" onclick="copyText(document.getElementById('rewrite-rule-apache').textContent, '已复制 Apache 伪静态规则')">复制规则</button></div>
      <pre id="rewrite-rule-apache"><?= e(rewrite_rules_apache()) ?></pre>
    </div>
  </div>
</section>

<section class="panel-card section-gap" id="admin-manage">
  <div class="panel-card-head"><h2>管理员管理</h2><span class="muted">共 <?= $adminCount ?> 个管理员 · 当前登录：<?= e($adminUser['username'] ?? '') ?></span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>管理员账号</th><th>创建时间</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php foreach ($admins as $a): $isSelf = ((int)$a['id'] === $curAdminId); $isLast = ($adminCount <= 1); ?>
        <tr>
          <td class="mono"><?= (int)$a['id'] ?></td>
          <td><strong><?= e($a['username']) ?></strong><?php if ($isSelf): ?> <span class="pill pill-blue">当前登录</span><?php endif; ?></td>
          <td class="nowrap"><?= (int)$a['created_at'] > 0 ? e(date('Y-m-d H:i', (int)$a['created_at'])) : '-' ?></td>
          <td class="td-actions"><div class="ops">
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('settings.php')) ?>?edit_admin=<?= (int)$a['id'] ?>#admin-manage">编辑</a>
            <form method="post" action="<?= e(admin_url('settings.php')) ?>#admin-manage" class="inline-form" data-confirm="确定删除管理员「<?= e($a['username']) ?>」？删除后该账号将无法登录后台。" data-confirm-title="删除管理员" data-confirm-ok="确认删除" data-confirm-danger="1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="admin_delete"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>">
              <button class="btn btn-danger btn-xs" type="submit" <?= ($isLast || $isSelf) ? 'disabled title="' . ($isLast ? '最后一个管理员不可删除' : '不能删除当前登录账号') . '"' : '' ?>>删除</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="admin-form-wrap">
    <?php if ($editAdmin): ?>
      <h3 class="admin-sub-title">编辑管理员：<?= e($editAdmin['username']) ?></h3>
      <form method="post" action="<?= e(admin_url('settings.php')) ?>#admin-manage" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="admin_update"><input type="hidden" name="admin_id" value="<?= (int)$editAdmin['id'] ?>">
        <div class="form-row-3">
          <label class="field"><span>管理员账号</span><input type="text" name="username" value="<?= e($editAdmin['username']) ?>" maxlength="20" required></label>
          <label class="field"><span>新密码（留空不修改）</span><input type="password" name="password" maxlength="64" autocomplete="new-password"></label>
          <label class="field"><span>确认新密码</span><input type="password" name="password2" maxlength="64" autocomplete="new-password"></label>
        </div>
        <div class="form-actions">
          <button class="btn btn-primary" type="submit">保存管理员</button>
          <a class="btn btn-ghost" href="<?= e(admin_url('settings.php')) ?>#admin-manage">取消编辑</a>
        </div>
      </form>
    <?php else: ?>
      <h3 class="admin-sub-title">添加管理员</h3>
      <form method="post" action="<?= e(admin_url('settings.php')) ?>#admin-manage" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="admin_add">
        <div class="form-row-3">
          <label class="field"><span>管理员账号</span><input type="text" name="username" placeholder="3~20 位字母/数字/下划线/短横线" maxlength="20" required></label>
          <label class="field"><span>登录密码（至少 6 位）</span><input type="password" name="password" maxlength="64" autocomplete="new-password" required></label>
          <label class="field"><span>确认密码</span><input type="password" name="password2" maxlength="64" autocomplete="new-password" required></label>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">添加管理员</button></div>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php admin_footer(); ?>
