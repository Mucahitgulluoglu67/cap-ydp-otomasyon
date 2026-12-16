<?php
require_once 'guvenlik.php';
yetki_kontrol(['koordinator']);

require_once 'baglanti.php';

$koordinator_id = (int) $_SESSION['kullanici_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
}

try {
    $durum_kolon = $db->query("SHOW COLUMNS FROM ogrenci_dersleri LIKE 'durum'")->fetch();
    if ($durum_kolon && stripos((string) $durum_kolon['Type'], 'cikarildi') === false) {
        $db->exec("ALTER TABLE ogrenci_dersleri MODIFY COLUMN durum ENUM('planlandi', 'alindi', 'gecti', 'kaldi', 'muaf', 'cikarildi') DEFAULT 'planlandi'");
    }
    $mevcut_kolonlar = $db->query('SHOW COLUMNS FROM ogrenci_dersleri')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('deneme_sayisi', $mevcut_kolonlar, true)) {
        $db->exec('ALTER TABLE ogrenci_dersleri ADD COLUMN deneme_sayisi INT NOT NULL DEFAULT 1');
    }
    if (!in_array('alinan_donem', $mevcut_kolonlar, true)) {
        $db->exec('ALTER TABLE ogrenci_dersleri ADD COLUMN alinan_donem VARCHAR(50) NULL');
    }
} catch (PDOException $e) {
    error_log('ogrenci_dersleri şema güncellemesi: ' . $e->getMessage());
}

$ders_yonetim_bildirim = $_SESSION['ders_yonetim_bildirim'] ?? null;
unset($_SESSION['ders_yonetim_bildirim']);

// Ders Kataloğu İşlemleri (Ekle, Güncelle, Pasife Al, Aktife Al)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['katalog_islem'])) {
    $katalog_islem = $_POST['katalog_islem'];
    $katalog_id = filter_var($_POST['katalog_id'] ?? 0, FILTER_VALIDATE_INT);
    try {
        if (!in_array($katalog_islem, ['ekle', 'guncelle', 'pasife_al', 'aktife_al'], true)) {
            throw new RuntimeException('Geçersiz katalog işlemi.');
        }
        if ($katalog_islem !== 'ekle' && (!$katalog_id || $katalog_id < 1)) {
            throw new RuntimeException('Geçerli bir ders seçin.');
        }
        if (!in_array($katalog_islem, ['pasife_al', 'aktife_al'], true)) {
            $ders_kodu = is_string($_POST['ders_kodu'] ?? null) ? trim($_POST['ders_kodu']) : '';
            $ders_adi = is_string($_POST['ders_adi'] ?? null) ? trim($_POST['ders_adi']) : '';
            $kredi = filter_var($_POST['kredi'] ?? '', FILTER_VALIDATE_FLOAT);
            $akts = filter_var($_POST['akts'] ?? '', FILTER_VALIDATE_FLOAT);
            if ($ders_kodu === '' || mb_strlen($ders_kodu) > 20 || $ders_adi === '' || mb_strlen($ders_adi) > 255
                || $kredi === false || !is_finite($kredi) || $kredi < 0 || $kredi > 99.99
                || $akts === false || !is_finite($akts) || $akts < 0 || $akts > 99.99) {
                throw new RuntimeException('Ders kodu, adı, kredi ve AKTS bilgilerini geçerli şekilde girin.');
            }
        }

        $db->beginTransaction();
        $eski_katalog = null;
        if ($katalog_islem !== 'ekle') {
            $katalog_kontrol = $db->prepare('SELECT * FROM ders_katalogu WHERE id = ? FOR UPDATE');
            $katalog_kontrol->execute([$katalog_id]);
            $eski_katalog = $katalog_kontrol->fetch();
            if (!$eski_katalog) {
                throw new RuntimeException('Katalog dersi bulunamadı.');
            }
        }
        if (!in_array($katalog_islem, ['pasife_al', 'aktife_al'], true)) {
            $kod_kontrol = $db->prepare('SELECT id FROM ders_katalogu WHERE ders_kodu = ? AND id <> ?');
            $kod_kontrol->execute([$ders_kodu, $katalog_islem === 'ekle' ? 0 : $katalog_id]);
            if ($kod_kontrol->fetch()) {
                throw new RuntimeException('Bu ders kodu katalogda zaten kayıtlı.');
            }
        }
        if ($katalog_islem === 'ekle') {
            $katalog_kaydet = $db->prepare('INSERT INTO ders_katalogu (ders_kodu, ders_adi, kredi, akts, aktif_mi) VALUES (?, ?, ?, ?, 1)');
            $katalog_kaydet->execute([$ders_kodu, $ders_adi, $kredi, $akts]);
            $katalog_id = (int) $db->lastInsertId();
            $log_turu = 'KATALOG_EKLENDI';
        } elseif ($katalog_islem === 'guncelle') {
            $katalog_kaydet = $db->prepare('UPDATE ders_katalogu SET ders_kodu = ?, ders_adi = ?, kredi = ?, akts = ? WHERE id = ?');
            $katalog_kaydet->execute([$ders_kodu, $ders_adi, $kredi, $akts, $katalog_id]);
            $log_turu = 'KATALOG_GUNCELLENDI';
        } elseif ($katalog_islem === 'pasife_al') {
            if (!(int) $eski_katalog['aktif_mi']) {
                throw new RuntimeException('Bu ders zaten pasif.');
            }
            $katalog_kaydet = $db->prepare('UPDATE ders_katalogu SET aktif_mi = 0 WHERE id = ?');
            $katalog_kaydet->execute([$katalog_id]);
            $log_turu = 'KATALOG_PASIFE_ALINDI';
        } else {
            if ((int) $eski_katalog['aktif_mi'] === 1) {
                throw new RuntimeException('Bu ders zaten aktif.');
            }
            $katalog_kaydet = $db->prepare('UPDATE ders_katalogu SET aktif_mi = 1 WHERE id = ?');
            $katalog_kaydet->execute([$katalog_id]);
            $log_turu = 'KATALOG_AKTIFE_ALINDI';
        }
        $katalog_son = $db->prepare('SELECT * FROM ders_katalogu WHERE id = ?');
        $katalog_son->execute([$katalog_id]);
        $katalog_log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, eski_deger, yeni_deger, islem_tarihi) VALUES (?, ?, 'ders_katalogu', ?, ?, ?, NOW())");
        $katalog_log->execute([
            $koordinator_id, $log_turu, $katalog_id,
            $eski_katalog ? json_encode($eski_katalog, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            json_encode($katalog_son->fetch(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        ]);
        $db->commit();
        $_SESSION['ders_yonetim_bildirim'] = ['tur' => 'success', 'mesaj' => 'Ders kataloğu başarıyla güncellendi.'];
        header('Location: koordinator_panel.php?sekme=ders-katalogu');
        exit;
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Course catalog operation failed: ' . $e->getMessage());
        $ders_yonetim_bildirim = ['tur' => 'danger', 'mesaj' => 'Katalog işlemi kaydedilemedi. Ders kodunu ve veritabanı yapısını kontrol edin.'];
    } catch (RuntimeException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $ders_yonetim_bildirim = ['tur' => 'warning', 'mesaj' => $e->getMessage()];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Course catalog operation failed: ' . $e->getMessage());
        $ders_yonetim_bildirim = ['tur' => 'danger', 'mesaj' => 'Katalog işlemi tamamlanamadı.'];
    }
}

// Öğrenciden Gerekçeli Ders Çıkarma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ders_cikar'])) {
    $cikar_ders_id = filter_var($_POST['cikar_ders_id'] ?? 0, FILTER_VALIDATE_INT);
    $gerekce = is_string($_POST['cikarma_gerekcesi'] ?? null) ? trim($_POST['cikarma_gerekcesi']) : '';
    try {
        if (!$cikar_ders_id || $cikar_ders_id < 1 || $gerekce === '' || mb_strlen($gerekce) > 2000) {
            throw new RuntimeException('Geçerli bir ders ve en fazla 2000 karakterlik çıkarma gerekçesi girin.');
        }

        $db->beginTransaction();
        $cikar_kontrol = $db->prepare("SELECT d.id, d.ogrenci_id, d.durum FROM ogrenci_dersleri d JOIN kullanicilar k ON k.id = d.ogrenci_id WHERE d.id = ? AND d.iptal_mi = 0 AND k.rol = 'ogrenci' FOR UPDATE");
        $cikar_kontrol->execute([$cikar_ders_id]);
        $cikar_ders = $cikar_kontrol->fetch();
        if (!$cikar_ders || $cikar_ders['durum'] === 'cikarildi') {
            throw new RuntimeException('Ders bulunamadı veya daha önce çıkarılmış.');
        }
        $cikar_guncelle = $db->prepare("UPDATE ogrenci_dersleri SET durum = 'cikarildi' WHERE id = ? AND iptal_mi = 0 AND durum <> 'cikarildi'");
        $cikar_guncelle->execute([$cikar_ders_id]);
        if ($cikar_guncelle->rowCount() !== 1) {
            throw new RuntimeException('Ders çıkarılamadı. Listeyi yenileyip tekrar deneyin.');
        }
        $cikar_log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, eski_deger, yeni_deger, islem_tarihi) VALUES (?, 'DERS_CIKARILDI', 'ogrenci_dersleri', ?, ?, ?, NOW())");
        $cikar_log->execute([
            $koordinator_id, $cikar_ders_id, $cikar_ders['durum'],
            json_encode(['durum' => 'cikarildi', 'gerekce' => $gerekce], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        ]);
        $db->commit();
        $_SESSION['ders_yonetim_bildirim'] = ['tur' => 'success', 'mesaj' => 'Ders çıkarıldı; kayıt korundu, gerekçe ve işlem tarihi kaydedildi.'];
        header('Location: koordinator_panel.php?sekme=ogrenci-yonetimi&ogrenci_id=' . (int) $cikar_ders['ogrenci_id']);
        exit;
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Course removal failed: ' . $e->getMessage());
        $ders_yonetim_bildirim = ['tur' => 'danger', 'mesaj' => 'Ders çıkarılamadı. Veritabanı güncellemesinin uygulandığından emin olun.'];
    } catch (RuntimeException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $ders_yonetim_bildirim = ['tur' => 'warning', 'mesaj' => $e->getMessage()];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Course removal failed: ' . $e->getMessage());
        $ders_yonetim_bildirim = ['tur' => 'danger', 'mesaj' => 'Ders çıkarma işlemi tamamlanamadı.'];
    }
}

if (isset($_GET['mesaj_oku_id'])) {
    $mesaj_oku_id = (int) $_GET['mesaj_oku_id'];
    $okundu_yap = $db->prepare("UPDATE mesajlar SET okundu_mu = 1 WHERE gonderen_id = ? AND alici_id = ?");
    $okundu_yap->execute([$mesaj_oku_id, $koordinator_id]);
    exit;
}

