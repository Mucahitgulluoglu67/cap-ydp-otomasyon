<?php
require_once 'guvenlik.php';
yetki_kontrol(['bolum_baskani']);

require_once 'baglanti.php';

// -------------------------------------------------------------------------
// 1. TEMEL VERİLER VE YÖNERGE
// -------------------------------------------------------------------------
$ogrenciler = $db->query("
    SELECT id, kullanici_adi, ad_soyad, eposta, program_turu, aktif_mi
    FROM kullanicilar
    WHERE rol = 'ogrenci'
    ORDER BY ad_soyad ASC
")->fetchAll();

$ogrenci_haritasi = [];
foreach ($ogrenciler as $o) {
    $ogrenci_haritasi[(int) $o['id']] = $o;
}

$cap_hedef_akts = 60;
$yandal_hedef_akts = 30;
$aktif_yonerge_kodu = 'Standart';
try {
    $yk = $db->query("SELECT versiyon_kodu, cap_hedef_akts, yandal_hedef_akts FROM yonerge_kurallari WHERE aktif_mi = 1 ORDER BY id DESC LIMIT 1")->fetch();
    if ($yk) {
        $aktif_yonerge_kodu = (string) ($yk['versiyon_kodu'] ?? 'Standart');
        $cap_hedef_akts = (int) ($yk['cap_hedef_akts'] ?? 60);
        $yandal_hedef_akts = (int) ($yk['yandal_hedef_akts'] ?? 30);
    }
} catch (Throwable $e) {
    // Varsayılan değerler korunur
}

// Katalog özeti (Sistem sekmesi KPI'ı için)
$katalog_aktif = 0;
$katalog_pasif = 0;
try {
    $kat_rows = $db->query("SELECT aktif_mi, COUNT(*) AS adet FROM ders_katalogu GROUP BY aktif_mi")->fetchAll();
    foreach ($kat_rows as $kr) {
        if ((int) $kr['aktif_mi'] === 1) {
            $katalog_aktif = (int) $kr['adet'];
        } else {
            $katalog_pasif = (int) $kr['adet'];
        }
    }
} catch (Throwable $e) {
}

// Sol menüdeki öğrenci ilerleme yüzdeleri için toplu AKTS özeti
$ogrenci_akts_ozet = [];
try {
    $akts_rows = $db->query("
        SELECT ogrenci_id,
               SUM(CASE WHEN durum = 'gecti' AND onay_durumu = 'onaylandi' THEN akts ELSE 0 END) AS tamamlanan
        FROM ogrenci_dersleri
        WHERE iptal_mi = 0 AND durum <> 'cikarildi'
        GROUP BY ogrenci_id
    ")->fetchAll();
    foreach ($akts_rows as $ar) {
        $ogrenci_akts_ozet[(int) $ar['ogrenci_id']] = (float) $ar['tamamlanan'];
    }
} catch (Throwable $e) {
}

// Bekleyen ek belge sayıları (Sol menü uyarı noktası için)
$bekleyen_talep_sayisi = [];
try {
    $bt_rows = $db->query("SELECT ogrenci_id, COUNT(*) AS adet FROM ek_belge_talepleri WHERE durum = 'bekliyor' GROUP BY ogrenci_id")->fetchAll();
    foreach ($bt_rows as $btr) {
        $bekleyen_talep_sayisi[(int) $btr['ogrenci_id']] = (int) $btr['adet'];
    }
} catch (Throwable $e) {
}

// -------------------------------------------------------------------------
// 2. LOG KAYITLARINI ÖĞRENCİ / SİSTEM OLARAK AYIR VE İNSAN DİLİNE ÇEVİR
// -------------------------------------------------------------------------
$ders_haritasi = [];
try {
    foreach ($db->query("SELECT id, ogrenci_id, ders_kodu, ders_adi FROM ogrenci_dersleri")->fetchAll() as $dr) {
        $ders_haritasi[(int) $dr['id']] = $dr;
    }
} catch (Throwable $e) {
}

$belge_haritasi = [];
try {
    foreach ($db->query("SELECT id, ogrenci_id, belge_turu FROM belgeler")->fetchAll() as $br) {
        $belge_haritasi[(int) $br['id']] = $br;
    }
} catch (Throwable $e) {
}

$talep_haritasi = [];
try {
    foreach ($db->query("SELECT id, ogrenci_id, belge_turu FROM ek_belge_talepleri")->fetchAll() as $tr) {
        $talep_haritasi[(int) $tr['id']] = $tr;
    }
} catch (Throwable $e) {
}

$karar_haritasi = [];
try {
    foreach ($db->query("SELECT id, ogrenci_id FROM ogrenci_kararlari")->fetchAll() as $kr) {
        $karar_haritasi[(int) $kr['id']] = $kr;
    }
} catch (Throwable $e) {
}

function json_coz(?string $deger): ?array {
    $metin = trim((string) $deger);
    if ($metin === '' || ($metin[0] !== '{' && $metin[0] !== '[')) {
        return null;
    }
    $cozulen = json_decode($metin, true);
    return is_array($cozulen) ? $cozulen : null;
}

function durum_metni_duzenle(string $metin): string {
    $kucuk = mb_strtolower(trim($metin), 'UTF-8');
    $sozluk = [
        'bekliyor'   => 'Bekliyor',
        'onaylandi'  => 'Onaylandı',
        'reddedildi' => 'Reddedildi',
        'planlandi'  => 'Planlandı',
        'alinmakta'  => 'Alınmakta',
        'gecti'      => 'Geçti',
        'kaldi'      => 'Kaldı',
        'yok'        => '',
    ];
    if (isset($sozluk[$kucuk])) {
        return $sozluk[$kucuk];
    }
    return trim($metin);
}

function islem_turu_bilgisi(string $tur): array {
    $u = mb_strtoupper(trim($tur), 'UTF-8');
    $harita = [
        'ONAYLANDI'             => ['Onaylandı', 'badge-soft-success'],
        'REDDEDILDI'            => ['Reddedildi', 'badge-soft-danger'],
        'NOT_GIRISI'            => ['Not Girişi', 'badge-soft-warning'],
        'KOORDINATOR_DERS_EKLE' => ['Ders Ekleme', 'badge-soft-navy'],
        'EK_BELGE_TALEBI'       => ['Ek Belge Talebi', 'badge-soft-warning'],
        'KARAR_MEZUNIYET'       => ['Mezuniyet Kararı', 'badge-soft-success'],
        'KARAR_SERTIFIKA'       => ['Sertifika Kararı', 'badge-soft-success'],
        'KARAR_KAYIT_SILME'     => ['Kayıt Silme', 'badge-soft-danger'],
        'KARAR_UYARI'           => ['Akademik Uyarı', 'badge-soft-warning'],
        'YONERGE_VERSIYON'      => ['Yönerge Güncelleme', 'badge-soft-navy'],
        'YONERGE_EKLE'          => ['Yeni Yönerge', 'badge-soft-navy'],
        'DERS_EKLE'             => ['Katalog Ders Ekleme', 'badge-soft-navy'],
        'KATALOG_EKLE'          => ['Katalog Ders Ekleme', 'badge-soft-navy'],
        'DERS_GUNCELLE'         => ['Katalog Güncelleme', 'badge-soft-navy'],
        'KATALOG_GUNCELLE'      => ['Katalog Güncelleme', 'badge-soft-navy'],
        'DERS_DURUM'            => ['Katalog Durum Değişikliği', 'badge-soft-warning'],
    ];

    if (isset($harita[$u])) {
        return $harita[$u];
    }
    if (str_contains($u, 'ONAY')) {
        return ['Onay İşlemi', 'badge-soft-success'];
    }
    if (str_contains($u, 'RED') || str_contains($u, 'SIL')) {
        return ['Ret / İptal', 'badge-soft-danger'];
    }
    if (str_contains($u, 'KARAR')) {
        return ['Akademik Karar', 'badge-soft-navy'];
    }
    if (str_contains($u, 'YONERGE')) {
        return ['Yönerge İşlemi', 'badge-soft-navy'];
    }
    if (str_contains($u, 'KATALOG') || str_contains($u, 'DERS')) {
        return ['Ders İşlemi', 'badge-soft-navy'];
    }
    $okunur = mb_convert_case(str_replace('_', ' ', mb_strtolower($u, 'UTF-8')), MB_CASE_TITLE, 'UTF-8');
    return [$okunur, 'badge-soft-navy'];
}

function log_aciklama_uret(array $log, string $baglam = ''): array {
    $eski_ham = trim((string) ($log['eski_deger'] ?? ''));
    $yeni_ham = trim((string) ($log['yeni_deger'] ?? ''));
    $eski_json = json_coz($eski_ham);
    $yeni_json = json_coz($yeni_ham);

    $alan_adlari = [
        'ders_kodu'         => 'Ders Kodu',
        'ders_adi'          => 'Ders Adı',
        'kredi'             => 'Kredi',
        'akts'              => 'AKTS',
        'aktif_mi'          => 'Durum',
        'cap_hedef_akts'    => 'ÇAP Hedef AKTS',
        'yandal_hedef_akts' => 'Yandal Hedef AKTS',
        'versiyon_kodu'     => 'Versiyon',
        'harf_notu'         => 'Harf Notu',
        'durum'             => 'Durum',
        'onay_durumu'       => 'Onay',
    ];

    $deger_formatla = static function (string $anahtar, $deger): string {
        if ($anahtar === 'aktif_mi') {
            return ((string) $deger === '1') ? 'Aktif' : 'Pasif';
        }
        return durum_metni_duzenle((string) $deger);
    };

    // Durum A: Eski ve yeni değerin ikisi de JSON (örn. katalog ders güncellemesi)
    if ($eski_json !== null && $yeni_json !== null) {
        $baslik = $baglam;
        if ($baslik === '' && isset($yeni_json['ders_kodu'], $yeni_json['ders_adi'])) {
            $baslik = $yeni_json['ders_kodu'] . ' – ' . $yeni_json['ders_adi'];
        } elseif ($baslik === '' && isset($yeni_json['versiyon_kodu'])) {
            $baslik = 'Yönerge ' . $yeni_json['versiyon_kodu'];
        }

        $degisimler = [];
        foreach ($yeni_json as $k => $v) {
            if ($k === 'id') {
                continue;
            }
            $eski_v = $eski_json[$k] ?? null;
            if ((string) $eski_v !== (string) $v) {
                $etiket = $alan_adlari[$k] ?? $k;
                $degisimler[] = $etiket . ': ' . $deger_formatla($k, $eski_v) . ' → ' . $deger_formatla($k, $v);
            }
        }
        $detay = count($degisimler) > 0 ? implode(' · ', $degisimler) : 'Kayıt güncellendi';
        return ['baslik' => $baslik, 'detay' => $detay];
    }

    // Durum B: Sadece yeni değer JSON (örn. yeni katalog dersi eklendi)
    if ($yeni_json !== null) {
        if (isset($yeni_json['ders_kodu'], $yeni_json['ders_adi'])) {
            $baslik = $yeni_json['ders_kodu'] . ' – ' . $yeni_json['ders_adi'];
            $ek = [];
            if (isset($yeni_json['kredi'], $yeni_json['akts'])) {
                $ek[] = $yeni_json['kredi'] . ' Kredi / ' . $yeni_json['akts'] . ' AKTS';
            }
            if (isset($yeni_json['aktif_mi'])) {
                $ek[] = ((string) $yeni_json['aktif_mi'] === '1') ? 'Aktif' : 'Pasif';
            }
            return [
                'baslik' => $baslik,
                'detay'  => 'Kataloğa eklendi' . (count($ek) ? ' (' . implode(', ', $ek) . ')' : '')
            ];
        }
        if (isset($yeni_json['versiyon_kodu'])) {
            $baslik = 'Yönerge ' . $yeni_json['versiyon_kodu'];
            $detay = 'Yeni yönerge versiyonu tanımlandı';
            if (isset($yeni_json['cap_hedef_akts'], $yeni_json['yandal_hedef_akts'])) {
                $detay .= ' (ÇAP: ' . $yeni_json['cap_hedef_akts'] . ' AKTS, Yandal: ' . $yeni_json['yandal_hedef_akts'] . ' AKTS)';
            }
            return ['baslik' => $baslik, 'detay' => $detay];
        }
        $parcalar = [];
        foreach ($yeni_json as $k => $v) {
            if ($k === 'id' || $v === '' || $v === null) {
                continue;
            }
            $parcalar[] = ($alan_adlari[$k] ?? $k) . ': ' . $deger_formatla($k, $v);
        }
        return ['baslik' => $baglam, 'detay' => implode(' · ', $parcalar)];
    }

    // Durum C: Düz metin kayıtlar
    $eski_temiz = durum_metni_duzenle($eski_ham);
    $yeni_temiz = durum_metni_duzenle($yeni_ham);

    if ($eski_temiz !== '' && $yeni_temiz !== '' && mb_strtolower($eski_temiz, 'UTF-8') !== mb_strtolower($yeni_temiz, 'UTF-8')) {
        $detay = $eski_temiz . ' → ' . $yeni_temiz;
    } else {
        $detay = $yeni_temiz !== '' ? $yeni_temiz : ($eski_temiz !== '' ? $eski_temiz : 'İşlem kaydedildi');
    }

    return ['baslik' => $baglam, 'detay' => $detay];
}

// Tüm son 150 logu çek ve öğrenci / sistem kovalarına ayır
$tum_loglar = $db->query("
    SELECT l.*, k.ad_soyad, k.rol
    FROM islem_gecmisi l
    JOIN kullanicilar k ON l.kullanici_id = k.id
    ORDER BY l.islem_tarihi DESC
    LIMIT 150
")->fetchAll();

$ogrenci_loglari = [];
$sistem_loglari = [];

foreach ($tum_loglar as $log) {
    $tablo = (string) ($log['tablo_adi'] ?? '');
    $kid = (int) ($log['kayit_id'] ?? 0);
    $bagli_ogr_id = null;
    $baglam = '';

    if ($tablo === 'ogrenci_dersleri' && isset($ders_haritasi[$kid])) {
        $bagli_ogr_id = (int) $ders_haritasi[$kid]['ogrenci_id'];
        $baglam = $ders_haritasi[$kid]['ders_kodu'] . ' – ' . $ders_haritasi[$kid]['ders_adi'];
    } elseif ($tablo === 'belgeler' && isset($belge_haritasi[$kid])) {
        $bagli_ogr_id = (int) $belge_haritasi[$kid]['ogrenci_id'];
        $baglam = (string) $belge_haritasi[$kid]['belge_turu'];
    } elseif ($tablo === 'ek_belge_talepleri' && isset($talep_haritasi[$kid])) {
        $bagli_ogr_id = (int) $talep_haritasi[$kid]['ogrenci_id'];
        $baglam = 'Ek Belge Talebi';
    } elseif ($tablo === 'ogrenci_kararlari' && isset($karar_haritasi[$kid])) {
        $bagli_ogr_id = (int) $karar_haritasi[$kid]['ogrenci_id'];
        $baglam = 'Resmi Karar';
    } elseif ($tablo === 'kullanicilar' && isset($ogrenci_haritasi[$kid])) {
        $bagli_ogr_id = $kid;
        $baglam = $ogrenci_haritasi[$kid]['ad_soyad'];
    } elseif (($log['rol'] ?? '') === 'ogrenci') {
        $bagli_ogr_id = (int) $log['kullanici_id'];
    }

    [$etiket, $rozet_sinif] = islem_turu_bilgisi((string) ($log['islem_turu'] ?? ''));
    $aciklama = log_aciklama_uret($log, $baglam);

    $hazir_log = [
        'tarih'       => $log['islem_tarihi'],
        'yapan'       => $log['ad_soyad'],
        'rol'         => $log['rol'] === 'koordinator' ? 'Koordinatör' : ($log['rol'] === 'ogrenci' ? 'Öğrenci' : 'Yönetici'),
        'etiket'      => $etiket,
        'rozet_sinif' => $rozet_sinif,
        'baslik'      => $aciklama['baslik'],
        'detay'       => $aciklama['detay'],
    ];

    if ($bagli_ogr_id !== null && isset($ogrenci_haritasi[$bagli_ogr_id])) {
        $ogrenci_loglari[$bagli_ogr_id][] = $hazir_log;
    } else {
        $sistem_loglari[] = $hazir_log;
    }
}

// -------------------------------------------------------------------------
// 3. AKTİF GÖRÜNÜM SEÇİMİ (SOL MENÜDEN)
// -------------------------------------------------------------------------
$gorunum = (($_GET['gorunum'] ?? '') === 'sistem') ? 'sistem' : 'ogrenci';
$secili_ogr_id = (int) ($_GET['ogrenci_id'] ?? 0);

if ($gorunum === 'ogrenci') {
    if (!isset($ogrenci_haritasi[$secili_ogr_id])) {
        if (count($ogrenciler) > 0) {
            $secili_ogr_id = (int) $ogrenciler[0]['id'];
        } else {
            $gorunum = 'sistem';
        }
    }
}

// Seçili öğrencinin tüm detay verileri
$secili_ogrenci = null;
$secili_dersler = [];
$secili_belgeler = [];
$secili_talepler = [];
$secili_kararlar = [];
$secili_loglar = [];
$secili_deneme = [];
$ogr_tamamlanan_akts = 0;
$ogr_tamamlanan_kredi = 0;
$ogr_planlanan_akts = 0;
$ogr_gecilen_ders = 0;
$ogr_hedef_akts = $cap_hedef_akts;
$ogr_ilerleme = 0;

if ($gorunum === 'ogrenci' && isset($ogrenci_haritasi[$secili_ogr_id])) {
    $secili_ogrenci = $ogrenci_haritasi[$secili_ogr_id];
    $ogr_hedef_akts = (mb_strtolower((string) $secili_ogrenci['program_turu'], 'UTF-8') === 'cap')
        ? $cap_hedef_akts
        : $yandal_hedef_akts;

    $ds = $db->prepare("SELECT * FROM ogrenci_dersleri WHERE ogrenci_id = ? AND iptal_mi = 0 ORDER BY akademik_yil_donem DESC, id DESC");
    $ds->execute([$secili_ogr_id]);
    $secili_dersler = $ds->fetchAll();

    // Kronolojik deneme sayısı + AKTS hesabı
    $krono = $secili_dersler;
    usort($krono, static fn($a, $b) => ((int) $a['id']) <=> ((int) $b['id']));
    $sayac = [];
    foreach ($krono as $kd) {
        $anahtar = mb_strtoupper(trim((string) $kd['ders_kodu']), 'UTF-8');
        $sayac[$anahtar] = ($sayac[$anahtar] ?? 0) + 1;
        $secili_deneme[(int) $kd['id']] = $sayac[$anahtar];
    }

    foreach ($secili_dersler as $d) {
        if (($d['durum'] ?? '') === 'cikarildi') {
            continue;
        }
        if (($d['durum'] ?? '') === 'gecti' && ($d['onay_durumu'] ?? '') === 'onaylandi') {
            $ogr_tamamlanan_akts += (float) $d['akts'];
            $ogr_tamamlanan_kredi += (float) $d['kredi'];
            $ogr_gecilen_ders++;
        } elseif (($d['durum'] ?? '') !== 'kaldi' && ($d['onay_durumu'] ?? '') !== 'reddedildi') {
            $ogr_planlanan_akts += (float) $d['akts'];
        }
    }
    $ogr_ilerleme = $ogr_hedef_akts > 0 ? min(100, (int) round(($ogr_tamamlanan_akts / $ogr_hedef_akts) * 100)) : 0;

    $bs = $db->prepare("SELECT * FROM belgeler WHERE ogrenci_id = ? AND iptal_mi = 0 ORDER BY yuklenme_tarihi DESC");
    $bs->execute([$secili_ogr_id]);
    $secili_belgeler = $bs->fetchAll();

    try {
        $ts = $db->prepare("SELECT * FROM ek_belge_talepleri WHERE ogrenci_id = ? ORDER BY talep_tarihi DESC");
        $ts->execute([$secili_ogr_id]);
        $secili_talepler = $ts->fetchAll();
    } catch (Throwable $e) {
    }

    try {
        $ks = $db->prepare("SELECT * FROM ogrenci_kararlari WHERE ogrenci_id = ? ORDER BY id DESC");
        $ks->execute([$secili_ogr_id]);
        $secili_kararlar = $ks->fetchAll();
    } catch (Throwable $e) {
    }

    $secili_loglar = $ogrenci_loglari[$secili_ogr_id] ?? [];
}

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
    <title>Bölüm Başkanı İzleme Paneli - Selçuk Üniversitesi ÇAP/YDP</title>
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
        .sidebar-section-title {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748B;
            font-weight: 700;
            padding: 0.75rem 1rem 0.4rem;
        }
        .sidebar-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.72rem 1rem;
            text-decoration: none;
            color: #334155;
            border-left: 4px solid transparent;
            border-bottom: 1px solid #F1F5F9;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .sidebar-link:hover {
            background-color: #F8FAFC;
            color: var(--su-navy);
        }
        .sidebar-link.active {
            background-color: #EEF3FA;
            color: var(--su-navy);
            border-left-color: var(--su-gold);
            font-weight: 600;
        }
        .sidebar-ogr-list {
            max-height: 460px;
            overflow-y: auto;
        }
        .kpi-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(11, 37, 69, 0.04);
        }
        .profil-banner {
            background: linear-gradient(135deg, var(--su-navy) 0%, var(--su-navy-light) 100%);
            color: #FFFFFF;
            border-radius: 12px;
            border-bottom: 3px solid var(--su-gold);
        }
        .portal-tabs {
            border-bottom: 1px solid #E5E7EB;
            padding: 0.6rem 1.25rem 0;
            background-color: #F8FAFC;
            border-radius: 12px 12px 0 0;
        }
        .portal-tabs .nav-link {
            color: #475569;
            font-weight: 600;
            border: none;
            border-bottom: 3px solid transparent;
            padding: 0.7rem 1.1rem;
            border-radius: 0;
            font-size: 0.92rem;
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
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748B;
            background-color: #F8FAFC;
            border-bottom: 1px solid #E2E8F0;
            padding: 0.8rem 1rem;
            white-space: nowrap;
        }
        .portal-table tbody td {
            padding: 0.85rem 1rem;
            vertical-align: middle;
            border-color: #F1F5F9;
            font-size: 0.9rem;
        }
        .badge-soft-navy {
            background-color: #E8EFF7;
            color: var(--su-navy);
            border: 1px solid #C7D8EC;
            font-weight: 600;
        }
        .badge-soft-success {
            background-color: #E8F7EE;
            color: #146C43;
            border: 1px solid #BCE5CC;
            font-weight: 600;
        }
        .badge-soft-danger {
            background-color: #FCEBEC;
            color: #B02A37;
            border: 1px solid #F5C2C7;
            font-weight: 600;
        }
        .badge-soft-warning {
            background-color: var(--su-gold-soft);
            color: #8A6508;
            border: 1px solid #EBD382;
            font-weight: 600;
        }
        .karar-seridi {
            background-color: var(--su-gold-soft);
            border: 1px solid #EBD382;
            border-left: 5px solid var(--su-gold);
            border-radius: 10px;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-dark portal-navbar shadow-sm py-2">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="baskan_panel.php">
            <i class="bi bi-shield-check" style="color: var(--su-gold);"></i>
            <span>Selçuk Üniversitesi <span class="fw-normal opacity-75">| Bölüm Başkanı İzleme Paneli</span></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="badge d-none d-lg-inline-flex align-items-center gap-1 px-2 py-1" style="background: rgba(212, 175, 55, 0.2); color: #FDE68A; border: 1px solid rgba(212, 175, 55, 0.45);">
                <i class="bi bi-eye-fill"></i> Salt-Okunur Denetim
            </span>
            <span class="text-white small d-none d-md-inline">
                Sayın <strong><?= e($_SESSION['ad_soyad']) ?></strong>
            </span>
            <a href="cikis.php" class="btn btn-sm btn-outline-light px-3">
                <i class="bi bi-box-arrow-right me-1"></i>Çıkış
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid py-4 px-4">
    <div class="row g-4">

        <!-- SOL SÜTUN: SİSTEM & ÖĞRENCİ SEÇİM MENÜSÜ -->
        <div class="col-lg-3">
            <div class="portal-card overflow-hidden">
                <!-- Sistem ve Yönerge Menüsü -->
                <div class="sidebar-section-title">Yönetim & Denetim</div>
                <a href="baskan_panel.php?gorunum=sistem" class="sidebar-link <?= $gorunum === 'sistem' ? 'active' : '' ?>">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-sliders2" style="color: var(--su-navy);"></i>
                        <span>Sistem Değişiklikleri</span>
                    </span>
                    <span class="badge rounded-pill bg-light text-dark border"><?= count($sistem_loglari) ?></span>
                </a>

                <!-- Öğrenci Seçim Listesi -->
                <div class="sidebar-section-title d-flex justify-content-between align-items-center mt-2">
                    <span>Öğrenci Dosyaları</span>
                    <span class="badge rounded-pill bg-light text-muted border"><?= count($ogrenciler) ?></span>
                </div>

                <?php if (count($ogrenciler) > 4): ?>
                    <div class="px-3 pb-2">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="solOgrenciAra" class="form-control" placeholder="Öğrenci ara...">
                        </div>
                    </div>
                <?php endif; ?>

                <div class="sidebar-ogr-list" id="solOgrenciListesi">
                    <?php if (count($ogrenciler) > 0): ?>
                        <?php foreach ($ogrenciler as $ogr): ?>
                            <?php
                                $oid = (int) $ogr['id'];
                                $secili_mi = ($gorunum === 'ogrenci' && $secili_ogr_id === $oid);
                                $pt_kod = mb_strtolower((string) $ogr['program_turu'], 'UTF-8');
                                $hedef = ($pt_kod === 'cap') ? $cap_hedef_akts : $yandal_hedef_akts;
                                $tam = $ogrenci_akts_ozet[$oid] ?? 0;
                                $yuzde = $hedef > 0 ? min(100, (int) round(($tam / $hedef) * 100)) : 0;
                                $bekleyen_t = $bekleyen_talep_sayisi[$oid] ?? 0;
                            ?>
                            <a href="baskan_panel.php?gorunum=ogrenci&ogrenci_id=<?= $oid ?>"
                               class="sidebar-link <?= $secili_mi ? 'active' : '' ?>"
                               data-ogr-arama="<?= e(mb_strtolower($ogr['ad_soyad'] . ' ' . $ogr['kullanici_adi'], 'UTF-8')) ?>">
                                <div class="min-w-0">
                                    <div class="text-truncate small <?= $secili_mi ? 'fw-bold' : 'fw-semibold' ?>">
                                        <?= e($ogr['ad_soyad']) ?>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        <?= e($ogr['kullanici_adi']) ?> · %<?= $yuzde ?> AKTS
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if ($bekleyen_t > 0): ?>
                                        <span class="badge rounded-pill bg-warning text-dark" title="Bekleyen ek belge talebi">!</span>
                                    <?php endif; ?>
                                    <span class="badge <?= $pt_kod === 'cap' ? 'badge-soft-navy' : 'badge-soft-warning' ?>" style="font-size: 0.68rem;">
                                        <?= e(mb_strtoupper((string) $ogr['program_turu'], 'UTF-8')) ?>
                                    </span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="p-4 text-center text-muted small">Kayıtlı öğrenci bulunmuyor.</div>
                    <?php endif; ?>
                </div>

                <div class="p-3 bg-light border-top small text-muted">
                    <div class="d-flex justify-content-between">
                        <span>Aktif Yönerge</span>
                        <strong class="text-dark"><?= e($aktif_yonerge_kodu) ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- SAĞ SÜTUN: SEÇİLİ ÖĞRENCİ DOSYASI VEYA SİSTEM DEĞİŞİKLİKLERİ -->
        <div class="col-lg-9">

            <?php if ($gorunum === 'ogrenci' && $secili_ogrenci): ?>
                <!-- ÖĞRENCİ BAŞLIK KARTI -->
                <div class="profil-banner p-4 mb-4 shadow-sm">
                    <div class="row align-items-center g-3">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <h5 class="mb-0 fw-bold"><?= e($secili_ogrenci['ad_soyad']) ?></h5>
                                <span class="badge" style="background: var(--su-gold); color: var(--su-navy);">
                                    <?= e(mb_strtoupper((string) $secili_ogrenci['program_turu'], 'UTF-8')) ?>
                                </span>
                                <?php if ((int) ($secili_ogrenci['aktif_mi'] ?? 1) === 1): ?>
                                    <span class="badge bg-success bg-opacity-75">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Pasif</span>
                                <?php endif; ?>
                            </div>
                            <div class="small opacity-75">
                                <i class="bi bi-person-badge me-1"></i><?= e($secili_ogrenci['kullanici_adi']) ?>
                                <span class="mx-2">|</span>
                                <i class="bi bi-envelope me-1"></i><?= e($secili_ogrenci['eposta']) ?>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="opacity-75">Program İlerlemesi</span>
                                <span class="fw-bold">%<?= $ogr_ilerleme ?> (<?= e($ogr_tamamlanan_akts) ?> / <?= $ogr_hedef_akts ?> AKTS)</span>
                            </div>
                            <div class="progress" style="height: 8px; background: rgba(255,255,255,0.2);">
                                <div class="progress-bar" style="width: <?= $ogr_ilerleme ?>%; background: var(--su-gold);"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ÖĞRENCİYE ÖZEL 3 ÖZET KART -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4 border-success">
                            <div class="text-muted small fw-semibold">Tamamlanan AKTS / Kredi</div>
                            <div class="fs-4 fw-bold text-success mt-1">
                                <?= e($ogr_tamamlanan_akts) ?> AKTS
                                <small class="fs-6 fw-normal text-muted">/ <?= e($ogr_tamamlanan_kredi) ?> Kredi</small>
                            </div>
                            <div class="small text-muted"><?= $ogr_gecilen_ders ?> onaylı ders geçildi</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-gold) !important;">
                            <div class="text-muted small fw-semibold">Devam Eden / Planlanan</div>
                            <div class="fs-4 fw-bold mt-1" style="color: #B48A14;"><?= e($ogr_planlanan_akts) ?> AKTS</div>
                            <div class="small text-muted">Toplam <?= count($secili_dersler) ?> ders kaydı</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-navy) !important;">
                            <div class="text-muted small fw-semibold">Belgeler & İşlem Geçmişi</div>
                            <div class="fs-4 fw-bold mt-1" style="color: var(--su-navy);">
                                <?= count($secili_belgeler) ?> <small class="fs-6 fw-normal text-muted">Belge</small>
                                <span class="text-muted mx-1">·</span>
                                <?= count($secili_loglar) ?> <small class="fs-6 fw-normal text-muted">İşlem</small>
                            </div>
                            <div class="small text-muted">
                                <?php
                                    $bekleyen_ek_adet = count(array_filter($secili_talepler, static fn($t) => ($t['durum'] ?? '') === 'bekliyor'));
                                    echo $bekleyen_ek_adet > 0 ? $bekleyen_ek_adet . ' bekleyen ek belge talebi' : 'Bekleyen ek belge talebi yok';
                                ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ÖĞRENCİ RESMİ KARARLARI (VARSA) -->
                <?php if (count($secili_kararlar) > 0): ?>
                    <div class="karar-seridi p-3 mb-4">
                        <div class="fw-bold small mb-2" style="color: var(--su-navy);">
                            <i class="bi bi-award-fill me-2" style="color: #B48A14;"></i>Öğrenci Hakkındaki Resmi Kararlar
                        </div>
                        <div class="d-flex flex-column gap-1 small">
                            <?php foreach ($secili_kararlar as $kr): ?>
                                <?php
                                    $k_tur = mb_convert_case(str_replace('_', ' ', (string) ($kr['karar_turu'] ?? 'Karar')), MB_CASE_TITLE, 'UTF-8');
                                    $k_not = (string) ($kr['aciklama'] ?? $kr['gerekce'] ?? '');
                                    $k_tar = $kr['karar_tarihi'] ?? $kr['olusturma_tarihi'] ?? $kr['tarih'] ?? null;
                                ?>
                                <div>
                                    <span class="badge badge-soft-navy me-1"><?= e($k_tur) ?></span>
                                    <?php if (!empty($kr['yonerge_versiyonu'])): ?>
                                        <span class="text-muted me-1">(<?= e($kr['yonerge_versiyonu']) ?>)</span>
                                    <?php endif; ?>
                                    <span><?= e($k_not) ?></span>
                                    <?php if ($k_tar): ?>
                                        <span class="text-muted ms-1">· <?= e(date('d.m.Y', strtotime((string) $k_tar))) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- ÖĞRENCİ SEKMELERİ: DERSLER | BELGELER | ÖĞRENCİ GEÇMİŞİ -->
                <div class="portal-card">
                    <ul class="nav nav-tabs portal-tabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-ogr-ders" type="button" role="tab">
                                <i class="bi bi-journal-bookmark me-1"></i>Dersler
                                <span class="badge rounded-pill bg-light text-dark border ms-1"><?= count($secili_dersler) ?></span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-ogr-belge" type="button" role="tab">
                                <i class="bi bi-folder2-open me-1"></i>Belgeler
                                <span class="badge rounded-pill bg-light text-dark border ms-1"><?= count($secili_belgeler) ?></span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-ogr-log" type="button" role="tab">
                                <i class="bi bi-clock-history me-1"></i>Öğrenci İşlem Geçmişi
                                <span class="badge rounded-pill bg-light text-dark border ms-1"><?= count($secili_loglar) ?></span>
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- ALT SEKME 1: DERSLER -->
                        <div class="tab-pane fade show active" id="tab-ogr-ders" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover portal-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Dönem</th>
                                            <th>Ders</th>
                                            <th>Kredi / AKTS</th>
                                            <th>Not</th>
                                            <th>Ders Durumu</th>
                                            <th>Onay</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (count($secili_dersler) > 0): ?>
                                            <?php foreach ($secili_dersler as $d): ?>
                                                <?php
                                                    $dkod = (string) ($d['durum'] ?? '');
                                                    $dyazi = $durum_etiketleri[$dkod] ?? ucfirst($dkod);
                                                    $deneme = $secili_deneme[(int) $d['id']] ?? 1;
                                                ?>
                                                <tr>
                                                    <td class="text-nowrap small text-muted"><?= e($d['akademik_yil_donem']) ?></td>
                                                    <td>
                                                        <div class="fw-semibold">
                                                            <span style="color: var(--su-navy);"><?= e($d['ders_kodu']) ?></span> – <?= e($d['ders_adi']) ?>
                                                            <?php if ($deneme > 1): ?>
                                                                <span class="badge badge-soft-warning ms-1"><?= $deneme ?>. Deneme</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if (!empty($d['ekleme_gerekcesi'])): ?>
                                                            <div class="small text-muted mt-1"><em>Koordinatör Notu: <?= e($d['ekleme_gerekcesi']) ?></em></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-nowrap"><?= e($d['kredi']) ?> / <?= e($d['akts']) ?></td>
                                                    <td><strong><?= $d['harf_notu'] ? e($d['harf_notu']) : '—' ?></strong></td>
                                                    <td><span class="badge badge-soft-navy"><?= e($dyazi) ?></span></td>
                                                    <td>
                                                        <?php if ($d['onay_durumu'] === 'onaylandi'): ?>
                                                            <span class="badge badge-soft-success">Onaylandı</span>
                                                        <?php elseif ($d['onay_durumu'] === 'bekliyor'): ?>
                                                            <span class="badge badge-soft-warning">Bekliyor</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-soft-danger">Reddedildi</span>
                                                            <?php if (!empty($d['ret_gerekcesi'])): ?>
                                                                <div class="small text-danger mt-1"><?= e($d['ret_gerekcesi']) ?></div>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="6" class="text-center py-5 text-muted">Bu öğrenciye ait ders kaydı bulunmuyor.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- ALT SEKME 2: BELGELER -->
                        <div class="tab-pane fade" id="tab-ogr-belge" role="tabpanel">
                            <?php if (count($secili_talepler) > 0): ?>
                                <div class="p-3 bg-light border-bottom small">
                                    <div class="fw-semibold text-dark mb-1">Koordinatör Ek Belge Talepleri</div>
                                    <?php foreach ($secili_talepler as $st): ?>
                                        <div class="d-flex justify-content-between align-items-center py-1">
                                            <span><strong><?= e($st['belge_turu']) ?></strong> — <?= e($st['aciklama']) ?></span>
                                            <span class="badge <?= $st['durum'] === 'yuklendi' ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                                                <?= $st['durum'] === 'yuklendi' ? 'Yüklendi' : 'Bekliyor' ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-hover portal-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Yüklenme Tarihi</th>
                                            <th>Belge Türü</th>
                                            <th>Onay Durumu</th>
                                            <th class="text-end">Dosya</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (count($secili_belgeler) > 0): ?>
                                            <?php foreach ($secili_belgeler as $b): ?>
                                                <tr>
                                                    <td class="text-nowrap small text-muted"><?= e(date('d.m.Y H:i', strtotime($b['yuklenme_tarihi']))) ?></td>
                                                    <td class="fw-semibold"><?= e($b['belge_turu']) ?></td>
                                                    <td>
                                                        <?php if ($b['onay_durumu'] === 'onaylandi'): ?>
                                                            <span class="badge badge-soft-success">Onaylandı</span>
                                                        <?php elseif ($b['onay_durumu'] === 'bekliyor'): ?>
                                                            <span class="badge badge-soft-warning">İnceleniyor</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-soft-danger">Reddedildi</span>
                                                            <?php if (!empty($b['ret_gerekcesi'])): ?>
                                                                <div class="small text-danger mt-1"><?= e($b['ret_gerekcesi']) ?></div>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end">
                                                        <a href="belge_indir.php?id=<?= (int) $b['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                                            <i class="bi bi-file-earmark-text me-1"></i>İncele
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="4" class="text-center py-5 text-muted">Bu öğrenciye ait yüklenmiş belge bulunmuyor.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- ALT SEKME 3: ÖĞRENCİYE ÖZEL İŞLEM GEÇMİŞİ -->
                        <div class="tab-pane fade" id="tab-ogr-log" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table table-hover portal-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Tarih</th>
                                            <th>İşlemi Yapan</th>
                                            <th>İşlem</th>
                                            <th>Açıklama</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (count($secili_loglar) > 0): ?>
                                            <?php foreach ($secili_loglar as $sl): ?>
                                                <tr>
                                                    <td class="text-nowrap small text-muted">
                                                        <div class="fw-semibold text-dark"><?= e(date('d.m.Y', strtotime($sl['tarih']))) ?></div>
                                                        <div><?= e(date('H:i', strtotime($sl['tarih']))) ?></div>
                                                    </td>
                                                    <td class="text-nowrap">
                                                        <div class="fw-semibold"><?= e($sl['yapan']) ?></div>
                                                        <div class="small text-muted"><?= e($sl['rol']) ?></div>
                                                    </td>
                                                    <td class="text-nowrap">
                                                        <span class="badge <?= e($sl['rozet_sinif']) ?> px-2 py-1"><?= e($sl['etiket']) ?></span>
                                                    </td>
                                                    <td>
                                                        <?php if ($sl['baslik'] !== ''): ?>
                                                            <div class="fw-semibold text-dark"><?= e($sl['baslik']) ?></div>
                                                        <?php endif; ?>
                                                        <div class="small text-secondary"><?= e($sl['detay']) ?></div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="4" class="text-center py-5 text-muted">Bu öğrenci için kaydedilmiş bir işlem geçmişi yok.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <!-- SİSTEM & YÖNERGE DEĞİŞİKLİKLERİ GÖRÜNÜMÜ -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-navy) !important;">
                            <div class="text-muted small fw-semibold">Aktif Yönerge</div>
                            <div class="fs-4 fw-bold mt-1" style="color: var(--su-navy);"><?= e($aktif_yonerge_kodu) ?></div>
                            <div class="small text-muted">ÇAP: <?= $cap_hedef_akts ?> AKTS · Yandal: <?= $yandal_hedef_akts ?> AKTS</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4 border-success">
                            <div class="text-muted small fw-semibold">Ders Kataloğu</div>
                            <div class="fs-4 fw-bold text-success mt-1"><?= $katalog_aktif ?> <small class="fs-6 fw-normal text-muted">Aktif Ders</small></div>
                            <div class="small text-muted"><?= $katalog_pasif ?> pasif ders</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="kpi-card p-3 h-100 border-start border-4" style="border-left-color: var(--su-gold) !important;">
                            <div class="text-muted small fw-semibold">Sistem Değişikliği</div>
                            <div class="fs-4 fw-bold mt-1" style="color: #B48A14;"><?= count($sistem_loglari) ?></div>
                            <div class="small text-muted">Katalog ve yönerge hareketleri</div>
                        </div>
                    </div>
                </div>

                <div class="portal-card">
                    <div class="p-3 border-bottom bg-light d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2" style="border-radius: 12px 12px 0 0;">
                        <div>
                            <h6 class="mb-0 fw-bold" style="color: var(--su-navy);">
                                <i class="bi bi-sliders2 me-2" style="color: var(--su-gold);"></i>Sistem & Yönerge Değişiklik Geçmişi
                            </h6>
                            <div class="small text-muted">Ders kataloğu ve yönerge kurallarında yapılan değişiklikler</div>
                        </div>
                        <div style="min-width: 240px;">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" id="sistemLogAra" class="form-control" placeholder="Ders, yönerge veya kişi ara...">
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover portal-table mb-0" id="sistemLogTablo">
                            <thead>
                                <tr>
                                    <th>Tarih</th>
                                    <th>İşlemi Yapan</th>
                                    <th>İşlem</th>
                                    <th>Açıklama</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($sistem_loglari) > 0): ?>
                                    <?php foreach ($sistem_loglari as $sl): ?>
                                        <tr>
                                            <td class="text-nowrap small text-muted">
                                                <div class="fw-semibold text-dark"><?= e(date('d.m.Y', strtotime($sl['tarih']))) ?></div>
                                                <div><?= e(date('H:i', strtotime($sl['tarih']))) ?></div>
                                            </td>
                                            <td class="text-nowrap">
                                                <div class="fw-semibold"><?= e($sl['yapan']) ?></div>
                                                <div class="small text-muted"><?= e($sl['rol']) ?></div>
                                            </td>
                                            <td class="text-nowrap">
                                                <span class="badge <?= e($sl['rozet_sinif']) ?> px-2 py-1"><?= e($sl['etiket']) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($sl['baslik'] !== ''): ?>
                                                    <div class="fw-semibold text-dark"><?= e($sl['baslik']) ?></div>
                                                <?php endif; ?>
                                                <div class="small text-secondary"><?= e($sl['detay']) ?></div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">Henüz sistem veya yönerge değişikliği kaydedilmemiş.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Sol menü öğrenci araması
    const solAra = document.getElementById('solOgrenciAra');
    if (solAra) {
        solAra.addEventListener('input', function () {
            const q = this.value.toLocaleLowerCase('tr-TR').trim();
            document.querySelectorAll('#solOgrenciListesi a[data-ogr-arama]').forEach(el => {
                const hedef = el.getAttribute('data-ogr-arama') || '';
                el.style.display = (!q || hedef.includes(q)) ? '' : 'none';
            });
        });
    }

    // Sistem değişiklikleri anlık araması
    const sistemAra = document.getElementById('sistemLogAra');
    if (sistemAra) {
        sistemAra.addEventListener('input', function () {
            const q = this.value.toLocaleLowerCase('tr-TR').trim();
            document.querySelectorAll('#sistemLogTablo tbody tr').forEach(tr => {
                tr.style.display = (!q || tr.textContent.toLocaleLowerCase('tr-TR').includes(q)) ? '' : 'none';
            });
        });
    }
</script>
</body>
</html>