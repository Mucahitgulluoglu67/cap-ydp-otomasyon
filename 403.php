<?php
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Erişim Yetkiniz Yok</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="tema.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card shadow-sm text-center p-4" style="max-width: 460px;">
        <div class="card-body">
            <h1 class="display-4 fw-bold text-danger">403</h1>
            <h5 class="fw-bold mb-3">Erişim Yetkiniz Bulunmamaktadır</h5>
            <p class="text-muted mb-4">
                Görüntülemek veya işlem yapmak istediğiniz sayfa için yetkiniz bulunmuyor.
            </p>
            <a href="index.php" class="btn btn-primary">Giriş Ekranına Dön</a>
        </div>
    </div>
</body>
</html>