// Koordinatör Ders Onay/Ret İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem_turu']) && isset($_POST['kayit_id'])) {
    $kayit_id = (int) $_POST['kayit_id'];
    $yeni_durum = $_POST['islem_turu'] === 'onayla' ? 'onaylandi' : 'reddedildi';
    $ret_gerekcesi = trim($_POST['ret_gerekcesi'] ?? '');

    if ($yeni_durum === 'reddedildi' && $ret_gerekcesi === '') {
        header('Location: koordinator_panel.php?sekme=ders-onaylari&hata=gerekce_zorunlu');
        exit;
    }

    $eski_sorgu = $db->prepare("SELECT onay_durumu FROM ogrenci_dersleri WHERE id = ? AND iptal_mi = 0");
    $eski_sorgu->execute([$kayit_id]);
    $eski = $eski_sorgu->fetch();

    if ($eski) {
        $gerekce_kayit = ($yeni_durum === 'reddedildi') ? $ret_gerekcesi : null;
        $guncelle = $db->prepare("UPDATE ogrenci_dersleri SET onay_durumu = ?, ret_gerekcesi = ? WHERE id = ?");
        $guncelle->execute([$yeni_durum, $gerekce_kayit, $kayit_id]);

        $log_deger = ($yeni_durum === 'reddedildi')
            ? 'reddedildi (Gerekçe: ' . mb_strimwidth($ret_gerekcesi, 0, 180, '...') . ')'
            : 'onaylandi';

        $log = $db->prepare("
            INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, eski_deger, yeni_deger)
            VALUES (?, 'DERS_ONAY', 'ogrenci_dersleri', ?, ?, ?)
        ");
        $log->execute([$koordinator_id, $kayit_id, $eski['onay_durumu'], $log_deger]);
    }

    header('Location: koordinator_panel.php?sekme=ders-onaylari');
    exit;
}

// Not Onay/Ret İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['not_islem_turu']) && isset($_POST['not_kayit_id'])) {
    $not_kayit_id = (int) $_POST['not_kayit_id'];
    $not_yeni_durum = $_POST['not_islem_turu'] === 'onayla' ? 'onaylandi' : 'reddedildi';
    $not_ret_gerekcesi = trim($_POST['ret_gerekcesi'] ?? '');

    if ($not_yeni_durum === 'reddedildi' && $not_ret_gerekcesi === '') {
        header('Location: koordinator_panel.php?sekme=not-onaylari&hata=gerekce_zorunlu');
        exit;
    }

    $not_eski_sorgu = $db->prepare("SELECT onay_durumu FROM ogrenci_dersleri WHERE id = ? AND iptal_mi = 0 AND durum <> 'cikarildi'");
    $not_eski_sorgu->execute([$not_kayit_id]);
    $not_eski_deger = $not_eski_sorgu->fetchColumn();

    $not_gerekce_kayit = ($not_yeni_durum === 'reddedildi') ? $not_ret_gerekcesi : null;
    $not_guncelle = $db->prepare("UPDATE ogrenci_dersleri SET onay_durumu = ?, ret_gerekcesi = ? WHERE id = ? AND iptal_mi = 0 AND durum <> 'cikarildi'");
    if ($not_guncelle->execute([$not_yeni_durum, $not_gerekce_kayit, $not_kayit_id]) && $not_guncelle->rowCount() > 0) {
        $not_log_deger = ($not_yeni_durum === 'reddedildi')
            ? 'reddedildi (Gerekçe: ' . mb_strimwidth($not_ret_gerekcesi, 0, 180, '...') . ')'
            : 'onaylandi';
        $not_log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, eski_deger, yeni_deger) VALUES (?, ?, 'ogrenci_dersleri', ?, ?, ?)");
        $not_log->execute([$koordinator_id, strtoupper($not_yeni_durum), $not_kayit_id, $not_eski_deger, $not_log_deger]);
    }

    header('Location: koordinator_panel.php?sekme=not-onaylari');
    exit;
}

// Belge Onay/Ret İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['belge_islem_turu']) && isset($_POST['belge_id'])) {
    $belge_id = (int) $_POST['belge_id'];
    $belge_yeni_durum = $_POST['belge_islem_turu'] === 'onayla' ? 'onaylandi' : 'reddedildi';
    $belge_ret_gerekcesi = trim($_POST['ret_gerekcesi'] ?? '');

    if ($belge_yeni_durum === 'reddedildi' && $belge_ret_gerekcesi === '') {
        header('Location: koordinator_panel.php?sekme=belge-onaylari&hata=gerekce_zorunlu');
        exit;
    }

    $belge_eski_sorgu = $db->prepare("SELECT onay_durumu FROM belgeler WHERE id = ?");
    $belge_eski_sorgu->execute([$belge_id]);
    $belge_eski_deger = $belge_eski_sorgu->fetchColumn();

    $belge_gerekce_kayit = ($belge_yeni_durum === 'reddedildi') ? $belge_ret_gerekcesi : null;
    $belge_guncelle = $db->prepare("UPDATE belgeler SET onay_durumu = ?, ret_gerekcesi = ? WHERE id = ?");
    if ($belge_guncelle->execute([$belge_yeni_durum, $belge_gerekce_kayit, $belge_id])) {
        $belge_log_deger = ($belge_yeni_durum === 'reddedildi')
            ? 'reddedildi (Gerekçe: ' . mb_strimwidth($belge_ret_gerekcesi, 0, 180, '...') . ')'
            : 'onaylandi';
        $belge_log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, eski_deger, yeni_deger) VALUES (?, ?, 'belgeler', ?, ?, ?)");
        $belge_log->execute([$koordinator_id, strtoupper($belge_yeni_durum), $belge_id, $belge_eski_deger, $belge_log_deger]);
    }

    header('Location: koordinator_panel.php?sekme=belge-onaylari');
    exit;
}

// Öğrenciye mesaj yanıtlama
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mesaj_gonder'])) {
    $alici_id = (int) ($_POST['alici_id'] ?? 0);
    $mesaj_metni = trim($_POST['mesaj_metni'] ?? '');

    if ($alici_id > 0 && $mesaj_metni !== '') {
        $ogrenci_kontrol = $db->prepare("SELECT id FROM kullanicilar WHERE id = :id AND rol = 'ogrenci'");
        $ogrenci_kontrol->execute(['id' => $alici_id]);

        if ($ogrenci_kontrol->fetch()) {
            $ekle = $db->prepare("
                INSERT INTO mesajlar (gonderen_id, alici_id, mesaj)
                VALUES (:gonderen_id, :alici_id, :mesaj)
            ");
            $ekle->execute([
                'gonderen_id' => $koordinator_id,
                'alici_id' => $alici_id,
                'mesaj' => $mesaj_metni
            ]);
            header('Location: koordinator_panel.php?yanit=' . $alici_id);
            exit;
        }
    }
}

$ayar_mesaj = '';
$ayar_mesaj_tur = '';
$ayar_kaydedildi = false;

// Koordinatör Ek Belge Talebi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ek_belge_talep_et'])) {
    $talep_ogr_id = (int) ($_POST['talep_ogrenci_id'] ?? 0);
    $talep_belge_turu = trim($_POST['talep_belge_turu'] ?? '');
    $talep_aciklama = trim($_POST['talep_aciklama'] ?? '');

    if ($talep_ogr_id > 0 && $talep_belge_turu !== '' && $talep_aciklama !== '') {
        $ekle_talep = $db->prepare("
            INSERT INTO ek_belge_talepleri (ogrenci_id, belge_turu, aciklama, durum, talep_eden_id)
            VALUES (?, ?, ?, 'bekliyor', ?)
        ");
        $ekle_talep->execute([$talep_ogr_id, $talep_belge_turu, $talep_aciklama, $koordinator_id]);
        $yeni_tid = (int) $db->lastInsertId();

        $log = $db->prepare("
            INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger)
            VALUES (?, 'EK_BELGE_TALEBI', 'ek_belge_talepleri', ?, ?)
        ");
        $log->execute([
            $koordinator_id,
            $yeni_tid,
            $talep_belge_turu . ': ' . mb_strimwidth($talep_aciklama, 0, 160, '...')
        ]);
    }

    header('Location: koordinator_panel.php?sekme=belge-onaylari');
    exit;
}

// Koordinatör Gerekçeli Ders Ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['koordinator_ders_ekle'])) {
    $hedef_ogr_id = (int) ($_POST['hedef_ogrenci_id'] ?? 0);
    $katalog_ders_id = (int) ($_POST['katalog_ders_id'] ?? 0);
    $donem_bilgi = trim($_POST['akademik_yil_donem'] ?? '2025-2026 Bahar');
    $ekleme_gerekce = trim($_POST['ekleme_gerekcesi'] ?? '');

    if ($hedef_ogr_id > 0 && $katalog_ders_id > 0 && $ekleme_gerekce !== '') {
        $kd_sorgu = $db->prepare("SELECT ders_kodu, ders_adi, kredi, akts FROM ders_katalogu WHERE id = ?");
        $kd_sorgu->execute([$katalog_ders_id]);
        $kd = $kd_sorgu->fetch();

        if ($kd) {
            $ekle_d = $db->prepare("
                INSERT INTO ogrenci_dersleri
                    (ogrenci_id, akademik_yil_donem, ders_kodu, ders_adi, kredi, akts, durum, onay_durumu, ekleme_gerekcesi, iptal_mi)
                VALUES (?, ?, ?, ?, ?, ?, 'alinmakta', 'onaylandi', ?, 0)
            ");
            $ekle_d->execute([
                $hedef_ogr_id,
                $donem_bilgi,
                $kd['ders_kodu'],
                $kd['ders_adi'],
                $kd['kredi'],
                $kd['akts'],
                $ekleme_gerekce
            ]);
            $yeni_did = (int) $db->lastInsertId();

            $log = $db->prepare("
                INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger)
                VALUES (?, 'KOORDINATOR_DERS_EKLE', 'ogrenci_dersleri', ?, ?)
            ");
            $log->execute([
                $koordinator_id,
                $yeni_did,
                $kd['ders_kodu'] . ' eklendi (Gerekçe: ' . mb_strimwidth($ekleme_gerekce, 0, 150, '...') . ')'
            ]);
        }
    }

    header('Location: koordinator_panel.php?sekme=ders-onaylari');
    exit;
}

