<?php
/**
 * site/layout_head.php
 * 共用前台 Header — 透過 $slug 與 $site 動態渲染
 * 需在引入前定義：$site, $slug, $pageKey
 */
require_once __DIR__ . '/../includes/seo_schema.php';

$client   = $site['client'];
$theme    = $site['theme'];
$social   = $site['social'];
$services = $site['services'];
$seo      = getSeo($site, $pageKey);

// ── Mini-site 模板客戶欄位覆寫（只影響小官網渲染，不動 clients 主檔 / 行銷頁）──
// 模板放 _client_override.php（return 欄位=>值）→ 覆寫 $client（topbar / JSON-LD / meta fallback 都吃到）
$_mtplCliOv = $client['minisite_template'] ?? '_default';
if ($_mtplCliOv !== '_default') {
    $_cliOvFile = __DIR__ . '/../templates/minisite/' . preg_replace('/[^a-z0-9_-]/i', '', $_mtplCliOv) . '/_client_override.php';
    if (is_file($_cliOvFile)) {
        $_cliOv = include $_cliOvFile;
        if (is_array($_cliOv)) { $client = array_merge($client, $_cliOv); $site['client'] = $client; }
    }
}

// ─── 多縣市覆寫 ─────────────────────────────────────────────
// 若 $_GET['city'] 是該客戶有設 minisite_* 覆寫的城市，把 client_city_pages 對應
// row 覆寫上 $client（不破壞既有「沒覆寫就 fallback 主檔」的邏輯）。
$cityVariants = [];          // [city_slug => row] 該客戶所有啟用城市
$currentCity  = '';          // 目前頁面對應城市 slug（空字串=不是城市變體頁）
try {
    $cvStmt = getDB()->prepare("SELECT city_slug, city_label, brand_name, hero_image_path,
        minisite_meta_title, minisite_meta_desc, minisite_keywords, minisite_og_image, minisite_intro_html
        FROM client_city_pages
        WHERE client_id=? AND is_active=1
          AND (COALESCE(minisite_meta_title,'')<>''
            OR COALESCE(minisite_meta_desc,'') <>''
            OR COALESCE(minisite_intro_html,'')<>''
            OR COALESCE(minisite_keywords,'')  <>'')
        ORDER BY sort_order, id");
    $cvStmt->execute([(int)$client['id']]);
    foreach ($cvStmt->fetchAll() as $cv) $cityVariants[$cv['city_slug']] = $cv;
} catch (\Throwable $e) { /* client_city_pages 表未建或欄位未 migrate */ }

$reqCity = strtolower(preg_replace('/[^a-z]/', '', $_GET['city'] ?? ''));
if ($reqCity !== '' && isset($cityVariants[$reqCity])) {
    $currentCity = $reqCity;
    $cv = $cityVariants[$reqCity];
    // 覆寫到 $client，沒填的欄位保留原值（COALESCE 行為）
    foreach (['minisite_meta_title','minisite_meta_desc','minisite_keywords','minisite_og_image'] as $k) {
        if (!empty($cv[$k])) $client[$k] = $cv[$k];
    }
    if (!empty($cv['brand_name']))          $client['brand_name']       = $cv['brand_name'];
    if (!empty($cv['hero_image_path']))     $client['hero_image_path']  = $cv['hero_image_path'];
    if (!empty($cv['minisite_intro_html'])) $client['about_text']       = $cv['minisite_intro_html'];
}

// Mini-site SEO 優先級：頁面 SEO（service_detail 等預設）> client 自訂 minisite_meta_* > 自動組
// fallback 依 pageKey 自動差異化，避免 home/services/cases/testimonials 撞同一組 meta（SEO 互蠶食）
$_brand    = $client['brand_name'] ?? '';
$_tagline  = $client['tagline'] ?? '';
$_about    = $client['about_text'] ?? '';
$_svcNames = array_slice(array_filter(array_map(fn($s) => $s['name'] ?? '', $services ?? [])), 0, 4);
$_svcList  = implode('、', $_svcNames);

$_autoTitle = match ($pageKey) {
    'services'     => "服務項目｜{$_brand}" . ($_svcList ? "（{$_svcList}）" : ''),
    'cases'        => "施工案例 Before / After｜{$_brand}",
    'testimonials' => "{$_brand}評價・客戶分享｜真實口碑推薦",
    'articles'     => "專欄文章｜{$_brand}",
    'contact'      => "聯絡我們｜{$_brand}",
    default        => $_brand . ($_tagline ? "｜{$_tagline}" : ''),  // home + fallback
};
$_autoDesc = match ($pageKey) {
    'services'     => "{$_brand}專業服務項目" . ($_svcList ? "：{$_svcList}。" : '。') . "詳細服務內容、流程說明，免費場勘估價。",
    'cases'        => "{$_brand}真實施工案例 Before / After 對比照片與成果說明，看實際施作品質再決定。",
    'testimonials' => "{$_brand}真實客戶評價與口碑分享，看完整服務心得與推薦再決定。",
    'articles'     => "{$_brand}專業知識文章、案例分享、選購指南。",
    'contact'      => "{$_brand}聯絡資訊：電話、LINE、地址。免費場勘估價，加 LINE 或來電諮詢。",
    default        => $_about ? mb_strimwidth(strip_tags($_about), 0, 150, '…') : '',  // home
};

// ── 自訂小官網模板：sub-page meta 改用模板 nav 標籤（取代清潔/服務業寫死用語，貼題且各頁差異化）──
// 只在客戶有自訂 minisite_template 且該頁有 pages 標籤時觸發；否則維持原 pageKey 預設。
$_mtplMeta = $client['minisite_template'] ?? '_default';
if ($_mtplMeta !== '_default' && in_array($pageKey, ['services', 'cases', 'testimonials'], true)) {
    require_once __DIR__ . '/../includes/minisite_template_loader.php';
    $_tplPages = minisiteTemplatePages($_mtplMeta);
    if (!empty($_tplPages[$pageKey])) {
        $_lbl = $_tplPages[$pageKey];
        $_autoTitle = "{$_lbl}｜{$_brand}" . ($_tagline ? "・{$_tagline}" : '');
        $_autoDesc  = "{$_brand}{$_lbl}"
            . ($_svcList ? "──{$_svcList}。" : '。')
            . ($_about ? mb_strimwidth(strip_tags($_about), 0, 90, '…') : '');
    }
}

$metaTitle = $seo['meta_title']
    ?? (!empty($client['minisite_meta_title']) ? $client['minisite_meta_title'] : $_autoTitle);
$metaDesc  = $seo['meta_desc']
    ?? (!empty($client['minisite_meta_desc']) ? $client['minisite_meta_desc'] : $_autoDesc);
// canonical：呼叫者可預先設定（如 service_detail.php），否則由 pageKey 自動算
$canonicalUrl = $canonicalUrl ?? getCanonicalUrl($slug, $pageKey);
// 城市變體 canonical 覆寫：{sub}.gomag.com.tw/{city}（prod）或 ?city= 形式（local/staging）
if ($currentCity !== '' && $pageKey === 'home') {
    $_mb = (IS_LOCAL || IS_STAGING) ? BASE_URL . '/site' : 'https://' . $slug . '.' . clientMinisiteDomain($client);
    $canonicalUrl = (IS_LOCAL || IS_STAGING)
        ? $_mb . '/index.php?sub=' . urlencode($slug) . '&city=' . urlencode($currentCity)
        : $_mb . '/' . rawurlencode($currentCity);
}
$ogImage   = $seo['og_image']
    ?? (!empty($client['minisite_og_image']) ? (str_starts_with($client['minisite_og_image'], 'http') ? $client['minisite_og_image'] : BASE_URL . '/' . $client['minisite_og_image']) : ($client['hero_image_path'] ? BASE_URL . '/' . $client['hero_image_path'] : ''));
// LINE URL：line_url 直填 > line_id 自動組 > 沒設則 ''（templates 用 if 判斷）
$lineUrl = '';
if (!empty($social['line_url']) && filter_var($social['line_url'], FILTER_VALIDATE_URL)) {
    $lineUrl = $social['line_url'];
} elseif (!empty($social['line_id'])) {
    $rawId = ltrim(trim($social['line_id']), '@');
    // 過濾中文/特殊符號（LINE OA ID 只能 a-z 0-9 - _）
    if (preg_match('/^[a-zA-Z0-9_\-]+$/', $rawId)) {
        $lineUrl = 'https://line.me/R/ti/p/@' . $rawId;
    }
}
$fbUrl     = $social['fb_page_url']  ?? '#';
$phone     = $client['phone']        ?? '';
$_ind = $client['industry'] ?? '';
$_isFood = (bool)preg_match('/(餐|食|料理|咖啡|甜點|甜品|烘焙|燒肉|牛排|火鍋|鍋物|壽司|麵|飯|披薩|拉麵|烤|飲料|手搖|茶飲|甜|蛋糕|麵包|食坊|食堂|宵夜)/u', $_ind);
// ⚠️ 只在 _default 模板時才套「design 行業自動深色」。
// 有自訂 minisite_template 的客戶（如麥田 myturn-precision 是淺色）由模板自己定調，
// 否則會被強制轉深色。lanhung/artru/designdemo 皆為 _default，維持原深色不受影響。
$_mtplDesignGate = $client['minisite_template'] ?? '_default';
$_isDesignIndustry = ($_mtplDesignGate === '_default')
    && !$_isFood
    && (bool)preg_match('/(室內設計|室內裝修|室內裝潢|空間設計|空間規劃|裝潢設計|建築設計|商空設計|店面設計)/u', $_ind);
$_casesLabel = $_isFood ? '料理作品' : '施工案例';
$_casesIcon  = $_isFood ? '🍽️' : '📸';
$_logoIcon   = $_isFood ? '🍝' : '🌊';

// ─── Mini-site template nav override（Phase 4 脫鉤系統）──
// 若客戶模板 meta.json 有 pages 對應表，用模板的 nav 文字（且模板沒列的 sub-page 就隱藏）
require_once __DIR__ . '/../includes/minisite_template_loader.php';
$_mtpl_nav = $client['minisite_template'] ?? '_default';
$_navPages = ($_mtpl_nav !== '_default') ? minisiteTemplatePages($_mtpl_nav) : [];
$_hideEmoji = ($_mtpl_nav !== '_default') && minisiteTemplateHidesEmoji($_mtpl_nav);
$_servicesLabel = $_navPages['services'] ?? '服務項目';
$_casesLabelOverride = $_navPages['cases'] ?? $_casesLabel;
$_testimonialsLabel  = $_navPages['testimonials'] ?? '客戶好評';
$_articlesLabel      = $_navPages['articles'] ?? '專欄';
$_showServices       = empty($_navPages) || isset($_navPages['services']);
$_showCases          = empty($_navPages) || isset($_navPages['cases']);
$_showTestimonials   = empty($_navPages) || isset($_navPages['testimonials']);
$_showArticlesNav    = empty($_navPages) || isset($_navPages['articles']);

// 該客戶是否有發過專欄文章（決定是否顯示「專欄」nav）
$_hasArticles = false;
try {
    $_artCheck = getDB()->prepare("SELECT 1 FROM articles WHERE client_id=? AND is_active=1 LIMIT 1");
    $_artCheck->execute([(int)$client['id']]);
    $_hasArticles = (bool)$_artCheck->fetch();
} catch (Exception $e) { /* articles 表可能還沒建 */ }

// 專欄列表 URL（prod 用 /column 對齊旭森；staging 用 articles.php?sub=）
$_columnUrl = (IS_LOCAL || IS_STAGING)
    ? BASE_URL . '/site/articles.php?sub=' . urlencode($slug)
    : 'https://' . $slug . '.' . clientMinisiteDomain($client) . '/column';
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php $gaTrackingId = getPlatformSetting('ga_tracking_id', ''); ?>
<?php if ($gaTrackingId): ?>
<!-- Google Analytics 4（小官網；與主站同一 property，GA 報表用 hostname 維度區分 rre.gomag.com.tw vs www）-->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= h($gaTrackingId) ?>"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', '<?= h($gaTrackingId) ?>');
</script>
<?php endif; ?>
<?php
// favicon：客戶專屬方形圖示 > 客戶 logo > gomag 預設（讓 Google/分頁顯示店家自己的 logo）
// 用本子網域 host（非 www），Google favicon 需與頁面同 host 才會採用
$_favSlug = $client['subdomain'] ?: ($client['slug'] ?? '');
$_favHost = (IS_LOCAL || IS_STAGING) ? BASE_URL : 'https://' . $_favSlug . '.' . clientMinisiteDomain($client);
$_favFile = 'uploads/brand/favicon-' . $_favSlug . '.png';
if ($_favSlug && is_file(dirname(__DIR__) . '/' . $_favFile)) {
    $_favUrl = $_favHost . '/' . $_favFile;
} elseif (!empty($client['logo_path']) && is_file(dirname(__DIR__) . '/' . $client['logo_path'])) {
    $_favUrl = $_favHost . '/' . $client['logo_path'];
} else {
    $_favUrl = $_favHost . '/favicon.svg';
}
?>
<link rel="icon" href="<?= h($_favUrl) ?>">
<link rel="apple-touch-icon" href="<?= h($_favUrl) ?>">
<title><?= h($metaTitle) ?></title>
<meta name="description" content="<?= h($metaDesc) ?>">
<meta name="application-name" content="<?= h($_brand) ?>">
<link rel="canonical" href="<?= h($canonicalUrl) ?>">
<link rel="alternate" hreflang="zh-Hant" href="<?= h($canonicalUrl) ?>">
<link rel="alternate" hreflang="x-default" href="<?= h($canonicalUrl) ?>">
<?php
// link rel=sitemap：指向同 host 的 sitemap.xml（sitemap.php 會依 host 過濾，只列本子網域 URL）
$_siteSitemapHost = (IS_LOCAL || IS_STAGING) ? rtrim(BASE_URL, '/') : 'https://' . $slug . '.' . clientMinisiteDomain($client);
?>
<link rel="sitemap" type="application/xml" href="<?= h($_siteSitemapHost) ?>/sitemap.xml" title="Sitemap">
<meta property="og:site_name"   content="<?= h($_brand) ?>">
<meta property="og:title"       content="<?= h($seo['og_title'] ?? $metaTitle) ?>">
<meta property="og:description" content="<?= h($metaDesc) ?>">
<meta property="og:type"        content="website">
<meta property="og:url"         content="<?= h($canonicalUrl) ?>">
<?php if ($ogImage): ?>
<meta property="og:image"       content="<?= h($ogImage) ?>">
<meta name="twitter:card"       content="summary_large_image">
<meta name="twitter:image"      content="<?= h($ogImage) ?>">
<?php endif; ?>
<meta name="twitter:title"      content="<?= h($metaTitle) ?>">
<meta name="twitter:description" content="<?= h($metaDesc) ?>">
<?php outputJsonLd($site, $slug, $pageKey); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;500;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/gomag.css?v=<?= filemtime(__DIR__ . '/../assets/css/gomag.css') ?>">
<?php outputThemeCss($theme); /* 必須在 gomag.css 之後，讓客戶 theme 色 override 預設 */ ?>
<?php
// ── Mini-site template theme.css（Phase 4 脫鉤系統，必須在 outputThemeCss 之後才能覆寫）──
$_mtpl_cs = $client['minisite_template'] ?? '_default';
if ($_mtpl_cs !== '_default') {
    $_mtplCssPath = __DIR__ . "/../templates/minisite/{$_mtpl_cs}/theme.css";
    if (is_file($_mtplCssPath)) {
        $_mtplCssUrl = BASE_URL . "/templates/minisite/{$_mtpl_cs}/theme.css?v=" . filemtime($_mtplCssPath);
        echo '<link rel="stylesheet" href="' . htmlspecialchars($_mtplCssUrl, ENT_QUOTES) . "\">\n";
    }
}
?>
<style>
/* ══ RESET & BASE ══════════════════════════════════════════ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth;font-size:16px}
body{font-family:'Noto Sans TC',sans-serif;color:var(--g-ink-soft);background:var(--g-bg);line-height:1.7;padding-bottom:56px}
a{color:inherit;text-decoration:none}
img{max-width:100%;display:block}

/* ══ LAYOUT ════════════════════════════════════════════════ */
.container{max-width:1120px;margin:0 auto;padding:0 20px}
.section{padding:72px 0}
.section-sm{padding:48px 0}

/* ══ SECTION TITLE ═════════════════════════════════════════ */
.section-title{text-align:center;margin-bottom:48px}
.section-title .label{display:inline-block;background:rgba(var(--g-accent-rgb),.12);color:var(--g-accent);font-size:.75rem;font-weight:700;letter-spacing:.14em;padding:4px 14px;border-radius:20px;margin-bottom:12px}
.section-title h2{font-size:clamp(1.5rem,3vw,2rem);font-weight:900;color:var(--g-ink);line-height:1.3}
.section-title p{margin-top:12px;color:#666;font-size:.95rem;max-width:520px;margin-left:auto;margin-right:auto}

/* ══ TOPBAR（全 mini-site 隱藏：電話地址放 footer / contact 區即可，不疊在 logo 上）══ */
.topbar-strip{display:none !important;}

/* ══ HEADER ════════════════════════════════════════════════ */
.site-header{position:sticky;top:0;z-index:500;background:rgba(255,255,255,.97);backdrop-filter:blur(12px);border-bottom:1px solid rgba(var(--g-ink-rgb),.08);box-shadow:0 2px 20px rgba(0,0,0,.06)}
.header-inner{display:flex;align-items:center;justify-content:space-between;height:66px}
.site-logo{display:flex;align-items:center;gap:10px;font-weight:900;font-size:1.15rem;color:var(--g-ink)}
.site-logo img{height:40px;width:auto;object-fit:contain}
.logo-text .sub{display:block;font-size:.65rem;font-weight:400;color:#888;letter-spacing:.05em;margin-top:-2px}
.site-nav{display:none}
@media(min-width:768px){.site-nav{display:flex;align-items:center;gap:4px}}
.site-nav a{padding:8px 16px;border-radius:8px;font-size:.9rem;font-weight:600;color:var(--g-ink-soft);transition:all .2s;white-space:nowrap}
.site-nav a:hover,.site-nav a.active{background:rgba(var(--g-ink-rgb),.08);color:var(--g-ink)}
.site-nav .btn-contact{background:var(--g-ink);color:#fff!important;padding:8px 18px;border-radius:20px;margin-left:8px}
.site-nav .btn-contact:hover{filter:brightness(1.1)}
.nav-toggle{display:flex;align-items:center;justify-content:center;width:42px;height:42px;background:none;border:1.5px solid var(--g-ink);border-radius:8px;cursor:pointer;color:var(--g-ink);font-size:1.3rem;transition:all .2s}
.nav-toggle:hover{background:var(--g-ink);color:#fff}
@media(min-width:768px){.nav-toggle{display:none}}
.mobile-menu{display:none;flex-direction:column;background:#fff;border-top:1px solid rgba(var(--g-ink-rgb),.08);padding:12px 20px 16px;position:absolute;top:100%;left:0;right:0;box-shadow:0 8px 24px rgba(0,0,0,.1);z-index:199}
.mobile-menu.open{display:flex}
.mobile-menu a{padding:12px 0;border-bottom:1px solid #f0f0f0;font-size:.95rem;font-weight:600;color:var(--g-ink-soft);display:flex;align-items:center;gap:8px}
.mobile-menu a:last-child{border-bottom:none}
.mobile-menu a.highlight{color:var(--g-accent);font-weight:700;font-size:1.05rem}

/* ══ FLOAT LINE ════════════════════════════════════════════ */
.float-line{position:fixed;right:20px;bottom:80px;z-index:300;width:54px;height:54px;background:#06c755;border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 20px rgba(6,199,85,.4);transition:transform .2s,box-shadow .2s;animation:float-pulse 3s ease-in-out infinite}
.float-line:hover{transform:scale(1.1);box-shadow:0 6px 28px rgba(6,199,85,.5)}
.float-line svg{width:30px;height:30px;fill:#fff}
@keyframes float-pulse{0%,100%{box-shadow:0 4px 20px rgba(6,199,85,.4)}50%{box-shadow:0 4px 28px rgba(6,199,85,.65)}}

/* ══ BOTTOM TAB ════════════════════════════════════════════ */
.bottom-tabbar{position:fixed;bottom:0;left:0;right:0;height:56px;background:#fff;border-top:1px solid #e8e8e8;display:flex;z-index:300;box-shadow:0 -2px 16px rgba(0,0,0,.08)}
@media(min-width:768px){.bottom-tabbar{display:none}}
.tab-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;color:#999;font-size:.62rem;font-weight:600;cursor:pointer;transition:color .2s;text-decoration:none}
.tab-item.active{color:var(--g-ink)}
.tab-item:hover{color:var(--g-ink)}
.tab-item.accent{color:var(--g-accent)!important}
.tab-item .icon{font-size:1.25rem}

/* ══ BUTTONS ═══════════════════════════════════════════════ */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 28px;border-radius:50px;font-size:.9rem;font-weight:700;letter-spacing:.04em;cursor:pointer;border:2px solid transparent;transition:all .2s;white-space:nowrap}
.btn-primary{background:var(--g-ink);color:#fff;border-color:var(--g-ink)}
.btn-primary:hover{filter:brightness(1.1);transform:translateY(-1px);box-shadow:0 6px 20px rgba(var(--g-ink-rgb),.3)}
.btn-accent{background:var(--g-accent);color:#fff;border-color:var(--g-accent)}
.btn-accent:hover{filter:brightness(1.1);transform:translateY(-1px)}
.btn-outline{background:transparent;color:var(--g-ink);border-color:var(--g-ink)}
.btn-outline:hover{background:var(--g-ink);color:#fff}

/* ══ GRID ══════════════════════════════════════════════════ */
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:24px}
.grid-3{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}
.grid-4{display:grid;grid-template-columns:repeat(4,1fr);gap:20px}
@media(max-width:900px){.grid-3,.grid-4{grid-template-columns:1fr 1fr}}
@media(max-width:600px){.grid-2,.grid-3,.grid-4{grid-template-columns:1fr}}

/* ══ PAGE BANNER ═══════════════════════════════════════════ */
.page-banner{background:linear-gradient(135deg,var(--g-ink) 0%,rgba(var(--g-ink-rgb),.8) 100%);color:#fff;padding:52px 0 44px;text-align:center;position:relative;overflow:hidden}
.page-banner::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/svg%3E")}
.page-banner h1{font-size:clamp(1.6rem,4vw,2.4rem);font-weight:900;position:relative}
.page-banner p{margin-top:10px;opacity:.8;font-size:.95rem;position:relative}

/* ══ BREADCRUMB ════════════════════════════════════════════ */
.breadcrumb{padding:12px 0;font-size:.8rem;color:#999;display:flex;align-items:center;gap:6px}
.breadcrumb a{color:var(--g-ink)}
.breadcrumb a:hover{text-decoration:underline}

/* ══ FOOTER ════════════════════════════════════════════════ */
.site-footer{background:var(--g-ink);color:rgba(255,255,255,.8);padding:48px 0 24px;font-size:.875rem}
.footer-grid{display:grid;grid-template-columns:1.5fr 1fr 1fr;gap:40px;margin-bottom:40px}
@media(max-width:768px){.footer-grid{grid-template-columns:1fr;gap:28px}}
.footer-brand{font-size:1.1rem;font-weight:900;color:#fff;margin-bottom:10px}
.footer-tagline{font-size:.85rem;opacity:.7;margin-bottom:16px}
.footer-contact-item{display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:.875rem}
.footer-contact-item a{color:rgba(255,255,255,.8)}
.footer-contact-item a:hover{color:#fff}
.footer-h{font-weight:700;color:#fff;margin-bottom:14px;font-size:.875rem;letter-spacing:.05em}
.footer-link{display:block;color:rgba(255,255,255,.7);padding:4px 0;transition:color .2s}
.footer-link:hover{color:#fff}
.footer-social{display:flex;gap:10px;margin-top:14px}
.footer-social a{width:36px;height:36px;background:rgba(255,255,255,.1);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.95rem;transition:background .2s}
.footer-social a:hover{background:rgba(255,255,255,.25)}
.footer-bottom{border-top:1px solid rgba(255,255,255,.12);padding-top:20px;text-align:center;font-size:.8rem;opacity:.55}

/* ══ ANIMATE IN（CSS-only，不靠 IntersectionObserver）═════════ */
@keyframes site-fade-in {
  from { opacity: 0; transform: translateY(28px); }
  to   { opacity: 1; transform: none; }
}
.animate-in {
  opacity: 0;
  animation: site-fade-in .55s ease forwards;
}
.animate-in.visible { opacity: 1; transform: none; } /* 舊 IO 相容 */
.delay-1 { animation-delay: .1s; }
.delay-2 { animation-delay: .2s; }
.delay-3 { animation-delay: .3s; }
.delay-4 { animation-delay: .4s; }
@media (prefers-reduced-motion: reduce) {
  .animate-in { animation: none; opacity: 1; transform: none; }
}

/* ══ RICH CONTENT (Quill editor output: code-block / image / list / blockquote) ══ */
.rich-content img { max-width: 100%; height: auto; border-radius: 8px; margin: 16px 0; }
.rich-content pre.ql-syntax,
.rich-content pre { background: #1a1a1a; color: #e6edf3; padding: 14px 18px; border-radius: 6px; font-family: 'SF Mono', 'Menlo', 'Consolas', monospace; font-size: .85rem; overflow-x: auto; line-height: 1.6; margin: 12px 0; white-space: pre; }
.rich-content code:not(pre code) { background: #f3f4f6; color: #c7254e; padding: 2px 6px; border-radius: 3px; font-family: monospace; font-size: .9em; }
.rich-content a { color: var(--g-accent); text-decoration: underline; word-break: break-word; }
.rich-content blockquote { border-left: 3px solid var(--g-accent); padding: 4px 14px; margin: 12px 0; color: #666; font-style: italic; background: rgba(var(--g-accent-rgb),.04); }
.rich-content ul, .rich-content ol { margin: 8px 0 8px 24px; padding-left: 8px; }
.rich-content ul li, .rich-content ol li { margin: 4px 0; }
.rich-content h1, .rich-content h2, .rich-content h3, .rich-content h4 { margin: 20px 0 10px; font-weight: 800; line-height: 1.4; color: var(--g-ink); }
.rich-content p { margin: 8px 0; }
.rich-content iframe { max-width: 100%; }

<?php if (!empty($_isDesignIndustry)): /* design 行業：column/case-detail 內文對齊主頁深色主題＋ed-h2 襯線字風格 */ ?>
/* 字型襯線化 — 對齊主頁 ed-h1 / ed-h2 */
.rich-content h1, .rich-content h2, .rich-content h3, .rich-content h4 {
  font-family: 'Noto Serif TC', 'Times New Roman', serif !important;
  font-weight: 600 !important;
  line-height: 1.45 !important;
  letter-spacing: -.005em !important;
  margin: 36px 0 16px !important;
}
.rich-content h1 { font-size: clamp(1.7rem, 3.5vw, 2.2rem) !important; }
.rich-content h2 { font-size: clamp(1.35rem, 3vw, 1.75rem) !important; }
.rich-content h3 { font-size: clamp(1.1rem, 2.5vw, 1.35rem) !important; font-weight: 600 !important; }
.rich-content p, .rich-content ul, .rich-content ol { line-height: 2; }
.rich-content ul li, .rich-content ol li { margin: 6px 0; }
.ed-section-title {
  font-family: 'Noto Serif TC', 'Times New Roman', serif !important;
  font-weight: 600 !important;
  letter-spacing: -.005em;
}

/* === 深色主題 — 對齊主頁 #0a0a0a 主色 === */
body { background: #0a0a0a; }
.section { background: #0a0a0a !important; color: #c4bdb0; }
/* 內文文字 / 標題色 */
.rich-content { color: #c4bdb0 !important; }
.rich-content h1, .rich-content h2, .rich-content h3, .rich-content h4 { color: #f4ede0 !important; }
.rich-content strong { color: #f4ede0 !important; }
.rich-content blockquote { color: #b8b0a3 !important; background: rgba(255,255,255,.04) !important; border-left-color: #c8a57a !important; }
.rich-content a { color: #c8a57a !important; }
.rich-content ul li, .rich-content ol li { color: #c4bdb0; }
.ed-section-title { color: #f4ede0 !important; }
/* 相簿格子 */
.case-album-item { background: #1a1a1a !important; }
/* CTA / 替代背景區塊（原 var(--g-bg-alt) 是淡灰白底）改深色 */
[style*="background:var(--g-bg-alt)"],
[style*="background: var(--g-bg-alt)"] {
  background: #1a1a1a !important;
  border: 1px solid rgba(200,165,122,.18) !important;
}
[style*="background:var(--g-bg-alt)"] h3,
[style*="background: var(--g-bg-alt)"] h3 { color: #f4ede0 !important; }
[style*="background:var(--g-bg-alt)"] p,
[style*="background: var(--g-bg-alt)"] p { color: #c4bdb0 !important; }
/* 專欄列表卡片 — 從白底翻深色 */
.column-list-card {
  background: #1a1a1a !important;
  border: 1px solid rgba(200,165,122,.18) !important;
  box-shadow: 0 4px 16px rgba(0,0,0,.3) !important;
  color: #c4bdb0 !important;
}
.column-list-card:hover {
  border-color: rgba(200,165,122,.45) !important;
  box-shadow: 0 8px 24px rgba(0,0,0,.45) !important;
}
.column-list-card h3 { color: #f4ede0 !important; }
.column-list-card p { color: #a8a094 !important; }
.column-list-card > div:last-child > div:last-child { color: #7a7468 !important; }
<?php endif; ?>
</style>
</head>
<body>

<!-- Top Info Bar -->
<div class="topbar-strip">
  <div class="container inner">
    <div><?= $_hideEmoji ? '' : '📞 ' ?><?= h($phone) ?>&nbsp;&nbsp;<?= $_hideEmoji ? '' : '📍 ' ?><?= h($client['address'] ?? '') ?></div>
    <div class="links">
      <?php if ($lineUrl): ?><a href="<?= h($lineUrl) ?>" target="_blank"><?= $_hideEmoji ? 'LINE 聯絡' : '💬 LINE 聯絡' ?></a><?php endif; ?>
      <?php if ($fbUrl   !== '#'): ?><a href="<?= h($fbUrl)   ?>" target="_blank">📘 Facebook</a><?php endif; ?>
    </div>
  </div>
</div>

<!-- Header -->
<header class="site-header">
  <div class="container header-inner">
    <a href="<?= siteUrl($slug) ?>" class="site-logo">
      <?php if ($client['logo_path']): ?>
        <img src="<?= BASE_URL . '/' . h($client['logo_path']) ?>" alt="<?= h($client['brand_name']) ?>">
      <?php else: ?>
        <div style="width:40px;height:40px;background:var(--g-ink);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;color:#fff;flex-shrink:0;"><?= $_logoIcon ?></div>
      <?php endif; ?>
      <div class="logo-text">
        <?= h($client['brand_name']) ?>
        <?php if ($client['industry']): ?><span class="sub"><?= h($client['industry']) ?></span><?php endif; ?>
      </div>
    </a>

    <nav class="site-nav">
      <a href="<?= siteUrl($slug) ?>"             class="<?= $pageKey==='home'?'active':'' ?>">首頁</a>
      <?php if ($_showServices): ?>
      <a href="<?= siteUrl($slug,'services') ?>"  class="<?= $pageKey==='services'?'active':'' ?>"><?= h($_servicesLabel) ?></a>
      <?php endif; ?>
      <?php if ($_showCases): ?>
      <a href="<?= siteUrl($slug,'cases') ?>"     class="<?= $pageKey==='cases'?'active':'' ?>"><?= h($_casesLabelOverride) ?></a>
      <?php endif; ?>
      <?php if ($_hasArticles && $_showArticlesNav): ?>
        <a href="<?= h($_columnUrl) ?>" class="<?= in_array($pageKey,['articles','article_detail'])?'active':'' ?>"><?= h($_articlesLabel) ?></a>
      <?php endif; ?>
      <?php if ($_showTestimonials): ?>
      <a href="<?= siteUrl($slug,'testimonials') ?>" class="<?= $pageKey==='testimonials'?'active':'' ?>"><?= h($_testimonialsLabel) ?></a>
      <?php endif; ?>
      <?php if ($phone): ?>
        <a href="tel:<?= h(preg_replace('/[^0-9+]/','',$phone)) ?>" class="btn-contact"><?= $_hideEmoji ? '' : '📞 ' ?><?= h($phone) ?></a>
      <?php endif; ?>
    </nav>

    <button class="nav-toggle" onclick="toggleMobileMenu()" aria-label="選單">☰</button>
  </div>

  <nav class="mobile-menu" id="mobileMenu">
    <a href="<?= siteUrl($slug) ?>"            onclick="closeMobileMenu()"><?= $_hideEmoji ? '' : '🏠 ' ?>首頁</a>
    <?php if ($_showServices): ?>
    <a href="<?= siteUrl($slug,'services') ?>" onclick="closeMobileMenu()"><?= $_hideEmoji ? '' : '🛠️ ' ?><?= h($_servicesLabel) ?></a>
    <?php endif; ?>
    <?php if ($_showCases): ?>
    <a href="<?= siteUrl($slug,'cases') ?>"    onclick="closeMobileMenu()"><?= $_hideEmoji ? '' : ($_casesIcon . ' ') ?><?= h($_casesLabelOverride) ?></a>
    <?php endif; ?>
    <?php if ($_hasArticles && $_showArticlesNav): ?>
      <a href="<?= h($_columnUrl) ?>" onclick="closeMobileMenu()"><?= $_hideEmoji ? '' : '📝 ' ?><?= h($_articlesLabel) ?></a>
    <?php endif; ?>
    <?php if ($_showTestimonials): ?>
    <a href="<?= siteUrl($slug,'testimonials') ?>" onclick="closeMobileMenu()"><?= $_hideEmoji ? '' : '⭐ ' ?><?= h($_testimonialsLabel) ?></a>
    <?php endif; ?>
    <?php if ($phone): ?>
      <a href="tel:<?= h(preg_replace('/[^0-9+]/','',$phone)) ?>" class="highlight"><?= $_hideEmoji ? '' : '📞 ' ?><?= h($phone) ?></a>
    <?php endif; ?>
    <?php if ($lineUrl): ?>
      <a href="<?= h($lineUrl) ?>" class="highlight" target="_blank"><?= $_hideEmoji ? 'LINE 諮詢' : '💬 LINE 諮詢' ?></a>
    <?php endif; ?>
  </nav>
</header>

<?php if (($client['minisite_template'] ?? '') === 'clearwater'):
  // ── clearwater 專屬全螢幕雙語選單（參考 Okamoto Optics）──
  $_cwNav = [
    ['zh' => '首頁', 'en' => 'Home',     'href' => siteUrl($slug),            'subs' => []],
    ['zh' => '產品', 'en' => 'Products', 'href' => siteUrl($slug, 'services'), 'subs' => [
        ['t' => '全戶過濾・軟水', 'h' => siteUrl($slug, 'services')],
        ['t' => '廚下淨水器',     'h' => siteUrl($slug, 'services')],
    ]],
    ['zh' => '關於三源', 'en' => 'About', 'href' => siteUrl($slug, 'cases'),   'subs' => []],
  ];
  if (!empty($_hasArticles)) $_cwNav[] = ['zh' => '淨水攻略', 'en' => 'Guide', 'href' => $_columnUrl, 'subs' => []];
?>
<button class="cw-menu-btn" onclick="cwMenu(1)" aria-label="開啟選單"><span class="bars"><i></i><i></i></span>MENU</button>
<div class="cw-menu" id="cwMenu" aria-hidden="true">
  <div class="cw-menu-panel">
    <button class="cw-menu-close" onclick="cwMenu(0)" aria-label="關閉選單">✕</button>
    <nav class="cw-menu-grid">
      <?php foreach ($_cwNav as $n): ?>
      <div class="cw-menu-item">
        <a class="cw-menu-lead" href="<?= h($n['href']) ?>"><span class="en"><?= h($n['en']) ?></span><span class="zh"><?= h($n['zh']) ?></span></a>
        <?php foreach ($n['subs'] as $s): ?><a class="cw-menu-sub" href="<?= h($s['h']) ?>">— <?= h($s['t']) ?></a><?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </nav>
    <div class="cw-menu-foot">
      <div class="cw-menu-cta">
        <?php if ($lineUrl): ?><a class="cw-menu-entry" href="<?= h($lineUrl) ?>" target="_blank" rel="noopener">LINE 預約 <span>→</span></a><?php endif; ?>
        <?php if ($phone): ?><a class="cw-menu-tel" href="tel:<?= h(preg_replace('/[^0-9+]/','',$phone)) ?>"><?= h($phone) ?></a><?php endif; ?>
      </div>
      <p class="cw-menu-copy">© <?= date('Y') ?> 三源淨水設備 SANYUAN</p>
    </div>
  </div>
</div>
<script>
function cwMenu(o){var m=document.getElementById('cwMenu');if(!m)return;m.classList.toggle('open',!!o);m.setAttribute('aria-hidden',o?'false':'true');document.body.style.overflow=o?'hidden':'';}
document.addEventListener('keydown',function(e){if(e.key==='Escape')cwMenu(0);});
if(location.hash==='#menu')cwMenu(1);
</script>
<?php endif; ?>

<!-- Floating LINE -->
<?php if ($lineUrl): ?>
<a href="<?= h($lineUrl) ?>" class="float-line" target="_blank" title="LINE 聯絡我們">
  <svg viewBox="0 0 24 24"><path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/></svg>
</a>
<?php endif; ?>
