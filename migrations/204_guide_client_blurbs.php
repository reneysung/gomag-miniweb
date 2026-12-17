<?php
/**
 * migrations/204_guide_client_blurbs.php
 * 全國主題攻略（如火鍋）內文放 <!--clients:hotpot-->，guide.php 自動列出標了該服務的所有客戶；
 * 這張表存「這篇攻略裡每家店的一句特色」（同一家在不同主題講法不同，不共用 clients.tagline）。
 * 沒寫特色的新客戶照樣會出現在名單，只是不顯示特色句。
 * CLI: HTTP_HOST=www.gomag.com.tw php migrations/204_guide_client_blurbs.php
 */
require_once __DIR__ . '/../includes/config.php';
$db = new PDO('mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$has = $db->query("SHOW TABLES LIKE 'guide_client_blurbs'")->fetch();
if (!$has) {
    $db->exec("CREATE TABLE guide_client_blurbs (
        guide_id   INT UNSIGNED NOT NULL,
        client_id  INT UNSIGNED NOT NULL,
        blurb      VARCHAR(255) NOT NULL DEFAULT '' COMMENT '這篇攻略裡這家店的一句特色',
        type_label VARCHAR(30)  NOT NULL DEFAULT '' COMMENT '類型標籤，例：吃到飽、羊肉爐',
        sort_order INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (guide_id, client_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='主題攻略自動名單的每家特色句'");
    echo "guide_client_blurbs created\n";
} else {
    echo "guide_client_blurbs already exists\n";
}