// Koordinatör Karar Kaydı (Mezuniyet / Sertifika / Kayıt Silme / Uyarı)
$karar_mesaj = '';
$karar_mesaj_tur = '';
$karar_islem_yapildi = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['karar_kaydet'])) {
    $karar_ogrenci_id = (int) ($_POST['karar_ogrenci_id'] ?? 0);
    $karar_turu = trim($_POST['karar_turu'] ?? '');
    $karar_gerekce = trim($_POST['karar_gerekce'] ?? '');
    $sistem_uyarisi = trim($_POST['sistem_uyarisi'] ?? '');
    $izinli_kararlar = ['mezuniyet', 'sertifika', 'kayit_silme', 'uyari'];
    $karar_islem_yapildi = true;

    if ($karar_ogrenci_id <= 0 || !in_array($karar_turu, $izinli_kararlar, true) || $karar_gerekce === '') {
        $karar_mesaj = 'Lütfen öğrenci, karar türü ve gerekçe alanlarını eksiksiz doldurun.';
        $karar_mesaj_tur = 'warning';
    } else {
        $aktif_y = $db->query("SELECT versiyon_kodu FROM yonerge_kurallari WHERE aktif_mi = 1 ORDER BY id DESC LIMIT 1")->fetch();
        $y_kod = $aktif_y['versiyon_kodu'] ?? 'v1.0';

        $ekle_karar = $db->prepare("
            INSERT INTO ogrenci_kararlari (ogrenci_id, karar_turu, sistem_uyarisi, gerekce, yonerge_versiyon, karar_veren_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $ekle_karar->execute([$karar_ogrenci_id, $karar_turu, $sistem_uyarisi, $karar_gerekce, $y_kod, $koordinator_id]);
        $yeni_kid = (int) $db->lastInsertId();

        // Kayıt silme kararıysa öğrenciyi pasife al (kayıt silinmez!)
        if ($karar_turu === 'kayit_silme') {
            $db->prepare("UPDATE kullanicilar SET aktif_mi = 0 WHERE id = ? AND rol = 'ogrenci'")->execute([$karar_ogrenci_id]);
        }

        // İşlem geçmişine kaydet
        $log = $db->prepare("
            INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger)
            VALUES (?, ?, 'ogrenci_kararlari', ?, ?)
        ");
        $log->execute([
            $koordinator_id,
            'KARAR_' . strtoupper($karar_turu),
            $yeni_kid,
            $karar_turu . ' (' . $y_kod . '): ' . mb_strimwidth($karar_gerekce, 0, 180, '...')
        ]);

        $karar_mesaj = 'Koordinatör kararı kaydedildi ve işlem geçmişine işlendi.';
        $karar_mesaj_tur = 'success';
    }
}

// Sistem ayarlarını yeni yönerge versiyonu olarak kaydet
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ayarlari_kaydet'])) {
    $versiyon_kodu = trim($_POST['versiyon_kodu'] ?? '');
    $cap_min_gano = trim($_POST['cap_min_gano'] ?? '');
    $yandal_min_gano = trim($_POST['yandal_min_gano'] ?? '');
    $max_belge_boyutu_mb = trim($_POST['max_belge_boyutu_mb'] ?? '');
    $aciklama = trim($_POST['aciklama'] ?? '');

    if ($versiyon_kodu === '' || $cap_min_gano === '' || $yandal_min_gano === '' || $max_belge_boyutu_mb === '') {
        $ayar_mesaj = 'Lütfen versiyon kodu ve tüm kural alanlarını doldurun.';
        $ayar_mesaj_tur = 'warning';
        $ayar_kaydedildi = true;
    } else {
        try {
            $db->beginTransaction();

            // Önceki aktif versiyonu pasife al (silinmez, arşivde kalır)
            $db->exec("UPDATE yonerge_kurallari SET aktif_mi = 0 WHERE aktif_mi = 1");

            // Yeni versiyonu ekle
            $yeni_versiyon = $db->prepare("
                INSERT INTO yonerge_kurallari
                    (versiyon_kodu, cap_min_gano, yandal_min_gano, max_belge_boyutu_mb, aciklama, aktif_mi, olusturan_id)
                VALUES (?, ?, ?, ?, ?, 1, ?)
            ");
            $yeni_versiyon->execute([
                $versiyon_kodu,
                (float) $cap_min_gano,
                (float) $yandal_min_gano,
                (int) $max_belge_boyutu_mb,
                $aciklama !== '' ? $aciklama : 'Yönerge güncellemesi',
                $koordinator_id
            ]);
            $yeni_vid = (int) $db->lastInsertId();

            // Geriye dönük uyumluluk için sistem_ayarlari tablosunu da güncel tut
            $guncelle_ayar = $db->prepare("UPDATE sistem_ayarlari SET ayar_degeri = :deger WHERE ayar_anahtari = :anahtar");
            $guncelle_ayar->execute(['deger' => $cap_min_gano, 'anahtar' => 'cap_min_gano']);
            $guncelle_ayar->execute(['deger' => $yandal_min_gano, 'anahtar' => 'yandal_min_gano']);
            $guncelle_ayar->execute(['deger' => $max_belge_boyutu_mb, 'anahtar' => 'max_belge_boyutu_mb']);

            // İşlem geçmişine (Audit Log) kaydet
            $log = $db->prepare("
                INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger)
                VALUES (?, 'YONERGE_VERSIYONU', 'yonerge_kurallari', ?, ?)
            ");
            $log->execute([
                $koordinator_id,
                $yeni_vid,
                $versiyon_kodu . ' (ÇAP:' . $cap_min_gano . ', YDP:' . $yandal_min_gano . ', MB:' . $max_belge_boyutu_mb . ')'
            ]);

            $db->commit();
            $ayar_mesaj = 'Yeni yönerge versiyonu (' . $versiyon_kodu . ') başarıyla yürürlüğe alındı.';
            $ayar_mesaj_tur = 'success';
            $ayar_kaydedildi = true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Yönerge versiyonlama hatası: ' . $e->getMessage());
            $ayar_mesaj = 'Yönerge versiyonu kaydedilemedi.';
            $ayar_mesaj_tur = 'danger';
            $ayar_kaydedildi = true;
        }
    }
}

$ogrenci_mesaj = '';
$ogrenci_mesaj_tur = '';
$ogrenci_form_goster = false;

// Yeni öğrenci tanımlama (Şifre güvenli hash ile kaydedilir)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ogrenci_ekle'])) {
    $yeni_ad_soyad = trim($_POST['ad_soyad'] ?? '');
    $yeni_kullanici_adi = trim($_POST['kullanici_adi'] ?? '');
    $yeni_sifre = trim($_POST['gecici_sifre'] ?? '');
    $yeni_program_turu = trim($_POST['program_turu'] ?? '');
    $izinli_program_turleri = ['cap', 'yandal'];

    if ($yeni_ad_soyad === '' || $yeni_kullanici_adi === '' || $yeni_sifre === '' || !in_array($yeni_program_turu, $izinli_program_turleri, true)) {
        $ogrenci_mesaj = 'Lütfen tüm alanları doldurun ve geçerli bir program tipi seçin.';
        $ogrenci_mesaj_tur = 'warning';
        $ogrenci_form_goster = true;
    } else {
        $yeni_kontrol = $db->prepare("SELECT id FROM kullanicilar WHERE kullanici_adi = ?");
        $yeni_kontrol->execute([$yeni_kullanici_adi]);

        if ($yeni_kontrol->fetch()) {
            $ogrenci_mesaj = 'Bu öğrenci numarası sistemde zaten kayıtlı.';
            $ogrenci_mesaj_tur = 'warning';
            $ogrenci_form_goster = true;
        } else {
            $sifre_hash = password_hash($yeni_sifre, PASSWORD_DEFAULT);
            $ekle_ogrenci = $db->prepare("INSERT INTO kullanicilar (kullanici_adi, sifre, ad_soyad, rol, program_turu, aktif_mi) VALUES (?, ?, ?, 'ogrenci', ?, 1)");
            if ($ekle_ogrenci->execute([$yeni_kullanici_adi, $sifre_hash, $yeni_ad_soyad, $yeni_program_turu])) {
                $ogrenci_log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger) VALUES (?, 'OGRENCI_EKLENDI', 'kullanicilar', ?, ?)");
                $ogrenci_log->execute([$koordinator_id, (int) $db->lastInsertId(), $yeni_kullanici_adi]);
                header('Location: koordinator_panel.php?ogrenci_eklendi=1');
                exit;
            }
        }
    }
}
// Toplu CSV ile Öğrenci Aktarımı
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csv_ogrenci_yukle'])) {
    $ogrenci_form_goster = true;
    $dosya = $_FILES['csv_dosya'] ?? null;

    if (!$dosya || ($dosya['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $ogrenci_mesaj = 'Lütfen geçerli bir CSV dosyası seçin.';
        $ogrenci_mesaj_tur = 'warning';
    } elseif (strtolower(pathinfo($dosya['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $ogrenci_mesaj = 'Yalnızca .csv uzantılı dosyalar yüklenebilir.';
        $ogrenci_mesaj_tur = 'warning';
    } else {
        $eklenen = 0;
        $atlanan = 0;
        $izinli_programlar = ['cap', 'yandal'];

        if (($handle = fopen($dosya['tmp_name'], 'r')) !== false) {
            $ilk_satir = fgets($handle);
            $ayirici = (substr_count((string)$ilk_satir, ';') >= substr_count((string)$ilk_satir, ',')) ? ';' : ',';
            rewind($handle);

            $kontrol_sorgu = $db->prepare("SELECT id FROM kullanicilar WHERE kullanici_adi = ?");
            $ekle_sorgu = $db->prepare("INSERT INTO kullanicilar (kullanici_adi, sifre, ad_soyad, rol, program_turu, aktif_mi) VALUES (?, ?, ?, 'ogrenci', ?, 1)");

            $satir_no = 0;
            while (($satir = fgetcsv($handle, 1000, $ayirici)) !== false) {
                $satir_no++;
                if (count($satir) < 4) {
                    $atlanan++;
                    continue;
                }

                $ad_soyad = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$satir[0]));
                $ogr_no = trim((string)$satir[1]);
                $gecici_sifre = trim((string)$satir[2]);
                $prog = strtolower(trim((string)$satir[3]));

                // Başlık satırını atla
                if ($satir_no === 1 && (mb_strtolower($ad_soyad, 'UTF-8') === 'ad_soyad' || mb_strtolower($ogr_no, 'UTF-8') === 'ogrenci_no')) {
                    continue;
                }

                if ($ad_soyad === '' || $ogr_no === '' || $gecici_sifre === '' || !in_array($prog, $izinli_programlar, true)) {
                    $atlanan++;
                    continue;
                }

                $kontrol_sorgu->execute([$ogr_no]);
                if ($kontrol_sorgu->fetch()) {
                    $atlanan++;
                    continue;
                }

                $hash = password_hash($gecici_sifre, PASSWORD_DEFAULT);
                if ($ekle_sorgu->execute([$ogr_no, $hash, $ad_soyad, $prog])) {
                    $eklenen++;
                } else {
                    $atlanan++;
                }
            }
            fclose($handle);

            if ($eklenen > 0) {
                $log = $db->prepare("INSERT INTO islem_gecmisi (kullanici_id, islem_turu, tablo_adi, kayit_id, yeni_deger) VALUES (?, 'TOPLU_OGRENCI_CSV', 'kullanicilar', 0, ?)");
                $log->execute([$koordinator_id, $eklenen . ' öğrenci eklendi, ' . $atlanan . ' satır atlandı']);
            }

            $ogrenci_mesaj = "CSV aktarımı tamamlandı: {$eklenen} öğrenci eklendi, {$atlanan} satır atlandı.";
            $ogrenci_mesaj_tur = $eklenen > 0 ? 'success' : 'warning';
        }
    }
}
if (isset($_GET['ogrenci_eklendi'])) {
    $ogrenci_mesaj = 'Yeni öğrenci başarıyla tanımlandı.';
    $ogrenci_mesaj_tur = 'success';
}

// Ana Sayfa istatistikleri
$bekleyen_ders_sayisi = (int) $db->query("SELECT COUNT(*) FROM ogrenci_dersleri WHERE onay_durumu = 'bekliyor' AND iptal_mi = 0 AND durum <> 'cikarildi'")->fetchColumn();

$okunmamis_sorgu = $db->prepare("SELECT COUNT(*) FROM mesajlar WHERE okundu_mu = 0 AND alici_id = ?");
$okunmamis_sorgu->execute([$koordinator_id]);
$okunmamis_mesaj_sayisi = (int) $okunmamis_sorgu->fetchColumn();

$bekleyen_belge_sayisi = (int) $db->query("SELECT COUNT(*) FROM belgeler WHERE onay_durumu = 'bekliyor'")->fetchColumn();

// Son 5 sistem aktivitesi
$son_islemler = $db->query("
    SELECT g.*, k.ad_soyad, k.kullanici_adi, k.rol
    FROM islem_gecmisi g
    JOIN kullanicilar k ON g.kullanici_id = k.id
    ORDER BY g.islem_tarihi DESC
    LIMIT 5
")->fetchAll();

// Onay Bekleyen Dersler
$bekleyen_dersler = $db->query("
    SELECT d.*, k.ad_soyad, k.kullanici_adi
    FROM ogrenci_dersleri d
    JOIN kullanicilar k ON d.ogrenci_id = k.id
    WHERE d.onay_durumu = 'bekliyor' AND d.iptal_mi = 0 AND d.durum <> 'cikarildi'
    ORDER BY d.id DESC
")->fetchAll();

// Onay Bekleyen Notlar
$bekleyen_notlar = $db->query("
    SELECT d.*, k.ad_soyad, k.kullanici_adi, kat.ders_adi AS katalog_ders_adi
    FROM ogrenci_dersleri d
    JOIN kullanicilar k ON d.ogrenci_id = k.id
    LEFT JOIN ders_katalogu kat ON kat.ders_kodu = d.ders_kodu
    WHERE d.onay_durumu = 'bekliyor' AND d.harf_notu IS NOT NULL AND d.harf_notu != '' AND d.iptal_mi = 0 AND d.durum <> 'cikarildi'
    ORDER BY d.id DESC
")->fetchAll();

// Onay Bekleyen Belgeler
$bekleyen_belgeler = $db->query("
    SELECT b.*, k.ad_soyad, k.kullanici_adi
    FROM belgeler b
    JOIN kullanicilar k ON b.ogrenci_id = k.id
    WHERE b.onay_durumu = 'bekliyor'
    ORDER BY b.id DESC
")->fetchAll();

// Kayıtlı Öğrenciler
$ogrenciler = $db->query("SELECT * FROM kullanicilar WHERE rol='ogrenci'")->fetchAll();

$ders_katalogu = $db->query('SELECT id, ders_kodu, ders_adi, kredi, akts, aktif_mi FROM ders_katalogu ORDER BY aktif_mi DESC, ders_kodu ASC')->fetchAll();
$secili_ogrenci_id = max(0, (int) ($_GET['ogrenci_id'] ?? 0));
$ogrenci_ders_sorgu = $db->prepare("
    SELECT d.*, k.ad_soyad, k.kullanici_adi
    FROM ogrenci_dersleri d
    JOIN kullanicilar k ON k.id = d.ogrenci_id
    WHERE k.rol = 'ogrenci' AND d.iptal_mi = 0 AND (? = 0 OR d.ogrenci_id = ?)
    ORDER BY k.ad_soyad ASC, d.akademik_yil_donem DESC, d.id DESC
");
$ogrenci_ders_sorgu->execute([$secili_ogrenci_id, $secili_ogrenci_id]);
$ogrenci_ders_listesi = $ogrenci_ders_sorgu->fetchAll();
$ders_durum_etiketleri = ['planlandi' => 'Planlandı', 'alindi' => 'Alındı', 'gecti' => 'Geçti', 'kaldi' => 'Kaldı', 'muaf' => 'Muaf', 'cikarildi' => 'Çıkarıldı'];

// Öğrenci mesajları: her öğrencinin son mesajı
$ogrenci_mesaj_sorgu = $db->prepare("
    SELECT
        ogrenci.id AS ogrenci_id,
        ogrenci.ad_soyad,
        ogrenci.kullanici_adi,
        son.mesaj AS son_mesaj,
        son.gonderim_tarihi
    FROM kullanicilar ogrenci
    JOIN (
        SELECT
            CASE WHEN gonderen_id = :k1 THEN alici_id ELSE gonderen_id END AS ogrenci_id,
            MAX(id) AS son_id
        FROM mesajlar
        WHERE gonderen_id = :k2 OR alici_id = :k3
        GROUP BY CASE WHEN gonderen_id = :k4 THEN alici_id ELSE gonderen_id END
    ) t ON t.ogrenci_id = ogrenci.id
    JOIN mesajlar son ON son.id = t.son_id
    WHERE ogrenci.rol = 'ogrenci'
    ORDER BY son.gonderim_tarihi DESC
");
$ogrenci_mesaj_sorgu->execute([
    'k1' => $koordinator_id,
    'k2' => $koordinator_id,
    'k3' => $koordinator_id,
    'k4' => $koordinator_id
]);
$ogrenci_mesajlari = $ogrenci_mesaj_sorgu->fetchAll();

// Koordinatörün tüm sohbet geçmişi
$sohbet_sorgu = $db->prepare("
    SELECT m.*, k.rol AS gonderen_rol, k.ad_soyad AS gonderen_ad
    FROM mesajlar m
    JOIN kullanicilar k ON k.id = m.gonderen_id
    WHERE m.gonderen_id = :gonderen_id OR m.alici_id = :alici_id
    ORDER BY m.gonderim_tarihi ASC
");
$sohbet_sorgu->execute([
    'gonderen_id' => $koordinator_id,
    'alici_id' => $koordinator_id
]);
$tum_sohbet = $sohbet_sorgu->fetchAll();

$sohbetler = [];
foreach ($tum_sohbet as $sm) {
    $diger_id = ((int) $sm['gonderen_id'] === $koordinator_id)
        ? (int) $sm['alici_id']
        : (int) $sm['gonderen_id'];
    $sohbetler[$diger_id][] = $sm;
}

$acik_yanit = isset($_GET['yanit']) ? (int) $_GET['yanit'] : 0;
$istenen_sekme = $_GET['sekme'] ?? 'ana-sayfa';
$izinli_sekmeler = ['ana-sayfa', 'ders-onaylari', 'ders-katalogu', 'not-onaylari', 'belge-onaylari', 'kararlar', 'mesajlar', 'ogrenci-yonetimi', 'sistem-ayarlari'];
if ($karar_islem_yapildi) {
    $aktif_sekme = 'kararlar';
}
$aktif_sekme = in_array($istenen_sekme, $izinli_sekmeler, true) ? $istenen_sekme : 'ana-sayfa';
if ($acik_yanit > 0) {
    $aktif_sekme = 'mesajlar';
}
if (isset($_POST['katalog_islem'])) {
    $aktif_sekme = 'ders-katalogu';
}
if (isset($_POST['ders_cikar'])) {
    $aktif_sekme = 'ogrenci-yonetimi';
}
if ($ayar_kaydedildi) {
    $aktif_sekme = 'sistem-ayarlari';
}
if ($ogrenci_form_goster || isset($_GET['ogrenci_eklendi'])) {
    $aktif_sekme = 'ogrenci-yonetimi';
}

$ayar_satirlari = $db->query("SELECT ayar_anahtari, ayar_degeri FROM sistem_ayarlari")->fetchAll();
$sistem_ayarlari = [];
foreach ($ayar_satirlari as $satir) {
    $sistem_ayarlari[$satir['ayar_anahtari']] = $satir['ayar_degeri'];
}
$yonerge_gecmisi = $db->query("
    SELECT y.*, k.ad_soyad AS olusturan_ad
    FROM yonerge_kurallari y
    LEFT JOIN kullanicilar k ON k.id = y.olusturan_id
    ORDER BY y.id DESC
")->fetchAll();
// Aktif yönergeye göre otomatik öğrenci uyarıları
$aktif_yonerge = $db->query("SELECT * FROM yonerge_kurallari WHERE aktif_mi = 1 ORDER BY id DESC LIMIT 1")->fetch();
$cap_hedef = (int) ($aktif_yonerge['cap_hedef_akts'] ?? 60);
$yandal_hedef = (int) ($aktif_yonerge['yandal_hedef_akts'] ?? 30);

$ogrenci_durum_ozeti = $db->query("
    SELECT
        k.id, k.ad_soyad, k.kullanici_adi, k.program_turu, k.aktif_mi,
        COALESCE(SUM(CASE WHEN d.durum = 'gecti' AND d.onay_durumu = 'onaylandi' AND d.iptal_mi = 0 THEN d.akts ELSE 0 END), 0) AS tamamlanan_akts,
        COALESCE(SUM(CASE WHEN d.durum = 'kaldi' AND d.iptal_mi = 0 THEN 1 ELSE 0 END), 0) AS kalinan_ders
    FROM kullanicilar k
    LEFT JOIN ogrenci_dersleri d ON d.ogrenci_id = k.id
    WHERE k.rol = 'ogrenci'
    GROUP BY k.id
    ORDER BY k.ad_soyad ASC
")->fetchAll();

$verilen_kararlar = $db->query("
    SELECT ok.*, k.ad_soyad, k.kullanici_adi, k.program_turu
    FROM ogrenci_kararlari ok
    JOIN kullanicilar k ON k.id = ok.ogrenci_id
    ORDER BY ok.karar_tarihi DESC
    LIMIT 30
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Koordinatör Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="tema.css" rel="stylesheet">
    <style>
        .sohbet-alani { max-height: 320px; overflow-y: auto; background: #f8f9fa; }
        .sohbet-balon { max-width: 80%; }
        .sohbet-ogrenci { background: #e9ecef; color: #212529; }
        .sohbet-koordinator { background: #0d6efd; color: #fff; }
        .dashboard-sidebar { min-height: calc(100vh - 56px); background: #212529; }
        .dashboard-sidebar .nav-link { color: #ced4da; border-radius: 0.4rem; }
        .dashboard-sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.08); }
        .dashboard-sidebar .nav-link.active { color: #fff; background: #0d6efd; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-dark bg-dark shadow-sm">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold" href="#">Koordinatör Paneli</a>
        <span class="navbar-text text-white">
            Hoş Geldiniz, <strong><?= e($_SESSION['ad_soyad']) ?></strong>
            <a href="cikis.php" class="btn btn-sm btn-danger ms-3">Çıkış Yap</a>
        </span>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-3 col-lg-2 px-0 dashboard-sidebar">
            <div class="p-3">
                <div class="text-white-50 small text-uppercase fw-bold mb-3">Menü</div>
                <nav class="nav nav-pills flex-column gap-1" id="panelTab" role="tablist">
                    <button class="nav-link <?= $aktif_sekme === 'ana-sayfa' ? 'active' : '' ?> text-start" id="ana-sayfa-tab" data-bs-toggle="pill" data-bs-target="#ana-sayfa" type="button" role="tab">Ana Sayfa</button>
                    <button class="nav-link <?= $aktif_sekme === 'ders-onaylari' ? 'active' : '' ?> text-start" id="ders-onaylari-tab" data-bs-toggle="pill" data-bs-target="#ders-onaylari" type="button" role="tab">Ders Onayları</button>
                    <button class="nav-link <?= $aktif_sekme === 'ders-katalogu' ? 'active' : '' ?> text-start" id="ders-katalogu-tab" data-bs-toggle="pill" data-bs-target="#ders-katalogu" type="button" role="tab" aria-controls="ders-katalogu" aria-selected="<?= $aktif_sekme === 'ders-katalogu' ? 'true' : 'false' ?>">Ders Kataloğu</button>
                    <button class="nav-link <?= $aktif_sekme === 'not-onaylari' ? 'active' : '' ?> text-start" id="not-onaylari-tab" data-bs-toggle="pill" data-bs-target="#not-onaylari" type="button" role="tab">Not Onayları</button>
                    <button class="nav-link <?= $aktif_sekme === 'belge-onaylari' ? 'active' : '' ?> text-start" id="belge-onaylari-tab" data-bs-toggle="pill" data-bs-target="#belge-onaylari" type="button" role="tab">Belge Onayları</button>
                    <button class="nav-link <?= $aktif_sekme === 'kararlar' ? 'active' : '' ?> text-start" id="kararlar-tab" data-bs-toggle="pill" data-bs-target="#kararlar" type="button" role="tab">Kararlar ve Uyarılar</button>
                    <button class="nav-link <?= $aktif_sekme === 'mesajlar' ? 'active' : '' ?> text-start" id="mesajlar-tab" data-bs-toggle="pill" data-bs-target="#mesajlar" type="button" role="tab">Mesajlar</button>
                    <button class="nav-link <?= $aktif_sekme === 'ogrenci-yonetimi' ? 'active' : '' ?> text-start" id="ogrenci-yonetimi-tab" data-bs-toggle="pill" data-bs-target="#ogrenci-yonetimi" type="button" role="tab">Öğrenci Yönetimi</button>
                    <button class="nav-link <?= $aktif_sekme === 'sistem-ayarlari' ? 'active' : '' ?> text-start" id="sistem-ayarlari-tab" data-bs-toggle="pill" data-bs-target="#sistem-ayarlari" type="button" role="tab">Sistem Ayarları</button>
                </nav>
            </div>
        </div>

        <div class="col-md-9 col-lg-10 py-4 px-4">
            <?php if ($ders_yonetim_bildirim): ?>
                <div class="alert alert-<?= e($ders_yonetim_bildirim['tur']) ?> alert-dismissible fade show" role="alert">
                    <?= e($ders_yonetim_bildirim['mesaj']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>
            <div class="tab-content" id="panelTabContent">
                <div class="tab-pane fade <?= $aktif_sekme === 'ana-sayfa' ? 'show active' : '' ?>" id="ana-sayfa" role="tabpanel">
                    <h4 class="fw-bold mb-1">Hoş geldiniz, <?= e($_SESSION['ad_soyad']) ?></h4>
                    <p class="text-muted mb-4">Koordinatör yönetim paneline genel bakış.</p>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 border-start border-warning border-4">
                                <div class="card-body">
                                    <h6 class="text-muted mb-2">Bekleyen Ders Onayı</h6>
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="display-5 fw-bold mb-0"><?= $bekleyen_ders_sayisi ?></span>
                                        <small class="text-muted">talep</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 border-start border-success border-4">
                                <div class="card-body">
                                    <h6 class="text-muted mb-2">Okunmamış Mesaj</h6>
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="display-5 fw-bold mb-0"><?= $okunmamis_mesaj_sayisi ?></span>
                                        <small class="text-muted">mesaj</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 border-start border-primary border-4">
                                <div class="card-body">
                                    <h6 class="text-muted mb-2">İncelenecek Belge</h6>
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="display-5 fw-bold mb-0"><?= $bekleyen_belge_sayisi ?></span>
                                        <small class="text-muted">belge</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-dark text-white fw-bold">Son Sistem Aktiviteleri</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Kullanıcı</th>
                                        <th>İşlem</th>
                                        <th>Kayıt</th>
                                        <th>Tarih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($son_islemler) > 0): ?>
                                        <?php foreach ($son_islemler as $si): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($si['ad_soyad']) ?></strong><br>
                                                    <small class="text-muted"><?= e($si['kullanici_adi']) ?></small>
                                                </td>
                                                <td>
                                                    <?php if ($si['islem_turu'] === 'ONAYLANDI'): ?>
                                                        <span class="badge bg-success">ONAYLANDI</span>
                                                    <?php elseif ($si['islem_turu'] === 'REDDEDILDI'): ?>
                                                        <span class="badge bg-danger">REDDEDILDI</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary"><?= e($si['islem_turu']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><code><?= e($si['tablo_adi']) ?>#<?= (int) $si['kayit_id'] ?></code></td>
                                                <td><?= e(date('d.m.Y H:i', strtotime($si['islem_tarihi']))) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="text-center py-4 text-muted">Henüz sistem işlemi bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'ders-onaylari' ? 'show active' : '' ?>" id="ders-onaylari" role="tabpanel">
                   <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-dark text-white fw-bold">Öğrenciye Gerekçeli Ders Ekle (Koordinatör Yetkisi)</div>
                        <div class="card-body">
                            <form method="POST" action="koordinator_panel.php?sekme=ders-onaylari" class="row g-2 align-items-end">
                                <?= csrf_alani() ?>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Öğrenci</label>
                                    <select name="hedef_ogrenci_id" class="form-select form-select-sm" required>
                                        <option value="">Seçiniz...</option>
                                        <?php foreach ($ogrenci_durum_ozeti as $ogr): ?>
                                            <option value="<?= (int) $ogr['id'] ?>"><?= e($ogr['ad_soyad']) ?> (<?= e($ogr['kullanici_adi']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Katalog Dersi</label>
                                    <select name="katalog_ders_id" class="form-select form-select-sm" required>
                                        <option value="">Seçiniz...</option>
                                        <?php
                                            $aktif_katalog = $db->query("SELECT id, ders_kodu, ders_adi, akts FROM ders_katalogu WHERE aktif_mi = 1 ORDER BY ders_kodu ASC")->fetchAll();
                                            foreach ($aktif_katalog as $ak):
                                        ?>
                                            <option value="<?= (int) $ak['id'] ?>"><?= e($ak['ders_kodu']) ?> - <?= e($ak['ders_adi']) ?> (<?= e($ak['akts']) ?> AKTS)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-bold">Dönem</label>
                                    <input type="text" name="akademik_yil_donem" class="form-control form-control-sm" value="2025-2026 Bahar" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Ekleme Gerekçesi</label>
                                    <input type="text" name="ekleme_gerekcesi" class="form-control form-control-sm" placeholder="Örn: Protokol intibak dersi..." required>
                                </div>
                                <div class="col-md-1">
                                    <button type="submit" name="koordinator_ders_ekle" value="1" class="btn btn-sm btn-primary w-100 fw-bold">Ekle</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <div class="card shadow-sm border-0">
                        <div class="card-header bg-warning fw-bold text-dark">Onay Bekleyen Ders Talepleri</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Öğrenci</th>
                                        <th>Dönem</th>
                                        <th>Ders</th>
                                        <th>Kredi/AKTS</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($bekleyen_dersler) > 0): ?>
                                        <?php foreach ($bekleyen_dersler as $d): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($d['ad_soyad']) ?></strong><br>
                                                    <small class="text-muted"><?= e($d['kullanici_adi']) ?></small>
                                                </td>
                                                <td><?= e($d['akademik_yil_donem']) ?></td>
                                                <td><strong><?= e($d['ders_kodu']) ?></strong> - <?= e($d['ders_adi']) ?></td>
                                                <td><?= e($d['kredi']) ?> / <?= e($d['akts']) ?></td>
                                                <td>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrf_alani() ?>
                                                        <input type="hidden" name="kayit_id" value="<?= (int) $d['id'] ?>">
                                                        <button type="submit" name="islem_turu" value="onayla" formnovalidate class="btn btn-sm btn-success fw-bold">Onayla</button>
                                                        <input type="text" name="ret_gerekcesi" class="form-control form-control-sm d-inline-block me-1" style="width: 160px;" placeholder="Ret gerekçesi..." required>
                                                        <button type="submit" name="islem_turu" value="reddet" class="btn btn-sm btn-danger fw-bold">Reddet</button>
                                                    </form>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#dersCikarModal"
                                                            data-ders-id="<?= (int) $d['id'] ?>" data-ders-bilgi="<?= e($d['ad_soyad'] . ' / ' . $d['ders_kodu']) ?>">Dersi Çıkar</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Onay bekleyen ders talebi bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'ders-katalogu' ? 'show active' : '' ?>" id="ders-katalogu" role="tabpanel" aria-labelledby="ders-katalogu-tab">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-primary text-white fw-bold">Ders Kataloğu — Yeni Ders</div>
                        <div class="card-body">
                            <form method="POST" action="koordinator_panel.php?sekme=ders-katalogu">
                                <?= csrf_alani() ?>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label for="katalog_ders_kodu" class="form-label">Ders Kodu</label>
                                        <input type="text" class="form-control" id="katalog_ders_kodu" name="ders_kodu" maxlength="20" required>
                                    </div>
                                    <div class="col-md-5">
                                        <label for="katalog_ders_adi" class="form-label">Ders Adı</label>
                                        <input type="text" class="form-control" id="katalog_ders_adi" name="ders_adi" maxlength="255" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label for="katalog_kredi" class="form-label">Kredi</label>
                                        <input type="number" class="form-control" id="katalog_kredi" name="kredi" min="0" max="99.99" step="0.01" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label for="katalog_akts" class="form-label">AKTS</label>
                                        <input type="number" class="form-control" id="katalog_akts" name="akts" min="0" max="99.99" step="0.01" required>
                                    </div>
                                </div>
                                <button type="submit" name="katalog_islem" value="ekle" class="btn btn-primary mt-3">Ders Ekle</button>
                            </form>
                        </div>
                    </div>
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white fw-bold">Katalog Dersleri</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light"><tr><th>Ders Kodu</th><th>Ders Adı</th><th>Kredi / AKTS</th><th>Durum</th><th>İşlem</th></tr></thead>
                                <tbody>
                                    <?php foreach ($ders_katalogu as $kat): ?>
                                        <tr>
                                            <td><?= e($kat['ders_kodu']) ?></td>
                                            <td><?= e($kat['ders_adi']) ?></td>
                                            <td><?= e((string) $kat['kredi']) ?> / <?= e((string) $kat['akts']) ?></td>
                                            <td><span class="badge <?= $kat['aktif_mi'] ? 'bg-success' : 'bg-secondary' ?>"><?= $kat['aktif_mi'] ? 'Aktif' : 'Pasif' ?></span></td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#katalogDuzenleModal"
                                                        data-katalog-id="<?= (int) $kat['id'] ?>" data-ders-kodu="<?= e($kat['ders_kodu']) ?>"
                                                        data-ders-adi="<?= e($kat['ders_adi']) ?>"
                                                        data-kredi="<?= e((string) $kat['kredi']) ?>" data-akts="<?= e((string) $kat['akts']) ?>">Güncelle</button>
                                                <?php if ($kat['aktif_mi']): ?>
                                                    <form method="POST" action="koordinator_panel.php?sekme=ders-katalogu" class="d-inline">
                                                        <?= csrf_alani() ?>
                                                        <input type="hidden" name="katalog_id" value="<?= (int) $kat['id'] ?>">
                                                        <button type="submit" name="katalog_islem" value="pasife_al" class="btn btn-sm btn-outline-danger">Pasife Al</button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="POST" action="koordinator_panel.php?sekme=ders-katalogu" class="d-inline">
                                                        <?= csrf_alani() ?>
                                                        <input type="hidden" name="katalog_id" value="<?= (int) $kat['id'] ?>">
                                                        <button type="submit" name="katalog_islem" value="aktife_al" class="btn btn-sm btn-outline-success">Aktife Al</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$ders_katalogu): ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Katalogda henüz ders bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer text-muted small">Pasif dersler yeni ders taleplerinde seçilemez. Mevcut öğrenci ders kayıtları korunur.</div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'not-onaylari' ? 'show active' : '' ?>" id="not-onaylari" role="tabpanel">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-success text-white fw-bold">Onay Bekleyen Not Girişleri</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Öğrenci</th>
                                        <th>Dönem</th>
                                        <th>Ders</th>
                                        <th>Girilen Not</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($bekleyen_notlar) > 0): ?>
                                        <?php foreach ($bekleyen_notlar as $n): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($n['ad_soyad']) ?></strong><br>
                                                    <small class="text-muted"><?= e($n['kullanici_adi']) ?></small>
                                                </td>
                                                <td><?= e($n['akademik_yil_donem']) ?></td>
                                                <td><strong><?= e($n['ders_kodu']) ?></strong> - <?= e($n['katalog_ders_adi'] ?: $n['ders_adi']) ?></td>
                                                <td><span class="badge bg-dark fs-6"><?= e($n['harf_notu']) ?></span></td>
                                                <td>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrf_alani() ?>
                                                        <input type="hidden" name="not_kayit_id" value="<?= (int) $n['id'] ?>">
                                                        <button type="submit" name="not_islem_turu" value="onayla" formnovalidate class="btn btn-sm btn-success fw-bold">Onayla</button>
                                                        <input type="text" name="ret_gerekcesi" class="form-control form-control-sm d-inline-block me-1" style="width: 160px;" placeholder="Ret gerekçesi..." required>
                                                        <button type="submit" name="not_islem_turu" value="reddet" class="btn btn-sm btn-danger fw-bold">Reddet</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Onay bekleyen not girişi bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'belge-onaylari' ? 'show active' : '' ?>" id="belge-onaylari" role="tabpanel">
                <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-dark text-white fw-bold">Öğrenciden Ek Belge Talep Et</div>
                        <div class="card-body">
                            <form method="POST" action="koordinator_panel.php?sekme=belge-onaylari" class="row g-2 align-items-end mb-3">
                                <?= csrf_alani() ?>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Öğrenci</label>
                                    <select name="talep_ogrenci_id" class="form-select form-select-sm" required>
                                        <option value="">Seçiniz...</option>
                                        <?php foreach ($ogrenci_durum_ozeti as $ogr): ?>
                                            <option value="<?= (int) $ogr['id'] ?>"><?= e($ogr['ad_soyad']) ?> (<?= e($ogr['kullanici_adi']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">İstenen Belge Türü</label>
                                    <input type="text" name="talep_belge_turu" class="form-control form-control-sm" placeholder="Örn: Dönem Sonu Transkript" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Açıklama / Talep Nedeni</label>
                                    <input type="text" name="talep_aciklama" class="form-control form-control-sm" placeholder="Örn: İntibak kontrolü için güncel imzalı transkript..." required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" name="ek_belge_talep_et" value="1" class="btn btn-sm btn-primary w-100 fw-bold">Talep Gönder</button>
                                </div>
                            </form>

                            <?php
                                $ek_talepler = $db->query("
                                    SELECT t.*, k.ad_soyad, k.kullanici_adi
                                    FROM ek_belge_talepleri t
                                    JOIN kullanicilar k ON k.id = t.ogrenci_id
                                    ORDER BY t.talep_tarihi DESC
                                    LIMIT 15
                                ")->fetchAll();
                            ?>
                            <?php if (count($ek_talepler) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Tarih</th>
                                                <th>Öğrenci</th>
                                                <th>İstenen Belge</th>
                                                <th>Açıklama</th>
                                                <th>Durum</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($ek_talepler as $et): ?>
                                                <tr>
                                                    <td><?= e(date('d.m.Y H:i', strtotime($et['talep_tarihi']))) ?></td>
                                                    <td><strong><?= e($et['ad_soyad']) ?></strong> <small class="text-muted">(<?= e($et['kullanici_adi']) ?>)</small></td>
                                                    <td><?= e($et['belge_turu']) ?></td>
                                                    <td><?= e($et['aciklama']) ?></td>
                                                    <td>
                                                        <?php if ($et['durum'] === 'yuklendi'): ?>
                                                            <span class="badge bg-success">Yüklendi</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning text-dark">Bekliyor</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>  
                <div class="card shadow-sm border-0">
                        <div class="card-header bg-primary text-white fw-bold">Onay Bekleyen Belge Talepleri</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Öğrenci</th>
                                        <th>Belge Türü</th>
                                        <th>Tarih</th>
                                        <th>Dosya</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($bekleyen_belgeler) > 0): ?>
                                        <?php foreach ($bekleyen_belgeler as $b): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($b['ad_soyad']) ?></strong><br>
                                                    <small class="text-muted"><?= e($b['kullanici_adi']) ?></small>
                                                </td>
                                                <td><?= e($b['belge_turu']) ?></td>
                                                <td><?= e(date('d.m.Y H:i', strtotime($b['yuklenme_tarihi']))) ?></td>
                                                <td>
                                                <a href="belge_indir.php?id=<?= (int) $b['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary">Görüntüle</a>
                                                </td>
                                                <td>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrf_alani() ?>
                                                        <input type="hidden" name="belge_id" value="<?= (int) $b['id'] ?>">
                                                        <button type="submit" name="belge_islem_turu" value="onayla" formnovalidate class="btn btn-sm btn-success fw-bold">Onayla</button>
                                                        <input type="text" name="ret_gerekcesi" class="form-control form-control-sm d-inline-block me-1" style="width: 160px;" placeholder="Ret gerekçesi..." required>
                                                        <button type="submit" name="belge_islem_turu" value="reddet" class="btn btn-sm btn-danger fw-bold">Reddet</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Onay bekleyen belge bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
<div class="tab-pane fade <?= $aktif_sekme === 'kararlar' ? 'show active' : '' ?>" id="kararlar" role="tabpanel">
                    <?php if ($karar_mesaj): ?>
                        <div class="alert alert-<?= e($karar_mesaj_tur) ?> alert-dismissible fade show" role="alert">
                            <?= e($karar_mesaj) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                        </div>
                    <?php endif; ?>

                    <div class="alert alert-info border-info shadow-sm">
                        <strong>Karar İlkesi:</strong> Sistem yürürlükteki yönergeye (<strong><?= e($aktif_yonerge['versiyon_kodu'] ?? 'v1.0') ?></strong> — ÇAP: <?= $cap_hedef ?> AKTS, Yandal: <?= $yandal_hedef ?> AKTS) göre otomatik uyarı üretir; nihai <strong>Mezuniyet / Sertifika / Kayıt Silme</strong> kararını gerekçesiyle koordinatör verir.
                    </div>

                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-dark text-white fw-bold">Öğrenci Durumları ve Sistem Uyarıları</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Öğrenci</th>
                                        <th>Program</th>
                                        <th>Tamamlanan / Hedef AKTS</th>
                                        <th>Kalan Ders</th>
                                        <th>Sistem Uyarısı</th>
                                        <th>Karar Ver</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ogrenci_durum_ozeti as $oz): ?>
                                        <?php
                                            $hedef = ($oz['program_turu'] === 'cap') ? $cap_hedef : $yandal_hedef;
                                            $uyari_metin = 'Normal süreç devam ediyor';
                                            $uyari_renk = 'bg-secondary';
                                            if (!$oz['aktif_mi']) {
                                                $uyari_metin = 'Kayıt Pasif / Silinmiş';
                                                $uyari_renk = 'bg-dark';
                                            } elseif ((float)$oz['tamamlanan_akts'] >= $hedef) {
                                                $uyari_metin = ($oz['program_turu'] === 'cap') ? 'Mezuniyet Koşulu Sağlandı' : 'Sertifika Koşulu Sağlandı';
                                                $uyari_renk = 'bg-success';
                                            } elseif ((int)$oz['kalinan_ders'] >= 2) {
                                                $uyari_metin = 'Riskli: 2+ Başarısız Ders (Kayıt Silme Değerlendirmesi)';
                                                $uyari_renk = 'bg-danger';
                                            } elseif ((int)$oz['kalinan_ders'] === 1) {
                                                $uyari_metin = 'Dikkat: 1 Başarısız Ders';
                                                $uyari_renk = 'bg-warning text-dark';
                                            }
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?= e($oz['ad_soyad']) ?></strong><br>
                                                <small class="text-muted"><?= e($oz['kullanici_adi']) ?></small>
                                            </td>
                                            <td><span class="badge bg-info text-dark"><?= e(mb_strtoupper((string)$oz['program_turu'], 'UTF-8')) ?></span></td>
                                            <td><strong><?= e($oz['tamamlanan_akts']) ?></strong> / <?= $hedef ?> AKTS</td>
                                            <td><?= (int) $oz['kalinan_ders'] ?></td>
                                            <td><span class="badge <?= $uyari_renk ?>"><?= e($uyari_metin) ?></span></td>
                                            <td>
                                                <form method="POST" action="koordinator_panel.php?sekme=kararlar" class="d-flex gap-1 align-items-center">
                                                    <?= csrf_alani() ?>
                                                    <input type="hidden" name="karar_ogrenci_id" value="<?= (int) $oz['id'] ?>">
                                                    <input type="hidden" name="sistem_uyarisi" value="<?= e($uyari_metin) ?>">
                                                    <select name="karar_turu" class="form-select form-select-sm" style="width: 130px;" required>
                                                        <option value="">Karar...</option>
                                                        <option value="mezuniyet">Mezuniyet</option>
                                                        <option value="sertifika">Sertifika</option>
                                                        <option value="uyari">Akademik Uyarı</option>
                                                        <option value="kayit_silme">Kayıt Silme</option>
                                                    </select>
                                                    <input type="text" name="karar_gerekce" class="form-control form-control-sm" style="width: 170px;" placeholder="Gerekçe..." required>
                                                    <button type="submit" name="karar_kaydet" value="1" class="btn btn-sm btn-primary fw-bold">Onayla</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-secondary text-white fw-bold">Verilen Resmi Kararlar Arşivi</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Tarih</th>
                                        <th>Öğrenci</th>
                                        <th>Karar</th>
                                        <th>Yönerge</th>
                                        <th>Gerekçe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($verilen_kararlar) > 0): ?>
                                        <?php foreach ($verilen_kararlar as $vk): ?>
                                            <tr>
                                                <td><?= e(date('d.m.Y H:i', strtotime($vk['karar_tarihi']))) ?></td>
                                                <td><strong><?= e($vk['ad_soyad']) ?></strong> <small class="text-muted">(<?= e($vk['kullanici_adi']) ?>)</small></td>
                                                <td><span class="badge bg-dark"><?= e(mb_strtoupper((string)$vk['karar_turu'], 'UTF-8')) ?></span></td>
                                                <td><code><?= e($vk['yonerge_versiyon'] ?? '-') ?></code></td>
                                                <td><?= e($vk['gerekce']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Henüz kaydedilmiş bir karar bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="tab-pane fade <?= $aktif_sekme === 'mesajlar' ? 'show active' : '' ?>" id="mesajlar" role="tabpanel">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-info text-white fw-bold">Öğrenci Mesajları</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Öğrenci Adı</th>
                                        <th>Son Mesaj</th>
                                        <th>Tarih</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($ogrenci_mesajlari) > 0): ?>
                                        <?php foreach ($ogrenci_mesajlari as $om): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($om['ad_soyad']) ?></strong><br>
                                                    <small class="text-muted"><?= e($om['kullanici_adi']) ?></small>
                                                </td>
                                                <td><?= e(mb_strimwidth($om['son_mesaj'], 0, 80, '...')) ?></td>
                                                <td><?= e(date('d.m.Y H:i', strtotime($om['gonderim_tarihi']))) ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-primary fw-bold"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#yanitModal<?= (int) $om['ogrenci_id'] ?>"
                                                            onclick="mesajlariOkunduIsaretle(<?= (int) $om['ogrenci_id'] ?>)">
                                                        Yanıtla
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="text-center py-4 text-muted">Henüz öğrenci mesajı bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'ogrenci-yonetimi' ? 'show active' : '' ?>" id="ogrenci-yonetimi" role="tabpanel">
                    <?php if ($ogrenci_mesaj): ?>
                        <div class="alert alert-<?= e($ogrenci_mesaj_tur) ?> alert-dismissible fade show mb-4" role="alert">
                            <?= e($ogrenci_mesaj) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                        </div>
                    <?php endif; ?>

                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-info text-white fw-bold">Yeni Öğrenci Tanımla</div>
                        <div class="card-body">
                            <form method="POST" action="koordinator_panel.php">
                                <?= csrf_alani() ?>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label for="yeni_ad_soyad" class="form-label">Ad Soyad</label>
                                        <input type="text" class="form-control" name="ad_soyad" id="yeni_ad_soyad" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="yeni_kullanici_adi" class="form-label">Öğrenci Numarası</label>
                                        <input type="text" class="form-control" name="kullanici_adi" id="yeni_kullanici_adi" required>
                                        <div class="form-text">Sisteme giriş kullanıcı adı olarak kullanılır.</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="yeni_gecici_sifre" class="form-label">Geçici Şifre</label>
                                        <input type="text" class="form-control" name="gecici_sifre" id="yeni_gecici_sifre" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="yeni_program_turu" class="form-label">Program Tipi</label>
                                        <select class="form-select" name="program_turu" id="yeni_program_turu" required>
                                            <option value="">— Seçiniz —</option>
                                            <option value="cap">ÇAP</option>
                                            <option value="yandal">Yandal</option>
                                        </select>
                                    </div>
                                </div>
                                <button type="submit" name="ogrenci_ekle" value="1" class="btn btn-primary fw-bold mt-3">Öğrenciyi Kaydet</button>
                            </form>
                        </div>
                    </div>
<div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-success text-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Toplu Öğrenci Aktarımı (CSV)</span>
                            <button type="button" class="btn btn-sm btn-light text-success fw-semibold" onclick="ornekCsvIndir()">
                                Örnek Şablon İndir (.csv)
                            </button>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="koordinator_panel.php?sekme=ogrenci-yonetimi" enctype="multipart/form-data">
                                <?= csrf_alani() ?>
                                <label for="csv_dosya" class="form-label fw-semibold">CSV Dosyası Seçin</label>
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-8">
                                        <input type="file" class="form-control" name="csv_dosya" id="csv_dosya" accept=".csv" required>
                                    </div>
                                    <div class="col-md-4">
                                        <button type="submit" name="csv_ogrenci_yukle" value="1" class="btn btn-success fw-bold w-100">CSV Yükle ve Aktar</button>
                                    </div>
                                </div>
                                <div class="mt-3 p-2 bg-light border rounded small text-muted d-flex flex-wrap align-items-center gap-2">
                                    <strong class="text-dark">Sütun Sırası:</strong>
                                    <span class="badge bg-secondary">1. Ad Soyad</span>
                                    <span class="badge bg-secondary">2. Öğrenci No</span>
                                    <span class="badge bg-secondary">3. Geçici Şifre</span>
                                    <span class="badge bg-secondary">4. Program (cap / yandal)</span>
                                </div>
             </form>
         </div>
     </div>
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-dark text-white fw-bold">Sisteme Kayıtlı Öğrenciler</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Ad Soyad</th>
                                        <th>Öğrenci Numarası</th>
                                        <th>Program Tipi</th>
                                        <th>Kayıt Tarihi</th>
                                        <th>Durum</th>
                                        <th>Form</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($ogrenciler) > 0): ?>
                                        <?php foreach ($ogrenciler as $o): ?>
                                            <tr>
                                                <td><strong><?= e($o['ad_soyad']) ?></strong></td>
                                                <td><?= e($o['kullanici_adi']) ?></td>
                                                <td><span class="badge bg-info text-dark"><?= e(mb_strtoupper((string)($o['program_turu'] ?? '-'), 'UTF-8')) ?></span></td>
                                                <td><?= e(date('d.m.Y H:i', strtotime($o['kayit_tarihi']))) ?></td>
                                                <td>
                                                    <?php if ($o['aktif_mi']): ?>
                                                        <span class="badge bg-success">Aktif</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Pasif</span>
                                                    <?php endif; ?>
                                                </td>
    <td><a href="form_yazdir.php?ogrenci_id=<?= (int) $o['id'] ?>" target="_blank" class="btn btn-sm btn-outline-dark">FORM01</a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted">Sisteme kayıtlı öğrenci bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0 mt-4">
                        <div class="card-header bg-warning text-dark fw-bold">Öğrenci Ders Listesi</div>
                        <div class="card-body">
                            <form method="GET" action="koordinator_panel.php" class="row g-2 align-items-end mb-3">
                                <input type="hidden" name="sekme" value="ogrenci-yonetimi">
                                <div class="col-md-8">
                                    <label for="ogrenci_id" class="form-label">Öğrenci</label>
                                    <select class="form-select" name="ogrenci_id" id="ogrenci_id">
                                        <option value="0">Tüm öğrenciler</option>
                                        <?php foreach ($ogrenciler as $o): ?>
                                            <option value="<?= (int) $o['id'] ?>" <?= $secili_ogrenci_id === (int) $o['id'] ? 'selected' : '' ?>>
                                                <?= e($o['ad_soyad'] . ' (' . $o['kullanici_adi'] . ')') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-dark w-100">Listele</button>
                                </div>
                            </form>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Öğrenci</th>
                                            <th>Dönem</th>
                                            <th>Ders</th>
                                            <th>Durum</th>
                                            <th>Onay</th>
                                            <th>İşlem</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (count($ogrenci_ders_listesi) > 0): ?>
                                            <?php foreach ($ogrenci_ders_listesi as $od): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= e($od['ad_soyad']) ?></strong><br>
                                                        <small class="text-muted"><?= e($od['kullanici_adi']) ?></small>
                                                    </td>
                                                    <td><?= e($od['akademik_yil_donem'] ?: ($od['alinan_donem'] ?? '-')) ?></td>
                                                    <td><strong><?= e($od['ders_kodu']) ?></strong> - <?= e($od['ders_adi']) ?></td>
                                                    <td><span class="badge bg-secondary"><?= e($ders_durum_etiketleri[$od['durum']] ?? $od['durum']) ?></span></td>
                                                    <td><?= e($od['onay_durumu']) ?></td>
                                                    <td>
                                                        <?php if ($od['durum'] !== 'cikarildi'): ?>
                                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                                    data-bs-toggle="modal" data-bs-target="#dersCikarModal"
                                                                    data-ders-id="<?= (int) $od['id'] ?>"
                                                                    data-ders-bilgi="<?= e($od['ad_soyad'] . ' / ' . $od['ders_kodu'] . ' - ' . $od['ders_adi']) ?>">
                                                                Dersi Çıkar
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-muted small">Çıkarılmış</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="6" class="text-center py-4 text-muted">Gösterilecek ders kaydı yok.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-muted small mb-0 mt-3">Çıkarma işlemi kaydı silmez; durum <code>cikarildi</code> olur ve gerekçe işlem geçmişine yazılır.</p>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?= $aktif_sekme === 'sistem-ayarlari' ? 'show active' : '' ?>" id="sistem-ayarlari" role="tabpanel">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-secondary text-white fw-bold">Yönerge Kuralları — Yeni Versiyon Yayınla</div>
                        <div class="card-body">
                            <?php if ($ayar_mesaj): ?>
                                <div class="alert alert-<?= e($ayar_mesaj_tur) ?> alert-dismissible fade show" role="alert">
                                    <?= e($ayar_mesaj) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                                </div>
                            <?php endif; ?>
                            <form method="POST" action="koordinator_panel.php?sekme=sistem-ayarlari">
                                <?= csrf_alani() ?>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label for="versiyon_kodu" class="form-label">Versiyon Kodu</label>
                                        <input type="text" class="form-control" name="versiyon_kodu" id="versiyon_kodu" placeholder="Örn: v1.1" maxlength="20" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="cap_min_gano" class="form-label">ÇAP Minimum GANO</label>
                                        <input type="number" step="0.01" min="0" max="4" class="form-control" name="cap_min_gano" id="cap_min_gano"
                                               value="<?= e((string) ($sistem_ayarlari['cap_min_gano'] ?? '3.00')) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="yandal_min_gano" class="form-label">Yandal Minimum GANO</label>
                                        <input type="number" step="0.01" min="0" max="4" class="form-control" name="yandal_min_gano" id="yandal_min_gano"
                                               value="<?= e((string) ($sistem_ayarlari['yandal_min_gano'] ?? '2.50')) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="max_belge_boyutu_mb" class="form-label">Maks. Belge Boyutu (MB)</label>
                                        <input type="number" step="1" min="1" class="form-control" name="max_belge_boyutu_mb" id="max_belge_boyutu_mb"
                                               value="<?= e((string) ($sistem_ayarlari['max_belge_boyutu_mb'] ?? '5')) ?>" required>
                                    </div>
                                    <div class="col-12">
                                        <label for="aciklama" class="form-label">Değişiklik Açıklaması / Senato Kararı</label>
                                        <input type="text" class="form-control" name="aciklama" id="aciklama" maxlength="255" placeholder="Örn: 2026-2027 Güz dönemi yönerge güncellemesi">
                                    </div>
                                </div>
                                <button type="submit" name="ayarlari_kaydet" value="1" class="btn btn-primary fw-bold mt-3">Yeni Versiyonu Yürürlüğe Al</button>
                            </form>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-dark text-white fw-bold">Yönerge Versiyon Geçmişi</div>
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Versiyon</th>
                                        <th>ÇAP GANO</th>
                                        <th>Yandal GANO</th>
                                        <th>Maks. Belge</th>
                                        <th>Açıklama</th>
                                        <th>Yürürlük Tarihi</th>
                                        <th>Durum</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($yonerge_gecmisi as $yg): ?>
                                        <tr>
                                            <td><strong><?= e($yg['versiyon_kodu']) ?></strong></td>
                                            <td><?= e($yg['cap_min_gano']) ?></td>
                                            <td><?= e($yg['yandal_min_gano']) ?></td>
                                            <td><?= e($yg['max_belge_boyutu_mb']) ?> MB</td>
                                            <td><?= e($yg['aciklama'] ?? '-') ?></td>
                                            <td><?= e(date('d.m.Y H:i', strtotime($yg['yururluk_tarihi']))) ?></td>
                                            <td>
                                                <?php if ($yg['aktif_mi']): ?>
                                                    <span class="badge bg-success">Yürürlükte</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Arşiv</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php foreach ($ogrenci_mesajlari as $om): ?>
    <?php $oid = (int) $om['ogrenci_id']; ?>
    <div class="modal fade" id="yanitModal<?= $oid ?>" tabindex="-1" aria-labelledby="yanitModalLabel<?= $oid ?>" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="yanitModalLabel<?= $oid ?>">
                        <?= e($om['ad_soyad']) ?> ile sohbet
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="sohbet-alani border rounded p-3 mb-3">
                        <?php if (!empty($sohbetler[$oid])): ?>
                            <?php foreach ($sohbetler[$oid] as $sm): ?>
                                <?php $koordinator_mesaji = ($sm['gonderen_rol'] === 'koordinator'); ?>
                                <div class="d-flex mb-2 <?= $koordinator_mesaji ? 'justify-content-end' : 'justify-content-start' ?>">
                                    <div class="sohbet-balon rounded-3 px-3 py-2 <?= $koordinator_mesaji ? 'sohbet-koordinator' : 'sohbet-ogrenci' ?>">
                                        <div class="small fw-bold mb-1">
                                            <?= e($koordinator_mesaji ? 'Siz' : $om['ad_soyad']) ?>
                                        </div>
                                        <div><?= nl2br(e($sm['mesaj'])) ?></div>
                                        <div class="small opacity-75 mt-1">
                                            <?= e(date('d.m.Y H:i', strtotime($sm['gonderim_tarihi']))) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center mb-0">Bu öğrenciyle henüz mesaj yok.</p>
                        <?php endif; ?>
                    </div>
                    <form method="POST" action="">
                        <?= csrf_alani() ?>
                        <input type="hidden" name="alici_id" value="<?= $oid ?>">
                        <div class="mb-2">
                            <label for="mesaj_metni_<?= $oid ?>" class="form-label">Yanıtınız</label>
                            <textarea class="form-control" name="mesaj_metni" id="mesaj_metni_<?= $oid ?>" rows="3" required placeholder="Cevabınızı yazın..."></textarea>
                        </div>
                        <div class="d-grid">
                            <button type="submit" name="mesaj_gonder" value="1" class="btn btn-info text-white">Gönder</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<div class="modal fade" id="katalogDuzenleModal" tabindex="-1" aria-labelledby="katalogDuzenleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="koordinator_panel.php?sekme=ders-katalogu">
                <?= csrf_alani() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="katalogDuzenleModalLabel">Ders Güncelle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="katalog_id" id="duzenle_katalog_id" value="">
                    <div class="mb-3">
                        <label for="duzenle_ders_kodu" class="form-label">Ders Kodu</label>
                        <input type="text" class="form-control" id="duzenle_ders_kodu" name="ders_kodu" maxlength="20" required>
                    </div>
                    <div class="mb-3">
                        <label for="duzenle_ders_adi" class="form-label">Ders Adı</label>
                        <input type="text" class="form-control" id="duzenle_ders_adi" name="ders_adi" maxlength="255" required>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="duzenle_kredi" class="form-label">Kredi</label>
                            <input type="number" class="form-control" id="duzenle_kredi" name="kredi" min="0" max="99.99" step="0.01" required>
                        </div>
                        <div class="col-md-6">
                            <label for="duzenle_akts" class="form-label">AKTS</label>
                            <input type="number" class="form-control" id="duzenle_akts" name="akts" min="0" max="99.99" step="0.01" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" name="katalog_islem" value="guncelle" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="dersCikarModal" tabindex="-1" aria-labelledby="dersCikarModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="koordinator_panel.php?sekme=ogrenci-yonetimi">
                <?= csrf_alani() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="dersCikarModalLabel">Dersi Çıkar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Kayıt silinmez; durum <strong>Çıkarıldı</strong> olarak güncellenir.</p>
                    <p class="fw-bold" id="cikar_ders_bilgi"></p>
                    <input type="hidden" name="cikar_ders_id" id="cikar_ders_id" value="">
                    <div class="mb-3">
                        <label for="cikarma_gerekcesi" class="form-label">Çıkarma Gerekçesi</label>
                        <textarea class="form-control" name="cikarma_gerekcesi" id="cikarma_gerekcesi" rows="4" maxlength="2000" required placeholder="Gerekçeyi yazın..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" name="ders_cikar" value="1" class="btn btn-danger">Çıkarmayı Onayla</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function mesajlariOkunduIsaretle(ogrenciId) {
        fetch('koordinator_panel.php?mesaj_oku_id=' + ogrenciId)
            .catch(function (hata) {
                console.error('Mesajlar okundu işaretlenirken hata oluştu:', hata);
            });
    }

    document.querySelectorAll('.modal').forEach(function (modalEl) {
        modalEl.addEventListener('shown.bs.modal', function () {
            const alan = modalEl.querySelector('.sohbet-alani');
            if (alan) {
                alan.scrollTop = alan.scrollHeight;
            }
        });
    });
    <?php if ($acik_yanit > 0): ?>
    const acikModal = document.getElementById('yanitModal<?= $acik_yanit ?>');
    if (acikModal) {
        new bootstrap.Modal(acikModal).show();
    }
    <?php endif; ?>

    const katalogDuzenleModal = document.getElementById('katalogDuzenleModal');
    if (katalogDuzenleModal) {
        katalogDuzenleModal.addEventListener('show.bs.modal', function (event) {
            const dugme = event.relatedTarget;
            if (!dugme) return;
            document.getElementById('duzenle_katalog_id').value = dugme.getAttribute('data-katalog-id') || '';
            document.getElementById('duzenle_ders_kodu').value = dugme.getAttribute('data-ders-kodu') || '';
            document.getElementById('duzenle_ders_adi').value = dugme.getAttribute('data-ders-adi') || '';
            document.getElementById('duzenle_kredi').value = dugme.getAttribute('data-kredi') || '';
            document.getElementById('duzenle_akts').value = dugme.getAttribute('data-akts') || '';
        });
    }

    const dersCikarModal = document.getElementById('dersCikarModal');
    if (dersCikarModal) {
        dersCikarModal.addEventListener('show.bs.modal', function (event) {
            const dugme = event.relatedTarget;
            if (!dugme) return;
            document.getElementById('cikar_ders_id').value = dugme.getAttribute('data-ders-id') || '';
            document.getElementById('cikar_ders_bilgi').textContent = dugme.getAttribute('data-ders-bilgi') || '';
            document.getElementById('cikarma_gerekcesi').value = '';
        });
    }
    function ornekCsvIndir() {
        const icerik = "\uFEFFad_soyad;ogrenci_no;gecici_sifre;program_turu\nAhmet Yılmaz;2026123456;Sifre123!;cap\nAyşe Demir;2026654321;Sifre123!;yandal\n";
        const blob = new Blob([icerik], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'ornek_ogrenci_listesi.csv';
        link.click();
    }
</script>
</body>
</html>