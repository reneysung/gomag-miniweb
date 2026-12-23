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

/** 地址抓縣市（新竹縣竹北市xx路 → 新竹縣）；抓不到回 ''。卡片用：店家歸到 hsinchu 但地址在新竹縣時照實顯示 */
function guideClientCounty(string $addr): string {
    $addr = preg_replace('/^\d{3,6}/u', '', trim($addr));
    $addr = preg_replace('/^(台灣|臺灣)/u', '', $addr);
    if (preg_match('/^(.{2}[市縣])/u', $addr, $m)) return str_replace('臺', '台', $m[1]);
    return '';
}

/** 電話欄取第一組號碼（「0921-233-330 吳設計師」這種附註拿掉），回 tel: 連結；抓不到回 '' */
function guideTelHref(string $phone): string {
    if (!preg_match('/[0-9][0-9\s\-()]{6,}[0-9]/', $phone, $m)) return '';
    $d = preg_replace('/\D/', '', $m[0]);
    return strlen($d) >= 8 ? 'tel:' . $d : '';
}

/** 標誌適不適合放圓形小章：本站檔案、比例不要太扁（扁長的文字標誌縮成小圓看不清） */
function guideLogoOk(string $path): bool {
    $path = trim($path);
    if ($path === '' || preg_match('#^https?://#i', $path)) return false;
    $s = @getimagesize(__DIR__ . '/../' . ltrim($path, '/'));
    return $s && $s[1] > 0 && $s[0] / $s[1] <= 1.5;
}

/**
 * 換掉內文裡的 <!--clients:slug--> 記號。
 * 回傳 [新的 html, ItemList 用的 [['name'=>..,'url'=>..], ...]]
 * 卡片樣式＝照片大卡（2026-12-22 改版）：上方一張店家照片（guide_client_blurbs.photo，沒設就放標誌），
 * 下方店名、類型、特色句、「看店家介紹」「打電話」兩顆按鈕；內文第一段後面自動加一條「本篇收錄 N 家／直接看名單」。
 */
