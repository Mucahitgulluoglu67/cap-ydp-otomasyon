<?php
require_once 'guvenlik.php';
yetki_kontrol(['ogrenci', 'koordinator', 'bolum_baskani']);

require_once 'baglanti.php';

$belge_id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
if (!$belge_id || $belge_id < 1) {
    http_response_code(400);
    exit('Geçersiz belge isteği.');
}

$sorgu = $db->prepare("SELECT id, ogrenci_id, belge_turu, dosya_yolu FROM belgeler WHERE id = ? AND iptal_mi = 0 LIMIT 1");
$sorgu->execute([$belge_id]);
$belge = $sorgu->fetch();

if (!$belge) {
    http_response_code(404);
    exit('Belge bulunamadı.');
}

// Öğrenci yalnızca KENDİ belgesini görebilir; başkasının belgesini isterse 403 döner
if ($_SESSION['rol'] === 'ogrenci' && (int) $belge['ogrenci_id'] !== (int) $_SESSION['kullanici_id']) {
    require __DIR__ . '/403.php';
    exit;
}

$dosya_adi = basename((string) $belge['dosya_yolu']);
$tam_yol = __DIR__ . '/uploads/' . $dosya_adi;

if (!is_file($tam_yol)) {
    http_response_code(404);
    exit('Belge dosyası sunucuda bulunamadı.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tam_yol) ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $dosya_adi . '"');
header('Content-Length: ' . filesize($tam_yol));
header('X-Content-Type-Options: nosniff');
readfile($tam_yol);
exit;