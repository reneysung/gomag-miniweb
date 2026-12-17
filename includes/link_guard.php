<?php
// includes/link_guard.php  ─  站內死連結防護（2026-12-12，Search Console Sitemap 404 通知後加）
//
// 攻略文 body_html、交叉頁 intro_html、舊店家 landing_extra_content 都是後台／每日 routine 寫進 DB 的 HTML，
// 裡面常有指向「還沒開」的 /city/{city}/{cat}/{svc} 或 /store/{slug}/{city} 連結，或舊系統留下的相對路徑。
// 這支在輸出前把這些連結處理掉，不改 DB 內容：
//   - 指向不存在的城市×分類頁／子服務頁 → 拿掉 <a>，留文字
//   - 指向不存在的城市行銷頁變體 /store/{slug}/{city}，但本店存在 → 改連本店 /store/{slug}
//   - 舊系統相對路徑（upload/xx.jpg、062680826.html…）→ 檔案在 /upload/ 就補斜線，不在就拿掉

/**
 * 城市×分類樞紐頁 /city/{city}/{cat} 會不會正常顯示（跟 citycat.php 的上架閘門同一套判斷，寧可放過不誤殺）。
 */
function linkGuardCityCatExists(PDO $db, string $city, string $cat, string $svc = ''): bool {
    static $memo = [];
    $key = "$city|$cat|$svc";
    if (isset($memo[$key])) return $memo[$key];

    $cityMap = getCityMap();
    if (!isset($cityMap[$city])) return $memo[$key] = false;

    $c = $db->prepare("SELECT id FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1");
    $c->execute([$cat]);
    $catId = (int)($c->fetchColumn() ?: 0);
    if (!$catId) return $memo[$key] = false;

    try {
        if ($svc !== '') {
            // 子服務頁：要有內容列才存在（citycat.php 同規則）；已併頁的子服務看目標頁
            $svcRedirects = ['wedding-banquet' => 'banquet'];
            $g = $db->prepare("SELECT 1 FROM geo_category_pages WHERE city_slug = ? AND category_id = ? AND service_slug = ? AND is_active = 1 LIMIT 1");
            $g->execute([$city, $catId, $svc]);
            if ($g->fetchColumn()) return $memo[$key] = true;
            if (isset($svcRedirects[$svc])) {
                $g->execute([$city, $catId, $svcRedirects[$svc]]);
                if ($g->fetchColumn()) return $memo[$key] = true;
            }
            return $memo[$key] = false;
        }
        // 樞紐頁：有交叉頁列（含子服務）就算存在
        $g = $db->prepare("SELECT 1 FROM geo_category_pages WHERE city_slug = ? AND category_id = ? AND is_active = 1 LIMIT 1");
        $g->execute([$city, $catId]);
        if ($g->fetchColumn()) return $memo[$key] = true;
    } catch (\Throwable $e) {
        return $memo[$key] = true;  // 表有問題時不動連結
    }
    // 或本城地址有該分類的店
    $s = $db->prepare("SELECT 1 FROM clients WHERE is_active = 1 AND category_id = ? AND city_slug = ? LIMIT 1");
    $s->execute([$catId, $city]);
    return $memo[$key] = (bool)$s->fetchColumn();
}

/**
 * /store/{slug}/{city}：回傳該連到的路徑；變體不存在但本店存在 → /store/{slug}；本店也不存在 → null（原樣保留，交給 store.php 的 301 表）。
 */
function linkGuardStoreVariantPath(PDO $db, string $slug, string $city): ?string {
    static $memo = [];
    $key = "$slug|$city";
    if (array_key_exists($key, $memo)) return $memo[$key];
    $st = $db->prepare("SELECT id, subdomain, slug FROM clients WHERE (subdomain = ? OR slug = ?) AND is_active = 1 LIMIT 1");
    $st->execute([$slug, $slug]);
    $cl = $st->fetch();
    if (!$cl) return $memo[$key] = null;
    $v = $db->prepare("SELECT 1 FROM client_city_pages WHERE client_id = ? AND city_slug = ? AND is_active = 1 LIMIT 1");
    $v->execute([(int)$cl['id'], $city]);
    if ($v->fetchColumn()) return $memo[$key] = "/store/$slug/$city";
    return $memo[$key] = "/store/$slug";
}

/**
 * 攻略文／交叉頁 HTML：處理站內 /city/ 與 /store/{slug}/{city} 死連結。
 */
