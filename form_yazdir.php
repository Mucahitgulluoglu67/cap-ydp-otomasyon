<?php
require_once 'guvenlik.php';
yetki_kontrol(['ogrenci', 'koordinator', 'bolum_baskani']);

require_once 'baglanti.php';

// Öğrenci sadece kendi formunu görebilir; koordinatör/başkan ?ogrenci_id= ile seçebilir
if ($_SESSION['rol'] === 'ogrenci') {
    $hedef_ogrenci_id = (int) $_SESSION['kullanici_id'];
} else {
    $hedef_ogrenci_id = filter_var($_GET['ogrenci_id'] ?? 0, FILTER_VALIDATE_INT);
    if (!$hedef_ogrenci_id || $hedef_ogrenci_id < 1) {
        http_response_code(400);
        exit('Geçerli bir öğrenci seçilmedi.');
    }
}

$ogr_sorgu = $db->prepare("SELECT id, kullanici_adi, ad_soyad, eposta, program_turu, kayit_tarihi FROM kullanicilar WHERE id = ? AND rol = 'ogrenci' LIMIT 1");
$ogr_sorgu->execute([$hedef_ogrenci_id]);
$ogrenci = $ogr_sorgu->fetch();

if (!$ogrenci) {
    http_response_code(404);
    exit('Öğrenci kaydı bulunamadı.');
}

