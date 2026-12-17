<?php
/**
 * migrations/205_guide_client_blurbs_hide_name.php
 * guide_client_blurbs 加兩欄：
 *   hidden       ＝1 時這家不出現在這篇攻略的自動名單（例：營業狀態待確認），店家頁本身不受影響
 *   display_name ＝這篇攻略裡顯示的店名（空白＝用 clients.brand_name）
 * CLI: HTTP_HOST=www.gomag.com.tw php migrations/205_guide_client_blurbs_hide_name.php
 */
require_once __DIR__ . '/../includes/config.php';
$db = new PDO('mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!$db->query("SHOW COLUMNS FROM guide_client_blurbs LIKE 'hidden'")->fetch()) {
    $db->exec("ALTER TABLE guide_client_blurbs ADD COLUMN hidden TINYINT(1) NOT NULL DEFAULT 0 AFTER sort_order");
    echo "hidden added\n";
} else echo "hidden exists\n";
if (!$db->query("SHOW COLUMNS FROM guide_client_blurbs LIKE 'display_name'")->fetch()) {
    $db->exec("ALTER TABLE guide_client_blurbs ADD COLUMN display_name VARCHAR(120) NOT NULL DEFAULT '' AFTER client_id");
    echo "display_name added\n";
} else echo "display_name exists\n";