function guideRenderClientBlocks(PDO $db, int $guideId, string $html): array {
    $items = [];
    if (strpos($html, '<!--clients:') === false) return [$html, $items];
    $cityMap = getCityMap();
    $jump = [];   // [短縣市名 => 家數]，給頂端那條提示用

    // 可放多個服務，用逗號分開：<!--clients:eyelash,facial,spa-->（2026-12-23 起）
    $html = preg_replace_callback('/<!--clients:([a-z0-9-]+(?:,[a-z0-9-]+)*)-->/', function ($m) use ($db, $guideId, $cityMap, &$items, &$jump) {
        $slugs = array_values(array_unique(explode(',', $m[1])));
        $ph = implode(',', array_fill(0, count($slugs), '?'));
        $st = $db->prepare("SELECT cl.id, cl.slug, cl.subdomain, COALESCE(NULLIF(b.display_name,''), cl.brand_name) AS brand_name, cl.city_slug, cl.address, cl.phone,
                   cl.logo_path, cl.hero_image_path,
                   COALESCE(b.blurb,'') AS blurb, COALESCE(b.type_label,'') AS type_label, COALESCE(b.sort_order, 999) AS so,
                   COALESCE(b.photo,'') AS photo, COALESCE(b.hide_logo,0) AS hide_logo
            FROM clients cl
            JOIN client_service_keywords csk ON csk.client_id = cl.id
            JOIN service_keywords sk ON sk.id = csk.service_keyword_id AND sk.is_active = 1
            LEFT JOIN guide_client_blurbs b ON b.guide_id = ? AND b.client_id = cl.id
            WHERE cl.is_active = 1 AND COALESCE(cl.is_placeholder, 0) = 0 AND COALESCE(b.hidden, 0) = 0
              AND COALESCE(NULLIF(sk.page_slug, ''), sk.slug) IN ($ph)
            GROUP BY cl.id
            ORDER BY so, cl.id");
        $st->execute(array_merge([$guideId], $slugs));
        $byCity = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $cl) $byCity[$cl['city_slug'] ?: 'other'][] = $cl;
        if (!$byCity) return '';
        uasort($byCity, fn($a, $b) => count($b) <=> count($a));

        // 每組標題：這組店家地址都在同一個縣市、又跟歸類城市不同（例：佳傳在新竹縣竹北、歸 hsinchu），照地址寫
        $labels = [];
        foreach ($byCity as $city => $list) {
            $cityName = $cityMap[$city] ?? '其他地區';
            $ctys = array_map(fn($c) => guideClientCounty((string)$c['address']), $list);
            $labels[$city] = (!in_array('', $ctys, true) && count(array_unique($ctys)) === 1 && $ctys[0] !== $cityName) ? $ctys[0] : $cityName;
            $short = mb_strlen($labels[$city]) === 3 ? preg_replace('/[市縣]$/u', '', $labels[$city]) : $labels[$city];
            $jump[$short] = ($jump[$short] ?? 0) + count($list);
        }

        ob_start(); ?>
<div class="gc-panel" id="gc-list">
<?php if (count($byCity) > 1): ?>
  <nav class="gc-chips" aria-label="依縣市看名單">
  <?php foreach ($byCity as $city => $list): ?><a href="#city-<?= h($city) ?>"><?= h($labels[$city]) ?>・<?= count($list) ?> 家</a><?php endforeach; ?>
  </nav>
<?php endif; ?>
<?php foreach ($byCity as $city => $list): $cityName = $cityMap[$city] ?? '其他地區'; ?>
  <h3 class="gc-city" id="city-<?= h($city) ?>"><?= h($labels[$city]) ?><span><?= count($list) ?> 家</span></h3>
  <div class="gc-list">
  <?php foreach ($list as $cl):
      $url = clientStoreUrl($cl); $name = (string)$cl['brand_name'];
      $dist = guideClientDistrict((string)$cl['address']);
      $cty = guideClientCounty((string)$cl['address']); $place = ($cty !== '' && $cty !== $cityName) ? $cty : $cityName;
      // 照片：攻略專用照 → 沒有就放標誌／主圖（整張縮進框裡）→ 都沒有就放店名
      $photo = trim((string)$cl['photo']); $fit = false; $phUrl = '';
      if ($photo !== '' && $photo !== 'none') { $phUrl = mediaUrl($photo); }
      elseif ($photo === '') {
          $fb = trim((string)($cl['logo_path'] ?: $cl['hero_image_path']));
          if ($fb !== '') { $phUrl = mediaUrl($fb); $fit = true; }
      }
      $logo = (!$fit && !(int)$cl['hide_logo'] && guideLogoOk((string)$cl['logo_path'])) ? mediaUrl($cl['logo_path']) : '';
      $tel = guideTelHref((string)$cl['phone']);
      $items[] = ['name' => $name, 'url' => $url]; ?>
    <article class="gc-card">
      <a class="gc-ph<?= $fit ? ' gc-ph--fit' : '' ?>" href="<?= h($url) ?>">
        <?php if ($phUrl): ?><img src="<?= h($phUrl) ?>" alt="<?= h($name) ?>" loading="lazy" decoding="async" width="960" height="600"><?php else: ?><span class="gc-ph-name"><?= h($name) ?></span><?php endif; ?>
        <span class="gc-loc"><?= h($place . $dist) ?></span>
      </a>
      <?php if ($logo): ?><span class="gc-logo" style="background-image:url('<?= h($logo) ?>')"></span><?php endif; ?>
      <div class="gc-body">
        <h4 class="gc-name"><a href="<?= h($url) ?>"><?= h($name) ?></a></h4>
        <?php if ($cl['type_label'] !== ''): ?><span class="gc-type"><?= h($cl['type_label']) ?></span><?php endif; ?>
        <?php if ($cl['blurb'] !== ''): ?><p class="gc-blurb"><?= h($cl['blurb']) ?></p><?php endif; ?>
        <div class="gc-btns">
          <a class="gc-b1" href="<?= h($url) ?>">看店家介紹 →</a>
          <?php if ($tel): ?><a class="gc-b2" href="<?= h($tel) ?>" aria-label="打電話給<?= h($name) ?>"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/></svg>打電話</a><?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
<?php endforeach; ?>
</div>
<?php   return ob_get_clean();
    }, $html);

    // 內文第一段後面加「本篇收錄 N 家／直接看名單」，讓讀者一進來就知道下面有名單
    $total = count($items);
    $pos = stripos($html, '</p>');
    if ($total > 0 && $pos !== false) {
        $parts = [];
        foreach ($jump as $c => $n) $parts[] = h($c) . ' ' . $n;
        $target = preg_match('/id=["\']list["\']/', $html) ? '#list' : '#gc-list';
        $bar = '<a class="gc-jump" href="' . $target . '"><span class="gc-jump-t">本篇收錄 <b>' . $total . ' 家</b>：' . implode('・', $parts) . '</span><span class="gc-jump-btn">直接看名單 ↓</span></a>';
        $html = substr_replace($html, $bar, $pos + 4, 0);
    }

    return [$html, $items];
}

