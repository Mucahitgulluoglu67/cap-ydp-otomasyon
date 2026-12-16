<?php
require_once 'guvenlik.php';
yetki_kontrol(['ogrenci']);

require_once 'baglanti.php';

$kullanici_id = (int) $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tur = '';
$aktif_sekme = (($_GET['sekme'] ?? '') === 'belgeler') ? 'belgeler' : 'dersler';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
}

// Yeni Ders Talebi Formu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ders_talebi_gonder'])) {
    $katalog_id = (int) ($_POST['katalog_id'] ?? 0);
    $akademik_yil_donem = trim($_POST['akademik_yil_donem'] ?? '');

    if ($katalog_id > 0 && $akademik_yil_donem !== '') {
        $katalog_sorgu = $db->prepare("SELECT * FROM ders_katalogu WHERE id = :id AND aktif_mi = 1");
        $katalog_sorgu->execute(['id' => $katalog_id]);
        $secilen_ders = $katalog_sorgu->fetch();

        if ($secilen_ders) {
            $ekle = $db->prepare("
                INSERT INTO ogrenci_dersleri
                    (ogrenci_id, ders_kodu, ders_adi, kredi, akts, akademik_yil_donem, durum, onay_durumu, iptal_mi)
                VALUES
                    (:ogrenci_id, :ders_kodu, :ders_adi, :kredi, :akts, :akademik_yil_donem, 'planlandi', 'bekliyor', 0)
            ");
            $ekle->execute([
                'ogrenci_id' => $kullanici_id,
                'ders_kodu' => $secilen_ders['ders_kodu'],
                'ders_adi' => $secilen_ders['ders_adi'],
                'kredi' => $secilen_ders['kredi'],
                'akts' => $secilen_ders['akts'],
                'akademik_yil_donem' => $akademik_yil_donem
            ]);
            $mesaj = 'Ders talebiniz başarıyla kaydedildi.';
            $mesaj_tur = 'success';
        } else {
            $mesaj = 'Seçilen ders bulunamadı veya aktif değil.';
            $mesaj_tur = 'danger';
        }
    } else {
        $mesaj = 'Lütfen ders ve dönem bilgilerini eksiksiz girin.';
        $mesaj_tur = 'warning';
    }
}