function guardInternalLinks(string $html): string {
    if ($html === '' || stripos($html, '<a') === false) return $html;
    $db = getDB();
    return preg_replace_callback(
        '#<a\b([^>]*?)\bhref\s*=\s*(["\'])([^"\']*)\2([^>]*)>(.*?)</a>#is',
        function ($m) use ($db) {
            $href = $m[3];
            if (!preg_match('#^(?:https?://(?:www\.)?gomag\.com\.tw)?(/(?:city|store)/[^?\#]*)([?\#].*)?$#i', $href, $p)) return $m[0];
            $path = rtrim(strtolower($p[1]), '/');
            $tail = $p[2] ?? '';
            if (preg_match('#^/city/([a-z0-9-]+)/([a-z0-9-]+)(?:/([a-z0-9-]+))?$#', $path, $c)) {
                if (linkGuardCityCatExists($db, $c[1], $c[2], $c[3] ?? '')) return $m[0];
                return $m[5];  // 頁面不存在 → 只留文字
            }
            if (preg_match('#^/store/([a-z0-9_-]+)/([a-z][a-z0-9-]+)$#', $path, $s)) {
                $to = linkGuardStoreVariantPath($db, $s[1], $s[2]);
                if ($to === null || $to === $path) return $m[0];
                return '<a' . $m[1] . 'href=' . $m[2] . BASE_URL . $to . $tail . $m[2] . $m[4] . '>' . $m[5] . '</a>';
            }
            return $m[0];
        },
        $html
    ) ?? $html;
}

/**
 * 舊系統搬來的行銷頁 HTML：相對路徑 upload/xx 在 /store/{slug} 底下會變成 /store/upload/xx（404）。
 * 檔案確實在網站根目錄 /upload/ → 改成 /upload/xx；不在 → 圖片拿掉、連結只留文字。
 * 其他舊站相對連結（如 062680826.html）在新站一律打不開 → 只留文字。
 */
function guardLegacyRelativePaths(string $html): string {
    if ($html === '') return $html;
    $isRelative = fn(string $u) => $u !== '' && !preg_match('#^(?:[a-z][a-z0-9+.-]*:|/|\#|\?)#i', $u);
    $uploadUrl = function (string $u): ?string {
        if (!preg_match('#^(?:\./)?upload/([^?\#]+)#i', $u, $f)) return null;
        $name = rawurldecode($f[1]);
        if (str_contains($name, '..') || str_contains($name, "\0")) return null;
        return is_file(__DIR__ . '/../upload/' . $name) ? BASE_URL . '/upload/' . $f[1] : null;
    };
    // 圖片
    $html = preg_replace_callback('#<img\b[^>]*?\bsrc\s*=\s*(["\'])([^"\']*)\1[^>]*>#i', function ($m) use ($isRelative, $uploadUrl) {
        if (!$isRelative($m[2])) return $m[0];
        $to = $uploadUrl($m[2]);
        if ($to === null) return '';  // 檔案不存在 → 不輸出破圖
        return str_replace($m[1] . $m[2] . $m[1], $m[1] . htmlspecialchars($to, ENT_QUOTES) . $m[1], $m[0]);
    }, $html) ?? $html;
    // 連結
    $html = preg_replace_callback('#<a\b([^>]*?)\bhref\s*=\s*(["\'])([^"\']*)\2([^>]*)>(.*?)</a>#is', function ($m) use ($isRelative, $uploadUrl) {
        if (!$isRelative($m[3])) return $m[0];
        $to = $uploadUrl($m[3]);
        if ($to === null) return $m[5];
        return '<a' . $m[1] . 'href=' . $m[2] . htmlspecialchars($to, ENT_QUOTES) . $m[2] . $m[4] . '>' . $m[5] . '</a>';
    }, $html) ?? $html;
    return $html;
}

/**
 * 「前往官方網站」網址：沒寫 http(s):// 的舊資料在 /store/{slug} 底下會變成站內相對網址（404）。
 * 舊系統的 xxx.gomag.com.tw 子網域已不存在 → 不顯示按鈕；其他網域 → 補 https://。
 */
function normalizeExternalUrl(?string $url): string {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (preg_match('#^https?://#i', $url)) return $url;
    if (str_starts_with($url, '//')) return 'https:' . $url;
    if (preg_match('#^([a-z0-9-]+\.)+[a-z]{2,}(?:[/:?\#]|$)#i', $url)) {
        $host = strtolower(preg_replace('#[/:?\#].*$#', '', $url));
        if (preg_match('#\.(?:s?html?|php|aspx?|jsp)$#', $host)) return '';  // 舊站檔名，不是網域
        if ($host === 'gomag.com.tw' || str_ends_with($host, '.gomag.com.tw')) return '';
        return 'https://' . $url;
    }
    return '';  // 不是網址（如 062680826.html）→ 不顯示
}
