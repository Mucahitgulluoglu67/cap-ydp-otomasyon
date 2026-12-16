<?php
require_once 'guvenlik.php';
require_once 'baglanti.php';

if (!isset($_SESSION['initiated'])) {
    session_regenerate_id(true);
    $_SESSION['initiated'] = true;
}

$hata_mesaji = "";
$ip_adresi = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    $kullanici_adi = trim($_POST['kullanici_adi'] ?? '');
    $sifre = trim($_POST['sifre'] ?? '');

    if (empty($kullanici_adi) || empty($sifre)) {
        $hata_mesaji = "Lütfen tüm alanları doldurun.";
    } else {
        // Son 15 dakikadaki hatalı giriş sayısını kontrol et (5 deneme sınırı)
        $kilit_sorgu = $db->prepare("
            SELECT COUNT(*) FROM giris_denemeleri
            WHERE (kullanici_adi = :kadi OR ip_adresi = :ip)
              AND deneme_zamani > (NOW() - INTERVAL 15 MINUTE)
        ");
        $kilit_sorgu->execute(['kadi' => $kullanici_adi, 'ip' => $ip_adresi]);
        $hatali_sayisi = (int)$kilit_sorgu->fetchColumn();

        if ($hatali_sayisi >= 5) {
            $hata_mesaji = "Çok fazla hatalı giriş denemesi yaptınız. Lütfen 15 dakika sonra tekrar deneyin.";
        } else {
            $sorgu = $db->prepare("SELECT * FROM kullanicilar WHERE kullanici_adi = :kullanici_adi AND aktif_mi = 1 LIMIT 1");
            $sorgu->execute(['kullanici_adi' => $kullanici_adi]);
            $kullanici = $sorgu->fetch();

            $sifre_dogru = false;
            if ($kullanici) {
                if (password_verify($sifre, $kullanici['sifre'])) {
                    $sifre_dogru = true;
                } elseif (hash_equals((string)$kullanici['sifre'], $sifre)) {
                    // Eski düz metin şifreyle giriş yapılırsa otomatik güvenli hash'e yükselt
                    $sifre_dogru = true;
                    $yeni_hash = password_hash($sifre, PASSWORD_DEFAULT);
                    $guncelle = $db->prepare("UPDATE kullanicilar SET sifre = :sifre WHERE id = :id");
                    $guncelle->execute(['sifre' => $yeni_hash, 'id' => $kullanici['id']]);
                }
            }

            if ($sifre_dogru) {
                // Başarılı girişte bu kullanıcıya ait eski hatalı denemeleri temizle
                $temizle = $db->prepare("DELETE FROM giris_denemeleri WHERE kullanici_adi = :kadi");
                $temizle->execute(['kadi' => $kullanici_adi]);

                session_regenerate_id(true);
                $_SESSION['kullanici_id'] = $kullanici['id'];
                $_SESSION['ad_soyad'] = $kullanici['ad_soyad'];
                $_SESSION['rol'] = $kullanici['rol'];

                if ($kullanici['rol'] === 'koordinator') {
                    header("Location: koordinator_panel.php");
                } elseif ($kullanici['rol'] === 'bolum_baskani') {
                    header("Location: baskan_panel.php");
                } else {
                    header("Location: panel.php");
                }
                exit;
            } else {
                // Hatalı denemeyi kaydet
                $logla = $db->prepare("INSERT INTO giris_denemeleri (kullanici_adi, ip_adresi) VALUES (:kadi, :ip)");
                $logla->execute(['kadi' => $kullanici_adi, 'ip' => $ip_adresi]);
                $hata_mesaji = "Kullanıcı adı veya şifre hatalı.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ÇAP / YDP Otomasyonu - Güvenli Giriş</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="tema.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">

    <div class="card shadow-lg" style="width: 25rem;">
        <div class="card-body p-5">
            <div class="text-center mb-4">
                <h4 class="fw-bold text-primary">ÇAP / YDP Otomasyonu</h4>
                <p class="text-muted">Güvenli Sisteme Giriş</p>
            </div>

            <?php if ($hata_mesaji): ?>
                <div class="alert alert-danger p-2 text-center"><?= e($hata_mesaji) ?></div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <?= csrf_alani() ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Kullanıcı Adı / Öğrenci No</label>
                    <input type="text" name="kullanici_adi" class="form-control" required autocomplete="off">
                </div>
                <div class="mb-4">
                    <label class="form-label fw-semibold">Şifre</label>
                    <input type="password" name="sifre" class="form-control" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary w-100 fw-bold">Giriş Yap</button>
            </form>
        </div>
    </div>

</body>
</html>