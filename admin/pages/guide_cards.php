<?php
// admin/pages/guide_cards.php ─ 主題攻略「自動店家名單」的每家卡片設定（2026-12-22）
// 名單本身是自動的：內文放 <!--clients:slug-->，標了該服務關鍵字的上架客戶都會列出。
// 這頁只管每家在「這篇攻略」裡的顯示：卡片照片、顯示名稱、類型、特色句、排序、隱藏、圓形標誌。
// 資料存 guide_client_blurbs（migration 204/205/207），前台渲染在 includes/guide_clients.php。
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/front_functions.php';   // getCityMap / mediaUrl / clientStoreUrl
require_once __DIR__ . '/../../includes/guide_clients.php';     // guideLogoOk
requireLogin();

if (currentAdmin()['role'] !== 'super') {
    setFlash('error', '只有 Super Admin 可管理攻略名單');
    redirect(BASE_URL . '/admin/index.php');
}

$pageTitle = '攻略名單卡片';
$db = getDB();
$cityMap = getCityMap();

/** 上傳的照片裁成 16:10、縮到 960×600 存 jpg；$fit=true 整張縮進框裡（有字的橫幅用）不裁切。回相對路徑或 false */
function guideCardSavePhoto(array $file, int $clientId, bool $fit, ?string &$reason): string|false {
    $reason = null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { $reason = '上傳失敗（錯誤碼 ' . ($file['error'] ?? '?') . '）'; return false; }
    if ($file['size'] > 15 * 1024 * 1024) { $reason = '圖片超過 15 MB'; return false; }
    $info = @getimagesize($file['tmp_name']);
    if (!$info) { $reason = '讀不到圖片（請用 JPG / PNG / WebP）'; return false; }
    [$w, $h, $type] = $info;
    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
        IMAGETYPE_PNG  => @imagecreatefrompng($file['tmp_name']),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file['tmp_name']),
        default => false,
    };
    if (!$src) { $reason = '不支援的格式（請用 JPG / PNG / WebP；iPhone 的 HEIC 請先轉 JPG）'; return false; }
    if ($w < 480) { $reason = "圖片太小（寬 {$w}px），至少要 480px 寬"; return false; }

    $W = 960; $H = 600;
    $dst = imagecreatetruecolor($W, $H);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    if ($fit) {
        $r = min($W / $w, $H / $h);
        $nw = (int)round($w * $r); $nh = (int)round($h * $r);
        imagecopyresampled($dst, $src, (int)(($W - $nw) / 2), (int)(($H - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
    } else {
        $tr = $W / $H;
        if ($w / $h > $tr) { $ch = $h; $cw = (int)round($h * $tr); } else { $cw = $w; $ch = (int)round($w / $tr); }
        imagecopyresampled($dst, $src, 0, 0, (int)(($w - $cw) / 2), (int)(($h - $ch) / 2), $W, $H, $cw, $ch);
    }
    $dir = __DIR__ . '/../../uploads/guides/cards/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'c' . $clientId . '_' . date('ymdHis') . '.jpg';
    $ok = imagejpeg($dst, $dir . $name, 80);
    imagedestroy($src); imagedestroy($dst);
    if (!$ok) { $reason = '存檔失敗（伺服器權限或空間）'; return false; }
    return 'uploads/guides/cards/' . $name;
}

// 有放自動名單的攻略
$guides = $db->query("SELECT id, slug, title, status, body_html FROM guides WHERE body_html LIKE '%<!--clients:%' ORDER BY (status='published') DESC, id DESC")->fetchAll();
$gid = (int)($_GET['guide'] ?? 0);
$guide = null;
foreach ($guides as $g) if ((int)$g['id'] === $gid) $guide = $g;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $guide) {
    verifyCsrf();
    $cid = (int)($_POST['client_id'] ?? 0);
    $cur = $db->prepare("SELECT photo FROM guide_client_blurbs WHERE guide_id = ? AND client_id = ?");
    $cur->execute([$gid, $cid]);
    $photo = (string)($cur->fetchColumn() ?: '');

    $mode = $_POST['photo_mode'] ?? 'keep';
    if ($mode === 'logo') $photo = '';
    if ($mode === 'none') $photo = 'none';
    if (!empty($_FILES['photo_file']['name'])) {
        $saved = guideCardSavePhoto($_FILES['photo_file'], $cid, !empty($_POST['photo_fit']), $reason);
        if ($saved === false) {
            setFlash('error', '照片沒換成：' . $reason);
            redirect(BASE_URL . '/admin/pages/guide_cards.php?guide=' . $gid . '#c' . $cid);
        }
        $photo = $saved;
    }

    $st = $db->prepare("INSERT INTO guide_client_blurbs (guide_id, client_id, display_name, type_label, blurb, sort_order, hidden, photo, hide_logo)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), type_label = VALUES(type_label), blurb = VALUES(blurb),
            sort_order = VALUES(sort_order), hidden = VALUES(hidden), photo = VALUES(photo), hide_logo = VALUES(hide_logo)");
    $st->execute([
        $gid, $cid,
        mb_substr(trim($_POST['display_name'] ?? ''), 0, 100),
        mb_substr(trim($_POST['type_label'] ?? ''), 0, 30),
        mb_substr(trim($_POST['blurb'] ?? ''), 0, 255),
        (int)($_POST['sort_order'] ?? 999),
        empty($_POST['hidden']) ? 0 : 1,
        $photo,
        empty($_POST['hide_logo']) ? 0 : 1,
    ]);
    setFlash('success', '✅ 已儲存（前台可能有快取，網址加 ?cb=1 看最新）');
    redirect(BASE_URL . '/admin/pages/guide_cards.php?guide=' . $gid . '#c' . $cid);
}

// 這篇的所有候選店家（含已隱藏的，才能取消隱藏）
$cards = [];
if ($guide) {
    preg_match_all('/<!--clients:([a-z0-9-]+(?:,[a-z0-9-]+)*)-->/', $guide['body_html'], $mm);
    $svcs = [];
    foreach ($mm[1] as $grp) foreach (explode(',', $grp) as $s) $svcs[] = $s;   // 記號可放多個服務，用逗號分開
    foreach (array_unique($svcs) as $svc) {
        $st = $db->prepare("SELECT cl.id, cl.slug, cl.subdomain, cl.brand_name, cl.city_slug, cl.address, cl.logo_path, cl.hero_image_path,
                   COALESCE(b.display_name,'') AS display_name, COALESCE(b.blurb,'') AS blurb, COALESCE(b.type_label,'') AS type_label,
                   COALESCE(b.sort_order, 999) AS so, COALESCE(b.hidden, 0) AS hidden, COALESCE(b.photo,'') AS photo, COALESCE(b.hide_logo, 0) AS hide_logo
            FROM clients cl
            JOIN client_service_keywords csk ON csk.client_id = cl.id
            JOIN service_keywords sk ON sk.id = csk.service_keyword_id AND sk.is_active = 1
            LEFT JOIN guide_client_blurbs b ON b.guide_id = ? AND b.client_id = cl.id
            WHERE cl.is_active = 1 AND COALESCE(cl.is_placeholder, 0) = 0
              AND COALESCE(NULLIF(sk.page_slug, ''), sk.slug) = ?
            GROUP BY cl.id
            ORDER BY COALESCE(b.hidden, 0), cl.city_slug, so, cl.id");
        $st->execute([$gid, $svc]);
        foreach ($st->fetchAll() as $r) { $r['svc'] = $svc; $cards[$r['id']] = $r; }
    }
}

require_once __DIR__ . '/../includes/layout_head.php';
?>

<div class="page-header">
  <div>
    <h1>🏪 攻略名單卡片</h1>
    <p style="color:var(--muted); margin-top:6px;">主題攻略內文的 <code>&lt;!--clients:服務--&gt;</code> 會自動列出標了該服務關鍵字的客戶。這裡設定每家在「這一篇」裡的照片、名稱、類型、特色句和排序；新簽客戶標好關鍵字就會自動出現，沒設照片會先用標誌。</p>
  </div>
  <a href="<?= BASE_URL ?>/admin/pages/guides.php" class="btn btn-ghost">← 攻略文</a>
</div>

<?php if ($flash): ?>
<div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-body" style="display:flex; gap:8px; flex-wrap:wrap;">
    <?php foreach ($guides as $g): ?>
    <a href="?guide=<?= (int)$g['id'] ?>" class="btn btn-sm <?= (int)$g['id'] === $gid ? 'btn-primary' : 'btn-ghost' ?>"<?= $g['status'] !== 'published' ? ' style="opacity:.6"' : '' ?>><?= h(mb_strimwidth(preg_replace('/｜.*$/u', '', $g['title']), 0, 30, '…')) ?></a>
    <?php endforeach; ?>
    <?php if (!$guides): ?><span style="color:var(--muted);">還沒有攻略放自動名單記號。</span><?php endif; ?>
  </div>
</div>

<?php if ($guide): ?>
<p style="margin:18px 0 10px; color:var(--muted);">
  <b style="color:var(--text);"><?= h($guide['title']) ?></b>　共 <?= count($cards) ?> 家候選（灰底＝已隱藏）
  <a href="<?= BASE_URL ?>/guide/<?= h($guide['slug']) ?>?cb=<?= time() ?>#list" target="_blank" rel="noopener" class="btn btn-sm btn-ghost" style="margin-left:8px;">🔍 看前台名單</a>
</p>
<p style="font-size:.85rem; color:var(--muted); margin:0 0 14px;">照片：會自動裁成 16:10（960×600）。有字的橫幅勾「整張放進去」就不裁切。照片用店家自己的或我們拍的，別用別人網站的圖。</p>

<?php foreach ($cards as $c):
    $photo = trim($c['photo']); $fit = false; $thumb = '';
    if ($photo !== '' && $photo !== 'none') $thumb = mediaUrl($photo);
    elseif ($photo === '' && ($fb = trim((string)($c['logo_path'] ?: $c['hero_image_path']))) !== '') { $thumb = mediaUrl($fb); $fit = true; }
    $logoOk = guideLogoOk((string)$c['logo_path']);
?>
<form method="POST" enctype="multipart/form-data" class="card" id="c<?= (int)$c['id'] ?>" style="margin-bottom:14px; scroll-margin-top:80px;<?= $c['hidden'] ? ' background:#f3f3f3;' : '' ?>">
  <input type="hidden" name="_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="client_id" value="<?= (int)$c['id'] ?>">
  <div class="card-body" style="display:grid; grid-template-columns:240px 1fr; gap:18px;">
    <div>
      <div style="aspect-ratio:16/10; border-radius:10px; overflow:hidden; background:#F6F1EA; display:flex; align-items:center; justify-content:center; border:1px solid var(--border);">
        <?php if ($thumb): ?>
        <img src="<?= h($thumb) ?>" alt="" style="width:100%; height:100%; object-fit:<?= $fit ? 'contain; padding:12% 18%; box-sizing:border-box' : 'cover' ?>;">
        <?php else: ?>
        <span style="font-weight:800; color:#7a5a1f; padding:0 10px; text-align:center;"><?= h($c['display_name'] ?: $c['brand_name']) ?></span>
        <?php endif; ?>
      </div>
      <div style="font-size:.78rem; color:var(--muted); margin-top:6px;">
        <?= $photo === 'none' ? '目前：不放照片，只顯示店名' : ($photo === '' ? '目前：沒設照片，用標誌／主圖' : '目前：攻略專用照片') ?>
      </div>
      <div class="form-group" style="margin:10px 0 6px;">
        <label style="font-size:.85rem;">換照片</label>
        <input type="file" name="photo_file" accept="image/jpeg,image/png,image/webp" class="form-control" style="font-size:.8rem;">
      </div>
      <label style="font-size:.8rem; display:block;"><input type="checkbox" name="photo_fit" value="1"> 整張放進去（不裁切）</label>
      <select name="photo_mode" class="form-control" style="margin-top:6px; font-size:.82rem;">
        <option value="keep">照片維持現狀</option>
        <option value="logo">改用標誌／主圖（清掉攻略照片）</option>
        <option value="none">不放照片，只顯示店名</option>
      </select>
    </div>
    <div>
      <div style="display:flex; justify-content:space-between; gap:10px; align-items:baseline;">
        <div style="font-weight:800; font-size:1.05rem;"><?= h($c['brand_name']) ?>
          <span style="font-weight:400; font-size:.8rem; color:var(--muted);">#<?= (int)$c['id'] ?>・<?= h($cityMap[$c['city_slug']] ?? '其他地區') ?>・<?= h($c['svc']) ?></span></div>
        <a href="<?= h(clientStoreUrl($c)) ?>" target="_blank" rel="noopener" style="font-size:.82rem;">店家頁 ↗</a>
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:10px;">
        <div class="form-group" style="flex:2; min-width:180px; margin:0;">
          <label style="font-size:.85rem;">顯示名稱（空＝用店名）</label>
          <input type="text" name="display_name" value="<?= h($c['display_name']) ?>" class="form-control" maxlength="100" placeholder="<?= h($c['brand_name']) ?>">
        </div>
        <div class="form-group" style="flex:1; min-width:140px; margin:0;">
          <label style="font-size:.85rem;">類型標籤</label>
          <input type="text" name="type_label" value="<?= h($c['type_label']) ?>" class="form-control" maxlength="30" placeholder="例：吃到飽">
        </div>
        <div class="form-group" style="width:90px; margin:0;">
          <label style="font-size:.85rem;">排序</label>
          <input type="number" name="sort_order" value="<?= (int)$c['so'] ?>" class="form-control">
        </div>
      </div>
      <div class="form-group" style="margin:10px 0 0;">
        <label style="font-size:.85rem;">特色句（一兩句，只寫店家頁／官網查得到的事）</label>
        <textarea name="blurb" class="form-control" rows="2" maxlength="255"><?= h($c['blurb']) ?></textarea>
      </div>
      <div style="display:flex; gap:18px; align-items:center; flex-wrap:wrap; margin-top:10px; font-size:.88rem;">
        <label><input type="checkbox" name="hidden" value="1" <?= $c['hidden'] ? 'checked' : '' ?>> 這篇不列這家</label>
        <label<?= $logoOk ? '' : ' style="color:var(--muted);" title="標誌太扁或沒有標誌，本來就不會放"' ?>><input type="checkbox" name="hide_logo" value="1" <?= $c['hide_logo'] ? 'checked' : '' ?>> 不放圓形標誌<?= $logoOk ? '' : '（目前本來就不會放）' ?></label>
        <span style="font-size:.78rem; color:var(--muted);">排序數字小的在前，同縣市一組；999＝沒指定</span>
        <button type="submit" class="btn btn-primary btn-sm" style="margin-left:auto;">💾 儲存這家</button>
      </div>
    </div>
  </div>
</form>
<?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout_foot.php'; ?>
