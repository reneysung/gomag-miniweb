<?php
/**
 * migrations/208_guide_cards_photo_batch2.php
 * 主題攻略名單卡片照片第二批（2026-12-22，Reney「都做」）：
 *   66 辦桌／67 木地板／116 中式／117 包膜／118 燒肉／120 吃到飽／121 清潔／122 汽車美容／123 裝潢細清／124 系統櫃
 * 照片從各店家頁現有照片挑；店家頁只有活動圖或沒照片的，改用漫途文章裡該店的實拍（御守、匠車體、亞雷、廣達、元肥鵝）。
 * 沒有任何可用實拍的（8 逐鹿、113 亞拓）不寫，維持顯示標誌。205 肉夯夯、130 高森的「標誌」其實是照片 → hide_logo=1。
 * 照片檔：uploads/guides/cards/c{client_id}.jpg（先上傳再跑這支）；286 在系統櫃篇用 c286s.jpg（櫃體那張）
 * CLI: HTTP_HOST=www.gomag.com.tw php migrations/208_guide_cards_photo_batch2.php
 */
require_once __DIR__ . '/../includes/config.php';
$db = getDB();

$ts = date('Ymd-His');
$dir = __DIR__ . "/../_backups/guide_cards_photo2_$ts";
@mkdir($dir, 0755, true);
file_put_contents("$dir/guide_client_blurbs_before.json",
    json_encode($db->query("SELECT * FROM guide_client_blurbs ORDER BY guide_id, client_id")->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "backup: _backups/guide_cards_photo2_$ts\n";

$rows = [
    [66, 94, 'uploads/guides/cards/c94.jpg', 0],
    [66, 161, 'uploads/guides/cards/c161.jpg', 0],
    [66, 222, 'uploads/guides/cards/c222.jpg', 0],
    [66, 221, 'uploads/guides/cards/c221b.jpg', 0],
    [67, 67, 'uploads/guides/cards/c67.jpg', 0],
    [67, 152, 'uploads/guides/cards/c152.jpg', 0],
    [67, 45, 'uploads/guides/cards/c45.jpg', 0],
    [67, 286, 'uploads/guides/cards/c286.jpg', 0],
    [67, 136, 'uploads/guides/cards/c136.jpg', 0],
    [116, 56, 'uploads/guides/cards/c56.jpg', 0],
    [116, 116, 'uploads/guides/cards/c116.jpg', 0],
    [116, 145, 'uploads/guides/cards/c145.jpg', 0],
    [116, 294, 'uploads/guides/cards/c294.jpg', 0],
    [116, 252, 'uploads/guides/cards/c252.jpg', 0],
    [116, 11, 'uploads/guides/cards/c11.jpg', 0],
    [116, 77, 'uploads/guides/cards/c77.jpg', 0],
    [116, 158, 'uploads/guides/cards/c158.jpg', 0],
    [117, 47, 'uploads/guides/cards/c47.jpg', 0],
    [117, 185, 'uploads/guides/cards/c185.jpg', 0],
    [117, 204, 'uploads/guides/cards/c204.jpg', 0],
    [117, 275, 'uploads/guides/cards/c275.jpg', 0],
    [117, 111, 'uploads/guides/cards/c111.jpg', 0],
    [117, 190, 'uploads/guides/cards/c190.jpg', 0],
    [117, 189, 'uploads/guides/cards/c189.jpg', 0],
    [117, 155, 'uploads/guides/cards/c155.jpg', 0],
    [118, 122, 'uploads/guides/cards/c122.jpg', 0],
    [118, 205, 'uploads/guides/cards/c205.jpg', 1],
    [118, 71, 'uploads/guides/cards/c71.jpg', 0],
    [118, 267, 'uploads/guides/cards/c267.jpg', 0],
    [118, 176, 'uploads/guides/cards/c176.jpg', 0],
    [120, 7, 'uploads/guides/cards/c7b.jpg', 0],
    [120, 13, 'uploads/guides/cards/c13b.jpg', 0],
    [120, 205, 'uploads/guides/cards/c205.jpg', 1],
    [120, 19, 'uploads/guides/cards/c19.jpg', 0],
    [120, 122, 'uploads/guides/cards/c122.jpg', 0],
    [120, 123, 'uploads/guides/cards/c123.jpg', 0],
    [121, 42, 'uploads/guides/cards/c42.jpg', 0],
    [121, 215, 'uploads/guides/cards/c215.jpg', 0],
    [121, 218, 'uploads/guides/cards/c218.jpg', 0],
    [121, 183, 'uploads/guides/cards/c183.jpg', 0],
    [121, 291, 'uploads/guides/cards/c291.jpg', 0],
    [121, 142, 'uploads/guides/cards/c142.jpg', 0],
    [121, 137, 'uploads/guides/cards/c137.jpg', 0],
    [122, 135, 'uploads/guides/cards/c135.jpg', 0],
    [122, 185, 'uploads/guides/cards/c185.jpg', 0],
    [122, 275, 'uploads/guides/cards/c275.jpg', 0],
    [122, 60, 'uploads/guides/cards/c60.jpg', 0],
    [122, 147, 'uploads/guides/cards/c147.jpg', 0],
    [122, 155, 'uploads/guides/cards/c155.jpg', 0],
    [123, 42, 'uploads/guides/cards/c42.jpg', 0],
    [123, 215, 'uploads/guides/cards/c215.jpg', 0],
    [123, 218, 'uploads/guides/cards/c218.jpg', 0],
    [123, 183, 'uploads/guides/cards/c183.jpg', 0],
    [123, 291, 'uploads/guides/cards/c291.jpg', 0],
    [123, 142, 'uploads/guides/cards/c142.jpg', 0],
    [124, 14, 'uploads/guides/cards/c14.jpg', 0],
    [124, 130, 'uploads/guides/cards/c130.jpg', 1],
    [124, 313, 'uploads/guides/cards/c313.jpg', 0],
    [124, 286, 'uploads/guides/cards/c286s.jpg', 0],
    [124, 44, 'uploads/guides/cards/c44.jpg', 0],
    [124, 319, 'uploads/guides/cards/c319.jpg', 0],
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