/** 名單卡片樣式（只在有名單的攻略頁輸出一次）。按鈕底色 #D23C17 配白字對比 4.7、橘字 #C2370F 對比 5.4 */
function guideClientBlocksCss(): string {
    return '<style>
.g-guide-body #list,.g-guide-body .gc-city{scroll-margin-top:90px}
.g-guide-body .gc-jump{display:flex;align-items:center;flex-wrap:wrap;gap:6px 10px;background:#FFF1EC;border:1.5px solid #FFC9B8;border-radius:14px;padding:12px 14px 12px 18px;margin:0 0 1.6em;color:var(--g-ink);font-size:1rem;line-height:1.6;text-decoration:none}
.g-guide-body .gc-jump b{color:#C2370F}
.g-guide-body .gc-jump-btn{margin-left:auto;background:#D23C17;color:#fff;font-weight:800;font-size:.92rem;padding:7px 16px;border-radius:999px;white-space:nowrap}
.g-guide-body .gc-jump:hover .gc-jump-btn{background:#B5300F}
.gc-panel{background:#FFF8F4;border:1px solid #F3E3DA;border-radius:20px;padding:20px 22px 26px;margin:8px 0 32px}
.gc-chips{display:flex;flex-wrap:wrap;gap:8px;margin:2px 0 6px}
.g-guide-body .gc-chips a{background:#fff;border:1.5px solid #FFB9A5;color:#C2370F;font-weight:800;font-size:.9rem;line-height:1.4;padding:6px 14px;border-radius:999px;text-decoration:none}
.g-guide-body .gc-chips a:hover{background:#FFF1EC}
.g-guide-body .gc-city{display:flex;align-items:center;gap:8px;font-size:1.25rem;font-weight:900;color:var(--g-ink);margin:22px 0 12px;padding:0;border:0}
.g-guide-body .gc-city::before{content:none}
.gc-city span{background:#D23C17;color:#fff;font-size:.78rem;font-weight:800;line-height:1.4;padding:3px 10px;border-radius:999px}
.gc-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.gc-card{display:flex;flex-direction:column;background:#fff;border:1px solid #ece2d8;border-radius:16px;overflow:hidden;box-shadow:0 4px 14px rgba(60,30,10,.06);transition:box-shadow .2s,transform .2s}
.gc-card:hover{box-shadow:0 12px 28px rgba(60,30,10,.12);transform:translateY(-2px)}
.g-guide-body .gc-ph{position:relative;display:block;aspect-ratio:16/10;background:#F6F1EA;overflow:hidden;text-decoration:none}
.g-guide-body .gc-ph img{display:block;width:100%;height:100%;object-fit:cover;margin:0;border-radius:0;box-shadow:none;max-width:none}
.g-guide-body .gc-ph--fit img{object-fit:contain;padding:12% 18%;box-sizing:border-box}
.gc-ph-name{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:0 12%;text-align:center;font-size:1.3rem;font-weight:900;line-height:1.5;color:#7a5a1f;background:linear-gradient(135deg,#FFF1E8,#F3E4D2)}
.gc-loc{position:absolute;left:12px;top:12px;background:rgba(255,255,255,.95);color:var(--g-ink);font-size:.78rem;font-weight:800;line-height:1.3;padding:4px 10px;border-radius:999px}
.gc-logo{position:relative;z-index:1;display:block;width:58px;height:58px;margin:-30px 0 0 16px;border-radius:50%;background:#fff center/76% no-repeat;border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.16)}
.gc-body{display:flex;flex-direction:column;flex:1;padding:16px 18px 18px}
.gc-logo+.gc-body{padding-top:8px}
.g-guide-body .gc-name{font-size:1.15rem;font-weight:900;line-height:1.4;margin:0;color:var(--g-ink)}
.g-guide-body .gc-name a{color:inherit;text-decoration:none}
.g-guide-body .gc-name a:hover{color:#C2370F}
.gc-type{font-size:.84rem;font-weight:800;color:#C2370F;margin-top:3px}
.g-guide-body .gc-blurb{font-size:.95rem;line-height:1.75;color:#3d3830;margin:10px 0 16px}
.gc-btns{display:flex;gap:8px;margin-top:auto}
.g-guide-body .gc-b1{flex:1;text-align:center;background:#D23C17;color:#fff;font-weight:800;font-size:.95rem;line-height:1.4;padding:11px 10px;border-radius:10px;text-decoration:none}
.g-guide-body .gc-b1:hover{background:#B5300F;color:#fff}
.g-guide-body .gc-b2{display:inline-flex;align-items:center;justify-content:center;gap:5px;background:#fff;border:1.5px solid #e2d8cd;color:var(--g-ink);font-weight:700;font-size:.92rem;line-height:1.4;padding:10px 14px;border-radius:10px;text-decoration:none;white-space:nowrap}
.g-guide-body .gc-b2:hover{border-color:#C2370F;color:#C2370F}
@media(max-width:640px){.gc-list{grid-template-columns:1fr}.gc-panel{padding:16px 12px 20px;border-radius:16px}.g-guide-body .gc-jump-btn{margin-left:0}}
</style>';
}
