<?php
/**
 * migrations/207_guide_cards_photo.php
 * 主題攻略名單改「照片大卡」（2026-12-22，Reney 選方案 B）：
 *   guide_client_blurbs 加 photo（卡片照片路徑；'none'＝不放照片改顯示店名）、hide_logo（標誌其實是照片的就不放圓形小章）
 *   並填入五篇攻略（69 驗屋／70 室內設計／114 火鍋／115 日式／119 淨水器）每家的卡片照片。
 * 照片檔：uploads/guides/cards/c{client_id}.jpg（960×600，從各店家頁現有照片挑的，先上傳再跑這支）
 * CLI: HTTP_HOST=www.gomag.com.tw php migrations/207_guide_cards_photo.php
 */
require_once __DIR__ . '/../includes/config.php';
$db = getDB();

$ts = date('Ymd-His');
$dir = __DIR__ . "/../_backups/guide_cards_photo_$ts";
@mkdir($dir, 0755, true);
file_put_contents("$dir/guide_client_blurbs_before.json",
    json_encode($db->query("SELECT * FROM guide_client_blurbs ORDER BY guide_id, client_id")->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "backup: _backups/guide_cards_photo_$ts\n";

if (!$db->query("SHOW COLUMNS FROM guide_client_blurbs LIKE 'photo'")->fetch()) {
    $db->exec("ALTER TABLE guide_client_blurbs
        ADD COLUMN photo VARCHAR(255) NOT NULL DEFAULT '' COMMENT '名單卡片照片；空＝放標誌/主圖，none＝只顯示店名' AFTER type_label,
        ADD COLUMN hide_logo TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1＝卡片不放圓形標誌' AFTER photo");
    echo "columns added\n";
}

$rows = [
    [69, 187, 'uploads/guides/cards/c187.jpg', 0],
    [69, 217, 'uploads/guides/cards/c217.jpg', 0],
    [69, 312, 'uploads/guides/cards/c312.jpg', 0],
    [69, 316, 'uploads/guides/cards/c316.jpg', 1],
    [70, 44, 'uploads/guides/cards/c44.jpg', 0],
    [70, 98, 'uploads/guides/cards/c98.jpg', 0],
    [70, 125, 'uploads/guides/cards/c125.jpg', 0],
    [70, 130, 'uploads/guides/cards/c130.jpg', 1],
    [70, 151, 'uploads/guides/cards/c151.jpg', 0],
    [70, 154, 'uploads/guides/cards/c154.jpg', 0],
    [70, 179, 'uploads/guides/cards/c179.jpg', 0],
    [70, 192, 'uploads/guides/cards/c192.jpg', 0],
    [70, 193, 'uploads/guides/cards/c193.jpg', 0],
    [70, 196, 'uploads/guides/cards/c196.jpg', 0],
    [70, 213, 'uploads/guides/cards/c213.jpg', 0],
    [70, 214, 'uploads/guides/cards/c214.jpg', 0],
    [70, 265, 'uploads/guides/cards/c265.jpg', 0],
    [70, 268, 'uploads/guides/cards/c268.jpg', 0],
    [70, 269, 'uploads/guides/cards/c269.jpg', 0],
    [70, 298, 'uploads/guides/cards/c298.jpg', 0],
    [114, 7, 'uploads/guides/cards/c7b.jpg', 0],
    [114, 13, 'uploads/guides/cards/c13b.jpg', 0],
    [114, 19, 'uploads/guides/cards/c19.jpg', 0],
    [114, 57, 'uploads/guides/cards/c57.jpg', 0],
    [114, 74, 'uploads/guides/cards/c74.jpg', 0],
    [114, 87, 'none', 0],
    [114, 122, 'uploads/guides/cards/c122.jpg', 0],
    [114, 134, 'uploads/guides/cards/c134.jpg', 0],
    [114, 191, 'uploads/guides/cards/c191.jpg', 0],
    [114, 266, 'uploads/guides/cards/c266.jpg', 0],
    [114, 292, 'uploads/guides/cards/c292.jpg', 1],
    [115, 7, 'uploads/guides/cards/c7b.jpg', 0],
    [115, 13, 'uploads/guides/cards/c13b.jpg', 0],
    [115, 36, 'uploads/guides/cards/c36.jpg', 0],
    [115, 54, 'uploads/guides/cards/c54.jpg', 0],
    [115, 105, 'uploads/guides/cards/c105.jpg', 0],
    [115, 116, 'uploads/guides/cards/c116.jpg', 0],
    [115, 157, 'uploads/guides/cards/c157.jpg', 0],
    [115, 176, 'uploads/guides/cards/c176.jpg', 0],
    [115, 267, 'uploads/guides/cards/c267.jpg', 0],
    [119, 248, 'uploads/guides/cards/c248.jpg', 0],
    [119, 250, 'uploads/guides/cards/c250.jpg', 0],
    [119, 270, 'uploads/guides/cards/c270.jpg', 0],
    [119, 274, 'uploads/guides/cards/c274.jpg', 0],
    [119, 315, 'uploads/guides/cards/c315.jpg', 0],
];
$missing = [];
foreach ($rows as [$g, $c, $photo, $hide]) {
    if ($photo !== 'none' && !is_file(__DIR__ . '/../' . $photo)) $missing[] = $photo;
}
if ($missing) { echo "ABORT 照片檔不存在：" . implode(', ', $missing) . "\n"; exit(1); }

$st = $db->prepare("INSERT INTO guide_client_blurbs (guide_id, client_id, sort_order, photo, hide_logo) VALUES (?, ?, 999, ?, ?)
    ON DUPLICATE KEY UPDATE photo = VALUES(photo), hide_logo = VALUES(hide_logo)");
$n = 0;
foreach ($rows as [$g, $c, $photo, $hide]) { $st->execute([$g, $c, $photo, $hide]); $n++; }
echo "upserted $n\n";
