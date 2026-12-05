<?php
/**
 * 数据库配置示例。
 * 正常情况下不用手动改这个文件：访问 install.php 填好信息后，会自动生成 config.php。
 * 只有 install.php 无法写入 config.php 时，才复制本文件为 config.php 并手动填写。
 */

define('DB_HOST', '127.0.0.1');   // 数据库地址，虚拟主机一般就是 localhost 或 127.0.0.1
define('DB_PORT', '3306');        // 端口，默认 3306
define('DB_NAME', 'zhangyi');     // 数据库名（先在主机面板创建好，字符集选 utf8mb4）
define('DB_USER', 'root');        // 数据库用户名
define('DB_PASS', '');            // 数据库密码
define('DB_CHARSET', 'utf8mb4');  // 不要改成 utf8，中文和 emoji 会出问题

// 选填：站点对外地址，例如 https://zhangyi.example.com（留空则自动判断）
define('SITE_URL', '');