// Öğrencinin dersleri (çıkarılanlar hariç)
$ders_sorgu = $db->prepare("
    SELECT * FROM ogrenci_dersleri
    WHERE ogrenci_id = ? AND iptal_mi = 0 AND durum <> 'cikarildi'
    ORDER BY akademik_yil_donem ASC, ders_kodu ASC
");
$ders_sorgu->execute([$hedef_ogrenci_id]);
$dersler = $ders_sorgu->fetchAll();

// Yürürlükteki yönerge versiyonu
$yonerge = $db->query("SELECT versiyon_kodu, cap_min_gano, yandal_min_gano FROM yonerge_kurallari WHERE aktif_mi = 1 ORDER BY id DESC LIMIT 1")->fetch();

// AKTS / Kredi özeti
$tamamlanan_akts = 0;
$tamamlanan_kredi = 0;
$planlanan_akts = 0;

foreach ($dersler as $d) {
    if ($d['durum'] === 'gecti' && $d['onay_durumu'] === 'onaylandi') {
        $tamamlanan_akts += (float) $d['akts'];
        $tamamlanan_kredi += (float) $d['kredi'];
    } elseif ($d['durum'] !== 'kaldi' && $d['onay_durumu'] !== 'reddedildi') {
        $planlanan_akts += (float) $d['akts'];
    }
}

$durum_etiketleri = [
    'planlandi' => 'Planlandı',
    'alindi'    => 'Alındı',
    'gecti'     => 'Geçti',
    'kaldi'     => 'Kaldı',
    'muaf'      => 'Muaf',
];
$onay_etiketleri = [
    'bekliyor'   => 'Onay Bekliyor',
    'onaylandi'  => 'Onaylandı',
    'reddedildi' => 'Reddedildi',
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FORM01 - ÇAP/YDP Ders Takip Formu (<?= e($ogrenci['kullanici_adi']) ?>)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; color: #111; }
        .form-sayfa {
            max-width: 900px;
            margin: 24px auto;
            background: #fff;
            padding: 36px 42px;
            box-shadow: 0 4px 18px rgba(0,0,0,.08);
        }
        .form-baslik { border-bottom: 2px solid #212529; padding-bottom: 12px; margin-bottom: 20px; }
        .imza-alani { margin-top: 48px; }
        .imza-kutu { border-top: 1px solid #444; padding-top: 8px; text-align: center; font-size: 0.9rem; }
        @media print {
            body { background: #fff !important; }
            .form-sayfa { margin: 0; padding: 12px; box-shadow: none; max-width: 100%; }
            .yazdir-gizle { display: none !important; }
        }
    </style>
</head>
<body>

<div class="container text-end mt-3 yazdir-gizle" style="max-width: 900px;">
    <button type="button" onclick="window.print()" class="btn btn-primary fw-bold">Yazdır / PDF Olarak Kaydet</button>
    <button type="button" onclick="window.close()" class="btn btn-outline-secondary ms-2">Kapat</button>
</div>

<div class="form-sayfa">
    <div class="form-baslik d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold mb-1">SELÇUK ÜNİVERSİTESİ — MÜHENDİSLİK FAKÜLTESİ</h5>
            <div class="text-muted small">Çift Anadal (ÇAP) / Yandal (YDP) Resmi Ders Takip ve Durum Formu</div>
        </div>
        <div class="text-end small">
            <div><strong>Belge Kodu:</strong> FORM01</div>
            <div><strong>Tarih:</strong> <?= e(date('d.m.Y')) ?></div>
            <?php if ($yonerge): ?>
                <div><strong>Yönerge:</strong> <?= e($yonerge['versiyon_kodu']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <table class="table table-bordered table-sm mb-4">
        <tbody>
            <tr>
                <th class="bg-light" style="width: 22%;">Öğrenci Adı Soyadı</th>
                <td style="width: 28%;"><?= e($ogrenci['ad_soyad']) ?></td>
                <th class="bg-light" style="width: 22%;">Öğrenci Numarası</th>
                <td style="width: 28%;"><?= e($ogrenci['kullanici_adi']) ?></td>
            </tr>
            <tr>
                <th class="bg-light">Program Türü</th>
                <td><?= e(mb_strtoupper((string)$ogrenci['program_turu'], 'UTF-8')) ?></td>
                <th class="bg-light">E-Posta</th>
                <td><?= e($ogrenci['eposta'] ?: '-') ?></td>
            </tr>
            <tr>
                <th class="bg-light">Tamamlanan AKTS / Kredi</th>
                <td><strong><?= e($tamamlanan_akts) ?> AKTS</strong> / <?= e($tamamlanan_kredi) ?> Kredi</td>
                <th class="bg-light">Planlanan / Süren AKTS</th>
                <td><?= e($planlanan_akts) ?> AKTS</td>
            </tr>
        </tbody>
    </table>

    <h6 class="fw-bold mb-2">Ders Takip Çizelgesi</h6>
    <table class="table table-bordered table-sm align-middle">
        <thead class="table-light">
            <tr>
                <th>Dönem</th>
                <th>Ders Kodu</th>
                <th>Ders Adı</th>
                <th class="text-center">Kredi</th>
                <th class="text-center">AKTS</th>
                <th class="text-center">Not</th>
                <th class="text-center">Durum</th>
                <th class="text-center">Onay</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($dersler) > 0): ?>
                <?php foreach ($dersler as $d): ?>
                    <tr>
                        <td><?= e($d['akademik_yil_donem']) ?></td>
                        <td><strong><?= e($d['ders_kodu']) ?></strong></td>
                        <td><?= e($d['ders_adi']) ?></td>
                        <td class="text-center"><?= e($d['kredi']) ?></td>
                        <td class="text-center"><?= e($d['akts']) ?></td>
                        <td class="text-center"><strong><?= $d['harf_notu'] ? e($d['harf_notu']) : '-' ?></strong></td>
                        <td class="text-center"><?= e($durum_etiketleri[$d['durum']] ?? $d['durum']) ?></td>
                        <td class="text-center"><?= e($onay_etiketleri[$d['onay_durumu']] ?? $d['onay_durumu']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" class="text-center py-3 text-muted">Kayıtlı ders bulunmamaktadır.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="row imza-alani g-4">
        <div class="col-4">
            <div class="imza-kutu">
                <strong>Öğrenci</strong><br>
                <?= e($ogrenci['ad_soyad']) ?><br>
                <span class="text-muted small">İmza / Tarih</span>
            </div>
        </div>
        <div class="col-4">
            <div class="imza-kutu">
                <strong>ÇAP / YDP Koordinatörü</strong><br>
                Ad Soyad<br>
                <span class="text-muted small">İmza / Tarih</span>
            </div>
        </div>
        <div class="col-4">
            <div class="imza-kutu">
                <strong>Bölüm Başkanı</strong><br>
                Ad Soyad<br>
                <span class="text-muted small">İmza / Tarih</span>
            </div>
        </div>
    </div>
</div>

</body>
</html>