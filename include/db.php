<?php
/**
 * MySQL 数据层：连接、建表与初始化数据
 * 数据库连接信息可在 include/dbconfig.php 中修改
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

if (!defined('DB_SCHEMA_VERSION')) {
    define('DB_SCHEMA_VERSION', '20261230f');
}
function db_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $default = [
            'host'     => '127.0.0.1',
            'port'     => 3306,
            'name'     => 'yingshi',
            'user'     => 'yingshi',
            'pass'     => '',
            'charset'  => 'utf8mb4',
        ];
        $file = __DIR__ . '/dbconfig.php';
        if (is_file($file)) {
            $custom = require $file;
            if (is_array($custom)) {
                $default = array_merge($default, $custom);
            }
        }
        $cfg = $default;
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = db_config();
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET NAMES " . $c['charset']);
    return $pdo;
}

function db_init(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo = db();
    // 已初始化且结构版本未变时直接返回，避免每次请求重复执行建表/迁移查询
    try {
        $verSt = $pdo->query("SELECT v FROM settings WHERE k = 'db_schema_version' LIMIT 1");
        if ((string)$verSt->fetchColumn() === DB_SCHEMA_VERSION) {
            return;
        }
    } catch (Throwable $e) {
        // 首次安装 / 旧库：继续完整初始化
    }
    $table = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
        `k` VARCHAR(64) NOT NULL PRIMARY KEY,
        `v` TEXT NOT NULL
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `admins` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(64) NOT NULL,
        `password_hash` VARCHAR(255) NOT NULL,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uk_username` (`username`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `categories` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(60) NOT NULL DEFAULT '',
        `parent_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `is_nav` TINYINT NOT NULL DEFAULT 1,
        `sort` INT NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        KEY `idx_parent` (`parent_id`),
        KEY `idx_name` (`name`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `sources` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(60) NOT NULL DEFAULT '',
        `base_url` VARCHAR(500) NOT NULL DEFAULT '',
        `api_type` VARCHAR(10) NOT NULL DEFAULT 'auto',
        `opt` TINYINT NOT NULL DEFAULT 0,
        `filter_words` VARCHAR(255) NOT NULL DEFAULT '',
        `param` VARCHAR(255) NOT NULL DEFAULT '',
        `status` TINYINT NOT NULL DEFAULT 1,
        `last_collect_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `source_categories` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `source_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `remote_type_id` VARCHAR(32) NOT NULL DEFAULT '',
        `remote_type_name` VARCHAR(80) NOT NULL DEFAULT '',
        `remote_parent_id` VARCHAR(32) NOT NULL DEFAULT '',
        `local_category_id` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uk_source_remote` (`source_id`, `remote_type_id`),
        KEY `idx_local` (`local_category_id`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `videos` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `category_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `name` VARCHAR(150) NOT NULL DEFAULT '',
        `sub` VARCHAR(150) NOT NULL DEFAULT '',
        `en` VARCHAR(150) NOT NULL DEFAULT '',
        `letter` VARCHAR(4) NOT NULL DEFAULT '',
        `pic` VARCHAR(500) NOT NULL DEFAULT '',
        `actor` VARCHAR(255) NOT NULL DEFAULT '',
        `director` VARCHAR(200) NOT NULL DEFAULT '',
        `writer` VARCHAR(150) NOT NULL DEFAULT '',
        `remarks` VARCHAR(80) NOT NULL DEFAULT '',
        `serial` VARCHAR(30) NOT NULL DEFAULT '',
        `area` VARCHAR(30) NOT NULL DEFAULT '',
        `lang` VARCHAR(30) NOT NULL DEFAULT '',
        `year` VARCHAR(12) NOT NULL DEFAULT '',
        `version` VARCHAR(40) NOT NULL DEFAULT '',
        `state` VARCHAR(40) NOT NULL DEFAULT '',
        `total` INT NOT NULL DEFAULT 0,
        `isend` TINYINT NOT NULL DEFAULT 0,
        `content` MEDIUMTEXT NULL,
        `blurb` VARCHAR(255) NOT NULL DEFAULT '',
        `play_from` VARCHAR(255) NOT NULL DEFAULT '',
        `play_url` MEDIUMTEXT NULL,
        `play_server` VARCHAR(255) NOT NULL DEFAULT '',
        `play_note` VARCHAR(255) NOT NULL DEFAULT '',
        `hits` INT UNSIGNED NOT NULL DEFAULT 0,
        `hits_day` INT UNSIGNED NOT NULL DEFAULT 0,
        `hits_week` INT UNSIGNED NOT NULL DEFAULT 0,
        `hits_month` INT UNSIGNED NOT NULL DEFAULT 0,
        `score` DECIMAL(4,1) NOT NULL DEFAULT 0,
        `score_num` INT UNSIGNED NOT NULL DEFAULT 0,
        `score_all` INT UNSIGNED NOT NULL DEFAULT 0,
        `status` TINYINT NOT NULL DEFAULT 1,
        `recommend` TINYINT NOT NULL DEFAULT 0,
        `is_lock` TINYINT NOT NULL DEFAULT 0,
        `time_add` INT UNSIGNED NOT NULL DEFAULT 0,
        `time_update` INT UNSIGNED NOT NULL DEFAULT 0,
        `source_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `remote_id` VARCHAR(64) NOT NULL DEFAULT '',
        `remote_time` VARCHAR(40) NOT NULL DEFAULT '',
        KEY `idx_cat` (`category_id`),
        KEY `idx_name` (`name`),
        KEY `idx_time` (`time_update`),
        KEY `idx_hits` (`hits`),
        KEY `idx_status` (`status`),
        KEY `idx_recommend` (`recommend`),
        KEY `idx_source` (`source_id`),
        KEY `idx_time_status` (`time_update`, `status`, `id`),
        KEY `idx_cat_status_time` (`category_id`, `status`, `time_update`, `id`),
        KEY `idx_status_time` (`status`, `time_update`, `id`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `video_map` (
        `source_id` INT UNSIGNED NOT NULL,
        `remote_id` VARCHAR(64) NOT NULL,
        `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`source_id`, `remote_id`),
        KEY `idx_video` (`video_id`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `play_sources` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `code` VARCHAR(50) NOT NULL,
        `name` VARCHAR(60) NOT NULL DEFAULT '',
        `sort` INT NOT NULL DEFAULT 0,
        `status` TINYINT NOT NULL DEFAULT 1,
        UNIQUE KEY `uk_code` (`code`)
    ) $table");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `collect_logs` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `source_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `action` VARCHAR(20) NOT NULL DEFAULT '',
        `page` INT NOT NULL DEFAULT 0,
        `remote_total` INT NOT NULL DEFAULT 0,
        `added` INT NOT NULL DEFAULT 0,
        `updated` INT NOT NULL DEFAULT 0,
        `skipped` INT NOT NULL DEFAULT 0,
        `message` VARCHAR(500) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        KEY `idx_source` (`source_id`),
        KEY `idx_time` (`created_at`)
    ) $table");

    // 是否全新安装：仅首次初始化时写入默认播放源，之后用户删除的播放源不会被自动补回
    $firstRun = ((int)$pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn()) === 0;

    // 前台用户体系：用户组 / 用户 / 邀请码
    $pdo->exec("CREATE TABLE IF NOT EXISTS `user_groups` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(40) NOT NULL DEFAULT '',
        `allowed_cats` TEXT NULL,
        `is_default` TINYINT NOT NULL DEFAULT 0,
        `is_guest` TINYINT NOT NULL DEFAULT 0,
        `guest_browse` TINYINT NOT NULL DEFAULT 1,
        `is_system` TINYINT NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0
    ) $table");
    // 旧库迁移：用户组增加 is_guest（标记访客用户组）、guest_browse（访客是否可浏览播放页外内容）、is_system（系统自带用户组，不可删除）
    try {
        $hasGuestCol = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_groups' AND COLUMN_NAME = 'is_guest'")->fetchColumn();
        if ($hasGuestCol === 0) {
            $pdo->exec('ALTER TABLE user_groups ADD COLUMN is_guest TINYINT NOT NULL DEFAULT 0 AFTER is_default');
        }
        $hasGuestBrowseCol = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_groups' AND COLUMN_NAME = 'guest_browse'")->fetchColumn();
        if ($hasGuestBrowseCol === 0) {
            $pdo->exec('ALTER TABLE user_groups ADD COLUMN guest_browse TINYINT NOT NULL DEFAULT 1 AFTER is_guest');
        }
        $hasSystemCol = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_groups' AND COLUMN_NAME = 'is_system'")->fetchColumn();
        if ($hasSystemCol === 0) {
            $pdo->exec('ALTER TABLE user_groups ADD COLUMN is_system TINYINT NOT NULL DEFAULT 0 AFTER guest_browse');
        }
    } catch (Throwable $e) {
        error_log('[db] add user_groups columns failed: ' . $e->getMessage());
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(32) NOT NULL DEFAULT '',
        `password_hash` VARCHAR(255) NOT NULL DEFAULT '',
        `password_plain` VARCHAR(255) NOT NULL DEFAULT '',
        `group_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `status` TINYINT NOT NULL DEFAULT 1,
        `expires_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `max_devices` INT NOT NULL DEFAULT 2,
        `invite_code` VARCHAR(40) NOT NULL DEFAULT '',
        `token_hash` CHAR(64) NOT NULL DEFAULT '',
        `token_expires` INT UNSIGNED NOT NULL DEFAULT 0,
        `last_login_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `last_login_ip` VARCHAR(64) NOT NULL DEFAULT '',
        `last_login_ua` VARCHAR(255) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uniq_username` (`username`),
        KEY `idx_group` (`group_id`)
    ) $table");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `user_sessions` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `token_hash` CHAR(64) NOT NULL DEFAULT '',
        `ip` VARCHAR(64) NOT NULL DEFAULT '',
        `ua` VARCHAR(255) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `expires_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uniq_token` (`token_hash`),
        KEY `idx_user` (`user_id`),
        KEY `idx_exp` (`expires_at`)
    ) $table");
    // 登录 / 注册 失败限流（防爆破）
    $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
        `k` VARCHAR(120) NOT NULL PRIMARY KEY,
        `attempts` INT NOT NULL DEFAULT 0,
        `first_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `locked_until` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` INT UNSIGNED NOT NULL DEFAULT 0
    ) $table");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `invite_codes` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `code` VARCHAR(40) NOT NULL DEFAULT '',
        `remark` VARCHAR(100) NOT NULL DEFAULT '',
        `max_uses` INT NOT NULL DEFAULT 0,
        `used_count` INT NOT NULL DEFAULT 0,
        `status` TINYINT NOT NULL DEFAULT 1,
        `group_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uniq_code` (`code`)
    ) $table");
    // 轻量迁移：邀请码指定注册用户组
    $icCols = $pdo->query('SHOW COLUMNS FROM invite_codes')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('group_id', $icCols, true)) {
        $pdo->exec('ALTER TABLE invite_codes ADD COLUMN `group_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`');
    }
    // 前台用户播放历史（同一用户同一影片只保留最近一次播放的线路/集数/时间）
    $pdo->exec("CREATE TABLE IF NOT EXISTS `user_play_history` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `play_from` VARCHAR(50) NOT NULL DEFAULT '',
        `ep` INT NOT NULL DEFAULT 0,
        `ep_name` VARCHAR(100) NOT NULL DEFAULT '',
        `progress` INT UNSIGNED NOT NULL DEFAULT 0,
        `duration` INT UNSIGNED NOT NULL DEFAULT 0,
        `user_deleted` TINYINT NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uk_user_video` (`user_id`, `video_id`),
        KEY `idx_user_time` (`user_id`, `updated_at`)
    ) $table");
    // 后台采集任务（一键采集全部：进程独立于浏览器页面运行，关闭页面继续采集，可多采集源同时执行）
    $pdo->exec("CREATE TABLE IF NOT EXISTS `collect_tasks` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `source_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `source_name` VARCHAR(100) NOT NULL DEFAULT '',
        `base_url` VARCHAR(255) NOT NULL DEFAULT '',
        `type` VARCHAR(20) NOT NULL DEFAULT 'all',
        `status` VARCHAR(20) NOT NULL DEFAULT 'running',
        `initialized` TINYINT NOT NULL DEFAULT 0,
        `total_cats` INT NOT NULL DEFAULT 0,
        `bound_cats` INT NOT NULL DEFAULT 0,
        `unbound_cats` INT NOT NULL DEFAULT 0,
        `done_cats` INT NOT NULL DEFAULT 0,
        `current_type_id` VARCHAR(40) NOT NULL DEFAULT '',
        `current_cat` VARCHAR(100) NOT NULL DEFAULT '',
        `current_pg` INT NOT NULL DEFAULT 0,
        `current_pages` INT NOT NULL DEFAULT 0,
        `pages_done` INT NOT NULL DEFAULT 0,
        `added` INT NOT NULL DEFAULT 0,
        `updated` INT NOT NULL DEFAULT 0,
        `skipped` INT NOT NULL DEFAULT 0,
        `message` VARCHAR(255) NOT NULL DEFAULT '',
        `pid` INT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `heartbeat_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `finished_at` INT UNSIGNED NOT NULL DEFAULT 0,
        KEY `idx_source` (`source_id`, `id`),
        KEY `idx_status` (`status`)
    ) $table");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `collect_task_logs` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `task_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `line` VARCHAR(600) NOT NULL DEFAULT '',
        `cls` VARCHAR(20) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        KEY `idx_task` (`task_id`, `id`)
    ) $table");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `danmaku_bindings` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `source` VARCHAR(30) NOT NULL DEFAULT '',
        `ref` VARCHAR(255) NOT NULL DEFAULT '',
        `title` VARCHAR(150) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uk_video` (`video_id`)
    ) $table");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `danmaku_cache` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `ep` INT NOT NULL DEFAULT 0,
        `source` VARCHAR(30) NOT NULL DEFAULT '',
        `ref` VARCHAR(255) NOT NULL DEFAULT '',
        `match_title` VARCHAR(150) NOT NULL DEFAULT '',
        `count` INT NOT NULL DEFAULT 0,
        `payload` LONGTEXT,
        `created_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY `uk_video_ep` (`video_id`, `ep`)
    ) $table");

    // 默认设置
    $defaults = [
        'site_name'         => '影视大全',
        'site_sub'          => '高清影视 · 极速在线观看',
        'site_announcement' => '本站所有内容均来源于互联网公开接口，仅供学习交流。',
        'footer_text'       => '本站不存储任何视频资源，所有内容均由第三方接口提供。',
        'footer_copyright'  => '© {year} {site} · Powered by QianzhuliuwangCMS',
        'rewrite_enable'    => '1',
        'app_lock_enable'   => '1',
        'home_popup_enable' => '1',
        'home_popup_content'=> '',
        'api_open'          => '1',
        'api_pagesize'      => '20',
        'admin_title'       => '影视采集系统',
        'admin_entry'       => 'admin',
        'site_logo'         => '',
        'cron_token'        => bin2hex(random_bytes(12)),
        'task_token'        => bin2hex(random_bytes(16)),
        'user_login_days'   => '30',
        'user_seed_done'    => '0',
        'danmaku_enable'          => '1',
        'danmaku_default_on'      => '1',
        'danmaku_source'          => 'auto',
        'danmaku_cache_hours'     => '12',
        'danmaku_max_count'       => '3000',
        'danmaku_opacity'         => '0.85',
        'danmaku_font_size'       => '22',
        'danmaku_speed'           => '110',
        'danmaku_max_onscreen'    => '60',
        'danmaku_show_scroll'     => '1',
        'danmaku_show_top'        => '1',
        'danmaku_show_bottom'     => '1',
        'danmaku_block_words'     => '',
        'danmaku_api_247kan'      => 'http://dmk.247kan.com/',
        'danmaku_probe_result'    => '',
    ];
    $st = $pdo->prepare('INSERT IGNORE INTO settings(k, v) VALUES(?, ?)');
    foreach ($defaults as $k => $v) {
        $st->execute([$k, $v]);
    }

    // 后台采集任务表轻量迁移
    $taskCols = $pdo->query('SHOW COLUMNS FROM collect_tasks')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('base_url', $taskCols, true)) {
        $pdo->exec("ALTER TABLE collect_tasks ADD COLUMN `base_url` VARCHAR(255) NOT NULL DEFAULT '' AFTER `source_name`");
    }
    if (!in_array('initialized', $taskCols, true)) {
        $pdo->exec("ALTER TABLE collect_tasks ADD COLUMN `initialized` TINYINT NOT NULL DEFAULT 0 AFTER `status`");
    }

    // 一次性迁移：顶部导航开始支持子分类后，历史子分类默认不显示（避免升级后导航栏突然塞满子分类），由后台点击状态徽章按需开启
    $navChildFlag = (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE k = 'nav_child_enabled'")->fetchColumn();
    if ($navChildFlag === 0) {
        $pdo->exec('UPDATE categories SET is_nav = 0 WHERE parent_id > 0');
        $pdo->prepare("INSERT IGNORE INTO settings(k, v) VALUES('nav_child_enabled', '1')")->execute();
    }

    // 轻量迁移：播放历史增加单集进度字段
    $hpCols = $pdo->query('SHOW COLUMNS FROM user_play_history')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('progress', $hpCols, true)) {
        $pdo->exec('ALTER TABLE user_play_history ADD COLUMN `progress` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `ep_name`');
    }
    if (!in_array('duration', $hpCols, true)) {
        $pdo->exec('ALTER TABLE user_play_history ADD COLUMN `duration` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `progress`');
    }
    // 用户在前台删除播放历史改为仅隐藏（软删除），后台「播放历史」仍保留完整记录
    if (!in_array('user_deleted', $hpCols, true)) {
        $pdo->exec('ALTER TABLE user_play_history ADD COLUMN `user_deleted` TINYINT NOT NULL DEFAULT 0 AFTER `duration`');
    }

    // 轻量迁移：老库补充字段
    $cols = $pdo->query('SHOW COLUMNS FROM categories')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('is_nav', $cols, true)) {
        $pdo->exec('ALTER TABLE categories ADD COLUMN is_nav TINYINT NOT NULL DEFAULT 1');
    }
    $ucols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('max_devices', $ucols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN max_devices INT NOT NULL DEFAULT 2 AFTER status');
    }
    // 后台用户编辑页查看密码明文（AES-256-GCM 加密保存，仅管理员可见）
    if (!in_array('password_plain', $ucols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN `password_plain` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `password_hash`');
    }
    // 一次性迁移：登录设备默认限制由 1 台调整为 2 台（老用户原为默认值 1 的一并放宽到 2）
    $mdFlag = (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE k = 'max_devices_default_2'")->fetchColumn();
    if ($mdFlag === 0) {
        $pdo->exec('ALTER TABLE users MODIFY COLUMN max_devices INT NOT NULL DEFAULT 2');
        $pdo->exec('UPDATE users SET max_devices = 2 WHERE max_devices = 1');
        $pdo->prepare("INSERT IGNORE INTO settings(k, v) VALUES('max_devices_default_2', '1')")->execute();
    }
    if (!in_array('expires_at', $ucols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN expires_at INT UNSIGNED NOT NULL DEFAULT 0 AFTER status');
        // 老用户默认给一年有效期（从注册时间起算，注册时间为 0 则从现在起算）
        $pdo->exec('UPDATE users SET expires_at = IF(created_at > 0, created_at, UNIX_TIMESTAMP()) + 31536000 WHERE expires_at = 0');
    }
    $vcols = $pdo->query('SHOW COLUMNS FROM videos')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('recommend', $vcols, true)) {
        $pdo->exec('ALTER TABLE videos ADD COLUMN recommend TINYINT NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE videos ADD KEY idx_recommend (recommend)');
    }
    // 首页性能优化：分类模块、今日更新计数走复合索引（老库自动补齐）
    $vidx = $pdo->query('SHOW INDEX FROM videos')->fetchAll(PDO::FETCH_COLUMN, 2);
    if (!in_array('idx_time_status', $vidx, true)) {
        $pdo->exec('ALTER TABLE videos ADD INDEX idx_time_status (time_update, status, id)');
    }
    if (!in_array('idx_cat_status_time', $vidx, true)) {
        $pdo->exec('ALTER TABLE videos ADD INDEX idx_cat_status_time (category_id, status, time_update, id)');
    }
    if (!in_array('idx_status_time', $vidx, true)) {
        $pdo->exec('ALTER TABLE videos ADD INDEX idx_status_time (status, time_update, id)');
    }
    // 分类列表排序索引（按热度 / 评分排序直接走有序索引，避免大分类 filesort）
    if (!in_array('idx_status_score', $vidx, true)) {
        try {
            $pdo->exec('ALTER TABLE videos ADD INDEX idx_status_score (status, score, hits)');
        } catch (Throwable $e) {
            error_log('[db] create idx_status_score failed: ' . $e->getMessage());
        }
    }
    if (!in_array('idx_status_hits', $vidx, true)) {
        try {
            $pdo->exec('ALTER TABLE videos ADD INDEX idx_status_hits (status, hits, id)');
        } catch (Throwable $e) {
            error_log('[db] create idx_status_hits failed: ' . $e->getMessage());
        }
    }
    // 搜索全文索引（MySQL ngram 分词，支持中文子串毫秒级检索；不支持 ngram 的环境自动忽略，搜索退回 LIKE）
    if (!in_array('ft_search', $vidx, true)) {
        try {
            $pdo->exec('ALTER TABLE videos ADD FULLTEXT INDEX ft_search (name, actor, director) WITH PARSER ngram');
        } catch (Throwable $e) {
            error_log('[db] create ft_search index failed: ' . $e->getMessage());
        }
    }

    // 管理员账号不内置任何默认账号密码：由安装向导中由安装者自行填写并写入 admins 表

    // 前台用户体系内置用户组：访客（未登录用户，ID=1）与普通会员（默认注册组，ID=2），系统自带、不可删除
    try {
        $userGroups = $pdo->query('SELECT * FROM user_groups ORDER BY id ASC')->fetchAll();
        $markSystem = (int)$pdo->query('SELECT COUNT(*) FROM user_groups WHERE is_system = 1')->fetchColumn() === 0;
        if (!$userGroups) {
            // 全新安装：固定写入 访客 ID=1、普通会员 ID=2
            $now = time();
            $pdo->prepare('INSERT INTO user_groups(id, name, allowed_cats, is_default, is_guest, guest_browse, is_system, created_at) VALUES(1, ?, ?, 0, 1, 1, 1, ?)')
                ->execute(['访客', '0', $now]);
            $pdo->prepare('INSERT INTO user_groups(id, name, allowed_cats, is_default, is_guest, guest_browse, is_system, created_at) VALUES(2, ?, ?, 1, 0, 1, 1, ?)')
                ->execute(['普通会员', '*', $now]);
            $pdo->exec("UPDATE settings SET v = '1' WHERE k = 'user_seed_done'");
            $userGroups = $pdo->query('SELECT * FROM user_groups ORDER BY id ASC')->fetchAll();
        }
        // 旧库升级：识别访客组与默认组，缺失时补齐
        $guestRow = null;
        $defaultRow = null;
        foreach ($userGroups as $g) {
            if ($guestRow === null && (int)$g['is_guest'] === 1) {
                $guestRow = $g;
            }
            if ($defaultRow === null && (int)$g['is_guest'] === 0 && (int)$g['is_default'] === 1) {
                $defaultRow = $g;
            }
        }
        if (!$guestRow) {
            $pdo->prepare('INSERT INTO user_groups(name, allowed_cats, is_default, is_guest, guest_browse, is_system, created_at) VALUES(?, ?, 0, 1, 1, 1, ?)')
                ->execute(['访客', '0', time()]);
            $guestRow = ['id' => (int)$pdo->lastInsertId()];
        }
        if (!$defaultRow) {
            $pdo->prepare('INSERT INTO user_groups(name, allowed_cats, is_default, is_guest, guest_browse, is_system, created_at) VALUES(?, ?, 1, 0, 1, 1, ?)')
                ->execute(['普通会员', '*', time()]);
            $defaultRow = ['id' => (int)$pdo->lastInsertId()];
        }
        $pdo->prepare('UPDATE user_groups SET name = ?, is_default = 0, is_guest = 1 WHERE id = ?')
            ->execute(['访客', (int)$guestRow['id']]);
        $pdo->prepare('UPDATE user_groups SET is_default = 1, is_guest = 0 WHERE id = ?')
            ->execute([(int)$defaultRow['id']]);
        if ($markSystem) {
            $pdo->prepare('UPDATE user_groups SET is_system = 1 WHERE id IN (?, ?)')
                ->execute([(int)$guestRow['id'], (int)$defaultRow['id']]);
        }

        // 重排用户组 ID：访客固定 ID=1、普通会员固定 ID=2；其余组保留原 ID（与原 ID 1/2 冲突的顺延到空闲 ID），同步迁移用户与邀请码引用
        $rows = array_map('intval', $pdo->query('SELECT id FROM user_groups ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN));
        $gid = (int)$guestRow['id'];
        $did = (int)$defaultRow['id'];
        if ($gid !== 1 || $did !== 2) {
            $map = [$gid => 1, $did => 2];
            $used = [1 => true, 2 => true];
            $keep = [];
            foreach ($rows as $rid) {
                if ($rid === $gid || $rid === $did) {
                    continue;
                }
                if ($rid > 2) {
                    $keep[] = $rid;
                    $used[$rid] = true;
                }
            }
            $nextId = 3;
            foreach ($rows as $rid) {
                if ($rid === $gid || $rid === $did || in_array($rid, $keep, true)) {
                    continue;
                }
                while (isset($used[$nextId])) {
                    $nextId++;
                }
                $map[$rid] = $nextId;
                $used[$nextId] = true;
                $nextId++;
            }
            foreach ($rows as $rid) {
                if (!isset($map[$rid])) {
                    $map[$rid] = $rid;
                }
            }
            $cases = '';
            $inIds = [];
            foreach ($map as $oldId => $newId) {
                if ($oldId !== $newId) {
                    $cases .= ' WHEN ' . $oldId . ' THEN ' . $newId;
                    $inIds[] = $oldId;
                }
            }
            if ($cases !== '') {
                $tmpBase = 1000000;
                $pdo->beginTransaction();
                $ph = implode(',', array_fill(0, count($rows), '?'));
                $pdo->prepare("UPDATE user_groups SET id = id + $tmpBase WHERE id IN ($ph)")->execute($rows);
                $upd = $pdo->prepare('UPDATE user_groups SET id = ? WHERE id = ?');
                foreach ($map as $oldId => $newId) {
                    $upd->execute([$newId, $oldId + $tmpBase]);
                }
                $inSql = implode(',', $inIds);
                $pdo->exec("UPDATE users SET group_id = CASE group_id$cases ELSE group_id END WHERE group_id IN ($inSql)");
                $pdo->exec("UPDATE invite_codes SET group_id = CASE group_id$cases ELSE group_id END WHERE group_id IN ($inSql)");
                $maxId = max(array_values($map));
                $pdo->commit();
                // ALTER 会隐式提交，放在事务提交之后执行，避免自增 ID 被临时 ID 抬高
                $pdo->exec('ALTER TABLE user_groups AUTO_INCREMENT = ' . ($maxId + 1));
            }
        }
        $pdo->exec("UPDATE settings SET v = '1' WHERE k = 'user_seed_done'");
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[db] user groups init failed: ' . $e->getMessage());
    }

    // 默认播放源（仅全新安装写入一次）
    if ($firstRun) {
        $seed = [
            ['lzm3u8', '量子m3u8', 100],
            ['m3u8',   '芒果资源', 95],
            ['jjm3u8', '吉吉资源', 90],
            ['tym3u8', '天涯资源', 85],
            ['wjm3u8', '无尽资源', 80],
        ];
        $st = $pdo->prepare('INSERT IGNORE INTO play_sources(code, name, sort, status) VALUES(?, ?, ?, 1)');
        foreach ($seed as $row) {
            $st->execute($row);
        }
    }
    // 记录已完成的数据库结构版本，后续请求直接跳过初始化检查
    try {
        $pdo->prepare("INSERT INTO settings(k, v) VALUES('db_schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
            ->execute([DB_SCHEMA_VERSION]);
    } catch (Throwable $e) {
    }
}
