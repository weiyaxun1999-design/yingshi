<?php
/**
 * 数据库连接配置
 * 安装程序会在安装时自动用实际数据库信息覆盖本文件
 */
declare(strict_types=1);
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

return [
    'host'    => '127.0.0.1',
    'port'    => 3306,
    'name'    => 'yingshi',
    'user'    => 'yingshi',
    'pass'    => '',
    'charset' => 'utf8mb4',
];
