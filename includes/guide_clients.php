<?php
/**
 * includes/guide_clients.php ─ 全國主題攻略的「自動店家名單」
 *
 * 攻略內文放 <!--clients:hotpot--> → 換成「標了該服務（含同義 page_slug 折入）的所有上架客戶」，
 * 依縣市分組（家數多的縣市在前）。每家的一句特色／類型標籤存 guide_client_blurbs（migration 204），
 * 新簽客戶只要標上服務關鍵字就會自動出現，沒寫特色句也照樣列出。
 * 需要 front_functions.php（getCityMap / clientStoreUrl / gStoreCardImg）。
 */

/** 地址抓行政區（台南市東區xx路 → 東區）；抓不到回 '' */
function guideClientDistrict(string $addr): string {
    $addr = preg_replace('/^\d{3,6}/u', '', trim($addr));
    $addr = preg_replace('/^(台灣|臺灣)/u', '', $addr);
    if (preg_match('/^.{1,3}?[市縣](.{1,3}?[區鎮鄉市])/u', $addr, $m)) return $m[1];
    return '';
}

/**
 * 換掉內文裡的 <!--clients:slug--> 記號。
 * 回傳 [新的 html, ItemList 用的 [['name'=>..,'url'=>..], ...]]
 */
function guideRenderClientBlocks(PDO $db, int $guideId, string $html): array {
    $items = [];
    if (strpos($html, '<!--clients:') === false) return [$html, $items];
    $cityMap = getCityMap();

    $html = preg_replace_callback('/<!--clients:([a-z0-9-]+)-->/', function ($m) use ($db, $guideId, $cityMap, &$items) {
        $st = $db->prepare("SELECT cl.id, cl.slug, cl.subdomain, COALESCE(NULLIF(b.display_name,''), cl.brand_name) AS brand_name, cl.city_slug, cl.address,
                   cl.logo_path, cl.hero_image_path, cl.hero_image_fit,
                   COALESCE(b.blurb,'') AS blurb, COALESCE(b.type_label,'') AS type_label, COALESCE(b.sort_order, 999) AS so
            FROM clients cl
            JOIN client_service_keywords csk ON csk.client_id = cl.id
            JOIN service_keywords sk ON sk.id = csk.service_keyword_id AND sk.is_active = 1
            LEFT JOIN guide_client_blurbs b ON b.guide_id = ? AND b.client_id = cl.id
            WHERE cl.is_active = 1 AND COALESCE(cl.is_placeholder, 0) = 0 AND COALESCE(b.hidden, 0) = 0
              AND COALESCE(NULLIF(sk.page_slug, ''), sk.slug) = ?
            GROUP BY cl.id
            ORDER BY so, cl.id");
        $st->execute([$guideId, $m[1]]);
        $byCity = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $cl) $byCity[$cl['city_slug'] ?: 'other'][] = $cl;
        if (!$byCity) return '';
        uasort($byCity, fn($a, $b) => count($b) <=> count($a));

        ob_start(); ?>
<div class="gc-blocks">
<?php foreach ($byCity as $city => $list): $cityName = $cityMap[$city] ?? '其他地區'; ?>
  <h3 class="gc-city" id="city-<?= h($city) ?>"><?= h($cityName) ?>・<?= count($list) ?> 家</h3>
  <div class="gc-list">
  <?php foreach ($list as $cl):
      $url = clientStoreUrl($cl); $img = gStoreCardImg($cl); $dist = guideClientDistrict((string)$cl['address']);
      $items[] = ['name' => $cl['brand_name'], 'url' => $url]; ?>
    <a class="gc-card" href="<?= h($url) ?>">
      <span class="gc-img"<?= $img ?>><?= $img ? '' : '🍲' ?></span>
      <span class="gc-body">
        <span class="gc-name"><?= h($cl['brand_name']) ?></span>
        <span class="gc-meta"><?= h($cityName) ?><?= $dist ? h($dist) : '' ?><?= $cl['type_label'] !== '' ? '・' . h($cl['type_label']) : '' ?></span>
        <?php if ($cl['blurb'] !== ''): ?><span class="gc-blurb"><?= h($cl['blurb']) ?></span><?php endif; ?>
        <span class="gc-more">看店家介紹 →</span>
      </span>
    </a>
  <?php endforeach; ?>
  </div>
<?php endforeach; ?>
</div>
<?php   return ob_get_clean();
    }, $html);

    return [$html, $items];
}

/** 名單卡片樣式（只在有名單的攻略頁輸出一次） */
function guideClientBlocksCss(): string {
    return '<style>
.gc-city{font-size:1.25rem;font-weight:800;color:var(--g-ink);margin:32px 0 14px;padding-left:10px;border-left:4px solid var(--g-accent)}
.gc-list{display:grid;grid-template-columns:repeat(2,1fr);gap:14px}
.gc-card{display:flex;gap:14px;padding:14px;border:1px solid #ece7e1;border-radius:14px;background:#fff;text-decoration:none!important;color:inherit!important;transition:box-shadow .2s,transform .2s}
.gc-card:hover{box-shadow:0 10px 24px rgba(0,0,0,.08);transform:translateY(-2px)}
.gc-img{flex:none;width:88px;height:88px;border-radius:10px;background:#f4f1ec center/cover no-repeat;display:flex;align-items:center;justify-content:center;font-size:2rem}
.gc-body{display:flex;flex-direction:column;gap:4px;min-width:0}
.gc-name{font-weight:800;color:var(--g-ink);font-size:1rem;line-height:1.4}
.gc-meta{font-size:.82rem;color:#8a6a1f;font-weight:700}
.gc-blurb{font-size:.9rem;color:var(--g-ink-soft);line-height:1.6}
.gc-more{font-size:.82rem;color:var(--g-accent);font-weight:700;margin-top:auto}
@media(max-width:640px){.gc-list{grid-template-columns:1fr}.gc-img{width:72px;height:72px}}
</style>';
}