// Yeni Belge Yükleme Formu (Boyut + Uzantı + Gerçek MIME Türü Denetimli)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['belge_yukle_gonder'])) {
    $aktif_sekme = 'belgeler';
    $izinli_turler = ['ÇAP Transkripti', 'Ana Dal Transkripti', 'Diğer'];
    $belge_turu = trim($_POST['belge_turu'] ?? '');
    $dosya = $_FILES['belge'] ?? null;
    $maks_boyut = 5 * 1024 * 1024; // 5 MB

    if (!in_array($belge_turu, $izinli_turler, true)) {
        $mesaj = 'Lütfen geçerli bir belge türü seçin.';
        $mesaj_tur = 'warning';
    } elseif (!$dosya || ($dosya['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $mesaj = 'Lütfen yüklenecek bir dosya seçin.';
        $mesaj_tur = 'warning';
    } elseif ($dosya['error'] !== UPLOAD_ERR_OK) {
        $mesaj = 'Dosya yüklenirken bir hata oluştu.';
        $mesaj_tur = 'danger';
    } elseif ($dosya['size'] > $maks_boyut) {
        $mesaj = 'Dosya boyutu en fazla 5 MB olabilir.';
        $mesaj_tur = 'warning';
    } else {
        $uzanti = strtolower(pathinfo($dosya['name'], PATHINFO_EXTENSION));
        $izinli_uzantilar = ['pdf', 'jpg', 'jpeg', 'png'];

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $gercek_mime = $finfo->file($dosya['tmp_name']);
        $izinli_mimeler = ['application/pdf', 'image/jpeg', 'image/png'];

        if (!in_array($uzanti, $izinli_uzantilar, true) || !in_array($gercek_mime, $izinli_mimeler, true)) {
            $mesaj = 'Yalnızca geçerli PDF, JPG, JPEG veya PNG dosyaları yükleyebilirsiniz.';
            $mesaj_tur = 'warning';
        } else {
            $uploads_dir = __DIR__ . '/uploads';
            if (!is_dir($uploads_dir)) {
                mkdir($uploads_dir, 0755, true);
            }

            $yeni_ad = 'belge_' . bin2hex(random_bytes(12)) . '.' . $uzanti;
            $hedef_yol = $uploads_dir . '/' . $yeni_ad;
            $dosya_yolu = 'uploads/' . $yeni_ad;

            if (move_uploaded_file($dosya['tmp_name'], $hedef_yol)) {
                $ekle = $db->prepare("
                    INSERT INTO belgeler
                        (ogrenci_id, yukleyen_id, belge_turu, dosya_yolu, onay_durumu)
                    VALUES
                        (:ogrenci_id, :yukleyen_id, :belge_turu, :dosya_yolu, 'bekliyor')
                ");
                $ekle->execute([
                    'ogrenci_id' => $kullanici_id,
                    'yukleyen_id' => $kullanici_id,
                    'belge_turu' => $belge_turu,
                    'dosya_yolu' => $dosya_yolu
                ]);
                $db->prepare("UPDATE ek_belge_talepleri SET durum = 'yuklendi' WHERE ogrenci_id = ? AND durum = 'bekliyor'")->execute([$kullanici_id]);
                $mesaj = 'Belge başarıyla yüklendi ve koordinatör onayına gönderildi.';
                $mesaj_tur = 'success';
            } else {
                $mesaj = 'Dosya kaydedilemedi. Lütfen tekrar deneyin.';
                $mesaj_tur = 'danger';
            }
        }
    }
}

$koordinator_id = 1;
$koordinator_sorgu = $db->query("SELECT id FROM kullanicilar WHERE rol = 'koordinator' ORDER BY id ASC LIMIT 1");
$koordinator_kayit = $koordinator_sorgu->fetch();
if ($koordinator_kayit) {
    $koordinator_id = (int) $koordinator_kayit['id'];
}

// Koordinatöre Mesaj Gönderme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mesaj_gonder'])) {
    $mesaj_metni = trim($_POST['mesaj_metni'] ?? '');

    if ($mesaj_metni !== '') {
        $ekle = $db->prepare("
            INSERT INTO mesajlar (gonderen_id, alici_id, mesaj)
            VALUES (:gonderen_id, :alici_id, :mesaj)
        ");
        $ekle->execute([
            'gonderen_id' => $kullanici_id,
            'alici_id' => $koordinator_id,
            'mesaj' => $mesaj_metni
        ]);
        header('Location: panel.php?sohbet=1');
        exit;
    }
}

// Not Girişi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['not_gir_gonder'])) {
    $ders_id = (int) ($_POST['ders_id'] ?? 0);
    $harf_notu = trim($_POST['harf_notu'] ?? '');
    $ders_durum = trim($_POST['durum'] ?? '');
    $izinli_harfler = ['AA', 'BA', 'BB', 'CB', 'CC', 'DC', 'DD', 'FD', 'FF'];
    $izinli_durumlar = ['gecti', 'kaldi'];

    if ($ders_id <= 0 || !in_array($harf_notu, $izinli_harfler, true) || !in_array($ders_durum, $izinli_durumlar, true)) {
        $mesaj = 'Lütfen harf notu ve durum bilgilerini geçerli şekilde seçin.';
        $mesaj_tur = 'warning';
    } else {
        $ders_kontrol = $db->prepare("
            SELECT id, harf_notu, onay_durumu
            FROM ogrenci_dersleri
            WHERE id = :id AND ogrenci_id = :ogrenci_id AND iptal_mi = 0
        ");
        $ders_kontrol->execute([
            'id' => $ders_id,
            'ogrenci_id' => $kullanici_id
        ]);
        $mevcut_ders = $ders_kontrol->fetch();
        $harf_bos = $mevcut_ders && (
            $mevcut_ders['harf_notu'] === null
            || trim((string) $mevcut_ders['harf_notu']) === ''
            || trim((string) $mevcut_ders['harf_notu']) === '-'
        );

        if ($mevcut_ders && $mevcut_ders['onay_durumu'] === 'onaylandi' && $harf_bos) {
            $guncelle = $db->prepare("
                UPDATE ogrenci_dersleri
                SET harf_notu = :harf_notu, durum = :durum, onay_durumu = 'bekliyor'
                WHERE id = :id AND ogrenci_id = :ogrenci_id
            ");
            if ($guncelle->execute([
                'harf_notu' => $harf_notu,
                'durum' => $ders_durum,
                'id' => $ders_id,
                'ogrenci_id' => $kullanici_id
            ])) {
                $log = $db->prepare("
                    INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger)
                    VALUES (:kullanici_id, 'NOT_GIRISI', 'ogrenci_dersleri', :kayit_id, :yeni_deger)
                ");
                $log->execute([
                    'kullanici_id' => $kullanici_id,
                    'kayit_id' => $ders_id,
                    'yeni_deger' => $harf_notu
                ]);
                $mesaj = 'Notunuz kaydedildi ve koordinatör onayına gönderildi.';
                $mesaj_tur = 'success';
            }
        } else {
            $mesaj = 'Bu derse not giremezsiniz.';
            $mesaj_tur = 'danger';
        }
    }
}

// 1. Öğrenci Bilgileri
$sorgu = $db->prepare("SELECT * FROM kullanicilar WHERE id = :id");
$sorgu->execute(['id' => $kullanici_id]);
$ogrenci = $sorgu->fetch();

// 2. Öğrencinin Dersleri
$ders_sorgu = $db->prepare("SELECT * FROM ogrenci_dersleri WHERE ogrenci_id = :id AND iptal_mi = 0 ORDER BY akademik_yil_donem DESC, id DESC");
$ders_sorgu->execute(['id' => $kullanici_id]);
$dersler = $ders_sorgu->fetchAll();

// Kronolojik deneme sayısı haritası (eski kayıt 1, yeni tekrar 2. Deneme olur)
$kronolojik_dersler = $dersler;
usort($kronolojik_dersler, static function ($a, $b) {
    return ((int) $a['id']) <=> ((int) $b['id']);
});
$ders_deneme_sayaci = [];
$deneme_haritasi = [];
foreach ($kronolojik_dersler as $kd) {
    $kod_anahtar = mb_strtoupper(trim((string) $kd['ders_kodu']), 'UTF-8');
    $ders_deneme_sayaci[$kod_anahtar] = ($ders_deneme_sayaci[$kod_anahtar] ?? 0) + 1;
    $deneme_haritasi[(int) $kd['id']] = $ders_deneme_sayaci[$kod_anahtar];
}

// AKTS ve Kredi Özeti Hesaplama
$tamamlanan_akts = 0;
$tamamlanan_kredi = 0;
$planlanan_akts = 0;
$gecilen_ders_sayisi = 0;

foreach ($dersler as $d_ozet) {
    if ($d_ozet['durum'] === 'cikarildi') {
        continue;
    }
    if ($d_ozet['durum'] === 'gecti' && $d_ozet['onay_durumu'] === 'onaylandi') {
        $tamamlanan_akts += (float) $d_ozet['akts'];
        $tamamlanan_kredi += (float) $d_ozet['kredi'];
        $gecilen_ders_sayisi++;
    } elseif ($d_ozet['durum'] !== 'kaldi' && $d_ozet['onay_durumu'] !== 'reddedildi') {
        $planlanan_akts += (float) $d_ozet['akts'];
    }
}

$aktif_yonerge = $db->query("SELECT cap_hedef_akts, yandal_hedef_akts, versiyon_kodu FROM yonerge_kurallari WHERE aktif_mi = 1 ORDER BY id DESC LIMIT 1")->fetch();
$hedef_akts = ($ogrenci['program_turu'] === 'cap')
    ? (int) ($aktif_yonerge['cap_hedef_akts'] ?? 60)
    : (int) ($aktif_yonerge['yandal_hedef_akts'] ?? 30);
$ilerleme_yuzde = $hedef_akts > 0 ? min(100, (int) round(($tamamlanan_akts / $hedef_akts) * 100)) : 0;

// 3. Öğrencinin Belgeleri ve Ek Belge Talepleri
$belge_sorgu = $db->prepare("SELECT * FROM belgeler WHERE ogrenci_id = :id AND iptal_mi = 0 ORDER BY yuklenme_tarihi DESC");
$belge_sorgu->execute(['id' => $kullanici_id]);
$belgeler = $belge_sorgu->fetchAll();

$ek_belge_sorgu = $db->prepare("SELECT * FROM ek_belge_talepleri WHERE ogrenci_id = ? AND durum = 'bekliyor' ORDER BY talep_tarihi DESC");
$ek_belge_sorgu->execute([$kullanici_id]);
$bekleyen_ek_belgeler = $ek_belge_sorgu->fetchAll();

// 4. Aktif Ders Kataloğu
$katalog_liste = $db->query("SELECT id, ders_kodu, ders_adi FROM ders_katalogu WHERE aktif_mi = 1 ORDER BY ders_kodu ASC")->fetchAll();

// 5. Mesaj Geçmişi
$sohbet_sorgu = $db->prepare("
    SELECT m.*, k.rol AS gonderen_rol, k.ad_soyad AS gonderen_ad
    FROM mesajlar m
    JOIN kullanicilar k ON k.id = m.gonderen_id
    WHERE m.gonderen_id = :gonderen_id OR m.alici_id = :alici_id
    ORDER BY m.gonderim_tarihi ASC
");
$sohbet_sorgu->execute([
    'gonderen_id' => $kullanici_id,
    'alici_id' => $kullanici_id
]);
$sohbet_mesajlari = $sohbet_sorgu->fetchAll();

$durum_etiketleri = [
    'planlandi'    => 'Planlandı',
    'alinmakta'    => 'Alınmakta',
    'devam_ediyor' => 'Devam Ediyor',
    'gecti'        => 'Geçti',
    'kaldi'        => 'Kaldı',
    ''             => 'Devam Ediyor',
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Öğrenci Portalı - Selçuk Üniversitesi ÇAP/YDP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="tema.css" rel="stylesheet">
    <style>
        :root {
            --su-navy: #0B2545;
            --su-navy-light: #163A66;
            --su-gold: #D4AF37;
            --su-gold-soft: #FDF8E6;
            --su-bg: #F4F6F9;
        }
        body {
            background-color: var(--su-bg);
            color: #1F2937;
        }
        .portal-navbar {
            background: linear-gradient(90deg, var(--su-navy) 0%, var(--su-navy-light) 100%) !important;
            border-bottom: 3px solid var(--su-gold);
        }
        .portal-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(11, 37, 69, 0.05);
        }
        .profil-header {
            background: var(--su-navy);
            color: #FFFFFF;
            border-radius: 11px 11px 0 0;
            border-bottom: 3px solid var(--su-gold);
            padding: 1rem 1.25rem;
        }
        .kpi-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(11, 37, 69, 0.04);
            transition: transform 0.15s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
        }
        .btn-su-navy {
            background-color: var(--su-navy);
            border-color: var(--su-navy);
            color: #FFFFFF;
        }
        .btn-su-navy:hover {
            background-color: var(--su-navy-light);
            border-color: var(--su-navy-light);
            color: #FFFFFF;
        }
        .btn-su-gold {
            background-color: var(--su-gold);
            border-color: var(--su-gold);
            color: var(--su-navy);
        }
        .btn-su-gold:hover {
            background-color: #C19B26;
            border-color: #C19B26;
            color: var(--su-navy);
        }
        .btn-su-outline {
            background-color: #FFFFFF;
            border: 1px solid #CBD5E1;
            color: var(--su-navy);
        }
        .btn-su-outline:hover {
            background-color: #F1F5F9;
            border-color: var(--su-navy);
            color: var(--su-navy);
        }
        .talep-seridi {
            background-color: var(--su-gold-soft);
            border: 1px solid #EBD382;
            border-left: 5px solid var(--su-gold);
            border-radius: 10px;
        }
        .portal-tabs {
            border-bottom: 1px solid #E5E7EB;
            padding: 0.75rem 1.25rem 0;
            background-color: #F8FAFC;
            border-radius: 12px 12px 0 0;
        }
        .portal-tabs .nav-link {
            color: #475569;
            font-weight: 600;
            border: none;
            border-bottom: 3px solid transparent;
            padding: 0.75rem 1.15rem;
            border-radius: 0;
        }
        .portal-tabs .nav-link:hover {
            color: var(--su-navy);
        }
        .portal-tabs .nav-link.active {
            color: var(--su-navy);
            background: transparent;
            border-bottom: 3px solid var(--su-navy);
        }
        .portal-table thead th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748B;
            background-color: #F8FAFC;
            border-bottom: 1px solid #E2E8F0;
            padding: 0.85rem 1rem;
        }
        .portal-table tbody td {
            padding: 0.9rem 1rem;
            vertical-align: middle;
            border-color: #F1F5F9;
        }
        .sohbet-alani { max-height: 320px; overflow-y: auto; background: #F8FAFC; }
        .sohbet-balon { max-width: 82%; }
        .sohbet-ogrenci { background: var(--su-navy); color: #FFFFFF; }
        .sohbet-koordinator { background: #E2E8F0; color: #1E293B; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark portal-navbar shadow-sm py-2">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="panel.php">
            <i class="bi bi-mortarboard-fill" style="color: var(--su-gold);"></i>
            <span>Selçuk Üniversitesi <span class="fw-normal opacity-75">| ÇAP / YDP Öğrenci Portalı</span></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="text-white small d-none d-md-inline">
                <i class="bi bi-person-circle me-1 opacity-75"></i>
                Hoş geldin, <strong><?= e($ogrenci['ad_soyad']) ?></strong>
            </span>
            <a href="cikis.php" class="btn btn-sm btn-outline-light px-3">
                <i class="bi bi-box-arrow-right me-1"></i>Çıkış
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid py-4 px-4">
    <?php if ($mesaj): ?>
        <div class="alert alert-<?= e($mesaj_tur) ?> alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i><?= e($mesaj) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- SOL SÜTUN: Profil + Hızlı İşlemler -->
        <div class="col-lg-3">
            <!-- Öğrenci Profili -->
            <div class="portal-card mb-4">
                <div class="profil-header d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-bold"><?= e($ogrenci['ad_soyad']) ?></div>
                        <div class="small opacity-75">Öğrenci No: <?= e($ogrenci['kullanici_adi']) ?></div>
                    </div>
                    <span class="badge" style="background: var(--su-gold); color: var(--su-navy);">
                        <?= e(mb_strtoupper((string) $ogrenci['program_turu'], 'UTF-8')) ?>
                    </span>
                </div>
                <div class="p-3">
                    <div class="small text-muted mb-1">Kurumsal E-Posta</div>
                    <div class="fw-semibold small text-break mb-3"><?= e($ogrenci['eposta']) ?></div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top small">
                        <span class="text-muted">Aktif Yönerge</span>
                        <span class="fw-semibold text-dark"><?= e($aktif_yonerge['versiyon_kodu'] ?? 'Standart') ?></span>
                    </div>
                </div>
            </div>

            <!-- Hızlı İşlemler -->
            <div class="portal-card p-3">
                <div class="small text-uppercase fw-bold text-muted mb-3" style="letter-spacing: 0.04em;">
                    <i class="bi bi-lightning-charge-fill me-1" style="color: var(--su-gold);"></i>Hızlı İşlemler
                </div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-su-navy fw-semibold text-start py-2 px-3" data-bs-toggle="modal" data-bs-target="#dersTalebiModal">
                        <i class="bi bi-plus-circle me-2"></i>Yeni Ders Talebi Gir
                    </button>
                    <button type="button" class="btn btn-su-gold fw-semibold text-start py-2 px-3" data-bs-toggle="modal" data-bs-target="#belgeYukleModal">
                        <i class="bi bi-cloud-arrow-up-fill me-2"></i>Yeni Belge Yükle
                    </button>
                    <button type="button" class="btn btn-su-outline fw-semibold text-start py-2 px-3 d-flex justify-content-between align-items-center" data-bs-toggle="modal" data-bs-target="#mesajModal">
                        <span><i class="bi bi-chat-dots me-2"></i>Koordinatöre Mesaj Yaz</span>
                        <?php if (count($sohbet_mesajlari) > 0): ?>
                            <span class="badge rounded-pill bg-secondary"><?= count($sohbet_mesajlari) ?></span>
                        <?php endif; ?>
                    </button>
                    <a href="form_yazdir.php" target="_blank" class="btn btn-su-outline fw-semibold text-start py-2 px-3">
                        <i class="bi bi-printer me-2"></i>Resmi Ders Formu (PDF)
                    </a>
                </div>
            </div>
        </div>

        <!-- SAĞ SÜTUN: KPI Kartları + Bildirim Şeridi + Sekmeli İçerik -->
        <div class="col-lg-9">
            <!-- AKTS VE İLERLEME ÖZETİ -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="kpi-card p-3 h-100 border-start border-4 border-success">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="text-muted small fw-semibold">Tamamlanan AKTS / Kredi</span>
                            <i class="bi bi-check-circle-fill text-success"></i>
                        </div>
                        <div class="fs-4 fw-bold text-success mt-2">
                            <?= e($tamamlanan_akts) ?> AKTS <small class="text-muted fs-6 fw-normal">/ <?= e($tamamlanan_kredi) ?> Kredi</small>
                        </div>
                        <div class="small text-muted mt-1"><?= $gecilen_ders_sayisi ?> onaylı ders tamamlandı</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-gold) !important;">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="text-muted small fw-semibold">Planlanan / Devam Eden</span>
                            <i class="bi bi-hourglass-split" style="color: #B48A14;"></i>
                        </div>
                        <div class="fs-4 fw-bold mt-2" style="color: #B48A14;"><?= e($planlanan_akts) ?> AKTS</div>
                        <div class="small text-muted mt-1">Onay bekleyen veya aktif dersler</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-navy) !important;">
                        <div class="d-flex justify-content-between align-items-center small fw-semibold text-muted">
                            <span>Program İlerlemesi</span>
                            <span class="fw-bold" style="color: var(--su-navy);">%<?= $ilerleme_yuzde ?></span>
                        </div>
                        <div class="progress mt-3" style="height: 10px; background-color: #E2E8F0;">
                            <div class="progress-bar" role="progressbar" style="width: <?= $ilerleme_yuzde ?>%; background-color: var(--su-navy);"></div>
                        </div>
                        <div class="small text-muted mt-2">Hedef: <?= $hedef_akts ?> AKTS (<?= e(mb_strtoupper((string) $ogrenci['program_turu'], 'UTF-8')) ?>)</div>
                    </div>
                </div>
            </div>

            <!-- BAĞIMSIZ EK BELGE TALEBİ BİLDİRİM ŞERİDİ -->
            <?php if (count($bekleyen_ek_belgeler) > 0): ?>
                <div class="talep-seridi p-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <div class="fw-bold mb-1" style="color: var(--su-navy);">
                            <i class="bi bi-exclamation-triangle-fill me-2" style="color: #B48A14;"></i>
                            Koordinatör Ek Belge Talebi (<?= count($bekleyen_ek_belgeler) ?>)
                        </div>
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($bekleyen_ek_belgeler as $beb): ?>
                                <li>
                                    <strong><?= e($beb['belge_turu']) ?></strong> — <?= e($beb['aciklama']) ?>
                                    <span class="text-muted">(<?= e(date('d.m.Y', strtotime($beb['talep_tarihi']))) ?>)</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <button type="button" class="btn btn-sm btn-su-navy fw-semibold text-nowrap px-3" data-bs-toggle="modal" data-bs-target="#belgeYukleModal">
                        <i class="bi bi-upload me-1"></i>Belge Yükle
                    </button>
                </div>
            <?php endif; ?>

            <!-- SEKMELİ ANA İÇERİK KARTI -->
            <div class="portal-card">
                <ul class="nav nav-tabs portal-tabs" id="ogrenciPortalSekmeleri" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $aktif_sekme === 'dersler' ? 'active' : '' ?>" id="dersler-tab" data-bs-toggle="tab" data-bs-target="#dersler-pane" type="button" role="tab">
                            <i class="bi bi-journal-bookmark-fill me-2"></i>Ders Takip Listesi
                            <span class="badge rounded-pill bg-light text-dark border ms-1"><?= count($dersler) ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $aktif_sekme === 'belgeler' ? 'active' : '' ?>" id="belgeler-tab" data-bs-toggle="tab" data-bs-target="#belgeler-pane" type="button" role="tab">
                            <i class="bi bi-folder2-open me-2"></i>Doküman Arşivi
                            <span class="badge rounded-pill bg-light text-dark border ms-1"><?= count($belgeler) ?></span>
                            <?php if (count($bekleyen_ek_belgeler) > 0): ?>
                                <span class="badge rounded-pill bg-danger ms-1"><?= count($bekleyen_ek_belgeler) ?> Talep</span>
                            <?php endif; ?>
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="ogrenciPortalSekmeIcerigi">
                    <!-- SEKME 1: DERS TAKİP LİSTESİ -->
                    <div class="tab-pane fade <?= $aktif_sekme === 'dersler' ? 'show active' : '' ?>" id="dersler-pane" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover portal-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Dönem</th>
                                        <th>Ders Kodu</th>
                                        <th>Ders Adı</th>
                                        <th>Kredi / AKTS</th>
                                        <th>Harf Notu</th>
                                        <th>Ders Durumu</th>
                                        <th>Onay Durumu</th>
                                        <th class="text-end">İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($dersler) > 0): ?>
                                        <?php foreach ($dersler as $d): ?>
                                            <?php
                                                $harf_bos = ($d['harf_notu'] === null || trim((string) $d['harf_notu']) === '' || trim((string) $d['harf_notu']) === '-');
                                                $durum_kod = (string) ($d['durum'] ?? '');
                                                $durum_yazi = $durum_etiketleri[$durum_kod] ?? ucfirst($durum_kod);
                                                $deneme_no = $deneme_haritasi[(int) $d['id']] ?? 1;

                                                $durum_rozet_sinif = 'bg-secondary';
                                                if ($durum_kod === 'gecti') {
                                                    $durum_rozet_sinif = 'bg-success';
                                                } elseif ($durum_kod === 'kaldi') {
                                                    $durum_rozet_sinif = 'bg-danger';
                                                } elseif (in_array($durum_kod, ['planlandi', 'alinmakta', 'devam_ediyor', ''], true)) {
                                                    $durum_rozet_sinif = 'bg-primary bg-opacity-75';
                                                }
                                            ?>
                                            <tr>
                                                <td class="text-nowrap small text-muted"><?= e($d['akademik_yil_donem']) ?></td>
                                                <td class="text-nowrap"><span class="fw-bold" style="color: var(--su-navy);"><?= e($d['ders_kodu']) ?></span></td>
                                                <td>
                                                    <div class="fw-semibold">
                                                        <?= e($d['ders_adi']) ?>
                                                        <?php if ($deneme_no > 1): ?>
                                                            <span class="badge bg-warning text-dark ms-1"><?= $deneme_no ?>. Deneme</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if (!empty($d['ekleme_gerekcesi'])): ?>
                                                        <div class="small text-muted mt-1">
                                                            <i class="bi bi-info-circle me-1"></i><em>Koordinatör Notu: <?= e($d['ekleme_gerekcesi']) ?></em>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-nowrap"><?= e($d['kredi']) ?> / <?= e($d['akts']) ?></td>
                                                <td><strong><?= $d['harf_notu'] ? e($d['harf_notu']) : '-' ?></strong></td>
                                                <td><span class="badge <?= $durum_rozet_sinif ?>"><?= e($durum_yazi) ?></span></td>
                                                <td>
                                                    <?php if ($d['onay_durumu'] === 'bekliyor'): ?>
                                                        <span class="badge bg-warning text-dark">Onay Bekliyor</span>
                                                    <?php elseif ($d['onay_durumu'] === 'onaylandi'): ?>
                                                        <span class="badge bg-success">Onaylandı (Kilitli)</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Reddedildi</span>
                                                    <?php endif; ?>

                                                    <?php if ($d['onay_durumu'] === 'reddedildi' && !empty($d['ret_gerekcesi'])): ?>
                                                        <div class="small text-danger mt-1">
                                                            <strong>Gerekçe:</strong> <?= e($d['ret_gerekcesi']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <?php if ($d['onay_durumu'] === 'onaylandi' && $harf_bos): ?>
                                                        <button type="button"
                                                            class="btn btn-sm btn-su-gold fw-semibold px-3"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#notGirModal"
                                                            data-ders-id="<?= (int) $d['id'] ?>">
                                                            <i class="bi bi-pencil-square me-1"></i>Not Gir
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted small">—</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-5 text-muted">
                                                <i class="bi bi-journal-x fs-3 d-block mb-2 opacity-50"></i>
                                                Sisteme henüz bir ders kaydı girmediniz.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- SEKME 2: DOKÜMAN ARŞİVİ -->
                    <div class="tab-pane fade <?= $aktif_sekme === 'belgeler' ? 'show active' : '' ?>" id="belgeler-pane" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover portal-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Yüklenme Tarihi</th>
                                        <th>Belge Türü</th>
                                        <th>Dosya</th>
                                        <th>Onay Durumu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($belgeler) > 0): ?>
                                        <?php foreach ($belgeler as $b): ?>
                                            <tr>
                                                <td class="text-nowrap small text-muted"><?= e(date('d.m.Y H:i', strtotime($b['yuklenme_tarihi']))) ?></td>
                                                <td class="fw-semibold"><?= e($b['belge_turu']) ?></td>
                                                <td>
                                                    <a href="belge_indir.php?id=<?= (int) $b['id'] ?>" target="_blank" class="btn btn-sm btn-su-outline px-3">
                                                        <i class="bi bi-file-earmark-text me-1"></i>Görüntüle
                                                    </a>
                                                </td>
                                                <td>
                                                    <?php if ($b['onay_durumu'] === 'bekliyor'): ?>
                                                        <span class="badge bg-warning text-dark">İnceleniyor</span>
                                                    <?php elseif ($b['onay_durumu'] === 'onaylandi'): ?>
                                                        <span class="badge bg-success">Onaylandı</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Reddedildi</span>
                                                    <?php endif; ?>

                                                    <?php if ($b['onay_durumu'] === 'reddedildi' && !empty($b['ret_gerekcesi'])): ?>
                                                        <div class="small text-danger mt-1">
                                                            <strong>Gerekçe:</strong> <?= e($b['ret_gerekcesi']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-5 text-muted">
                                                <i class="bi bi-folder-x fs-3 d-block mb-2 opacity-50"></i>
                                                Arşivinizde henüz yüklenmiş bir belge bulunmuyor.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Yeni Ders Talebi Modal -->
<div class="modal fade" id="dersTalebiModal" tabindex="-1" aria-labelledby="dersTalebiModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="">
                <?= csrf_alani() ?>
                <div class="modal-header text-white" style="background: var(--su-navy);">
                    <h5 class="modal-title" id="dersTalebiModalLabel"><i class="bi bi-plus-circle me-2" style="color: var(--su-gold);"></i>Yeni Ders Talebi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="katalog_id" class="form-label fw-semibold">Ders Seçin</label>
                        <select class="form-select" name="katalog_id" id="katalog_id" required>
                            <option value="">— Ders seçiniz —</option>
                            <?php foreach ($katalog_liste as $ders): ?>
                                <option value="<?= (int) $ders['id'] ?>">
                                    <?= e($ders['ders_kodu'] . ' - ' . $ders['ders_adi']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="akademik_yil_donem" class="form-label fw-semibold">Akademik Yıl / Dönem</label>
                        <input type="text" class="form-control" name="akademik_yil_donem" id="akademik_yil_donem"
                               placeholder="Örn: 2026-2027 Güz" maxlength="20" required>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" name="ders_talebi_gonder" value="1" class="btn btn-su-navy fw-semibold">Talebi Gönder</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Yeni Belge Yükle Modal -->
<div class="modal fade" id="belgeYukleModal" tabindex="-1" aria-labelledby="belgeYukleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" enctype="multipart/form-data">
                <?= csrf_alani() ?>
                <div class="modal-header text-white" style="background: var(--su-navy);">
                    <h5 class="modal-title" id="belgeYukleModalLabel"><i class="bi bi-cloud-arrow-up me-2" style="color: var(--su-gold);"></i>Yeni Belge Yükle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="belge_turu" class="form-label fw-semibold">Belge Türü</label>
                        <select class="form-select" name="belge_turu" id="belge_turu" required>
                            <option value="">— Belge türü seçiniz —</option>
                            <option value="ÇAP Transkripti">ÇAP Transkripti</option>
                            <option value="Ana Dal Transkripti">Ana Dal Transkripti</option>
                            <option value="Diğer">Diğer</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="belge" class="form-label fw-semibold">Dosya</label>
                        <input type="file" class="form-control" name="belge" id="belge" accept=".pdf,.jpg,.jpeg,.png" required>
                        <div class="form-text">Yalnızca PDF, JPG, JPEG veya PNG dosyaları (en fazla 5 MB).</div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" name="belge_yukle_gonder" value="1" class="btn btn-su-gold fw-semibold">Belgeyi Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Koordinatöre Mesaj Yaz Modal -->
<div class="modal fade" id="mesajModal" tabindex="-1" aria-labelledby="mesajModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white" style="background: var(--su-navy);">
                <h5 class="modal-title" id="mesajModalLabel"><i class="bi bi-chat-dots me-2" style="color: var(--su-gold);"></i>Koordinatör Mesajlaşma</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div id="sohbetAlani" class="sohbet-alani border rounded p-3 mb-3">
                    <?php if (count($sohbet_mesajlari) > 0): ?>
                        <?php foreach ($sohbet_mesajlari as $sm): ?>
                            <?php $koordinator_mesaji = ($sm['gonderen_rol'] === 'koordinator'); ?>
                            <div class="d-flex mb-2 <?= $koordinator_mesaji ? 'justify-content-start' : 'justify-content-end' ?>">
                                <div class="sohbet-balon rounded-3 px-3 py-2 <?= $koordinator_mesaji ? 'sohbet-koordinator' : 'sohbet-ogrenci' ?>">
                                    <div class="small fw-bold mb-1">
                                        <?= e($koordinator_mesaji ? 'Koordinatör' : 'Siz') ?>
                                    </div>
                                    <div><?= nl2br(e($sm['mesaj'])) ?></div>
                                    <div class="small opacity-75 mt-1">
                                        <?= e(date('d.m.Y H:i', strtotime($sm['gonderim_tarihi']))) ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">Henüz mesaj yok. İlk mesajı siz yazabilirsiniz.</p>
                    <?php endif; ?>
                </div>
                <form method="POST" action="">
                    <?= csrf_alani() ?>
                    <div class="mb-2">
                        <label for="mesaj_metni" class="form-label fw-semibold">Yeni Mesaj</label>
                        <textarea class="form-control" name="mesaj_metni" id="mesaj_metni" rows="3" required placeholder="Mesajınızı yazın..."></textarea>
                    </div>
                    <div class="d-grid">
                        <button type="submit" name="mesaj_gonder" value="1" class="btn btn-su-navy fw-semibold">Gönder</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Not Gir Modal -->
<div class="modal fade" id="notGirModal" tabindex="-1" aria-labelledby="notGirModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="">
                <?= csrf_alani() ?>
                <div class="modal-header text-white" style="background: var(--su-navy);">
                    <h5 class="modal-title" id="notGirModalLabel"><i class="bi bi-pencil-square me-2" style="color: var(--su-gold);"></i>Not Girişi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="ders_id" id="not_ders_id" value="">
                    <div class="mb-3">
                        <label for="harf_notu" class="form-label fw-semibold">Harf Notu</label>
                        <select class="form-select" name="harf_notu" id="harf_notu" required>
                            <option value="">— Harf notu seçiniz —</option>
                            <option value="AA">AA</option>
                            <option value="BA">BA</option>
                            <option value="BB">BB</option>
                            <option value="CB">CB</option>
                            <option value="CC">CC</option>
                            <option value="DC">DC</option>
                            <option value="DD">DD</option>
                            <option value="FD">FD</option>
                            <option value="FF">FF</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="ders_durum" class="form-label fw-semibold">Durum</label>
                        <select class="form-select" name="durum" id="ders_durum" required>
                            <option value="">— Durum seçiniz —</option>
                            <option value="gecti">Geçti</option>
                            <option value="kaldi">Kaldı</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" name="not_gir_gonder" value="1" class="btn btn-su-gold fw-semibold">Kaydet ve Onaya Gönder</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const sohbetModal = document.getElementById('mesajModal');
    const sohbetAlani = document.getElementById('sohbetAlani');
    sohbetModal.addEventListener('shown.bs.modal', function () {
        sohbetAlani.scrollTop = sohbetAlani.scrollHeight;
    });
    <?php if (isset($_GET['sohbet'])): ?>
    new bootstrap.Modal(sohbetModal).show();
    <?php endif; ?>

    const notGirModal = document.getElementById('notGirModal');
    notGirModal.addEventListener('show.bs.modal', function (event) {
        const dugme = event.relatedTarget;
        document.getElementById('not_ders_id').value = dugme.getAttribute('data-ders-id');
    });
</script>
</body>
</html>