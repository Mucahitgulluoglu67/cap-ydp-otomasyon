<?php
// guvenlik.php - Merkezi Güvenlik, Oturum, Yetki ve CSRF Katmanı

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// XSS Koruması için kısa yazdırma fonksiyonu
function e($metin) {
    return htmlspecialchars((string)$metin, ENT_QUOTES, 'UTF-8');
}

// CSRF Token Üretme
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Formların içine konulacak gizli CSRF alanı
function csrf_alani() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// POST isteklerinde CSRF Doğrulama
function csrf_dogrula() {
    $gelen = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $gelen)) {
        http_response_code(403);
        die('Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyiniz.');
    }
}

// Merkezi Rol ve Yetki Kontrolü
function yetki_kontrol(array $izinli_roller) {
    if (empty($_SESSION['kullanici_id']) || empty($_SESSION['rol'])) {
        header('Location: index.php');
        exit;
    }

    if (!in_array($_SESSION['rol'], $izinli_roller, true)) {
        require __DIR__ . '/403.php';
        exit;
    }

    // BÖLÜM BAŞKANI SALT-OKUNUR (READ-ONLY) KİLİDİ
    // Bölüm başkanı sunucu tarafında hiçbir veri değiştirme (POST) işlemi yapamaz.
    if ($_SESSION['rol'] === 'bolum_baskani' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
        require __DIR__ . '/403.php';
        exit;
    }
}
?>