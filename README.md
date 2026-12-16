# Çift Anadal (ÇAP) ve Yandal Öğrenci Takip Otomasyonu

Selçuk Üniversitesi kurumsal kimliğine (lacivert-altın) uygun olarak geliştirilmiş; ÇAP ve Yandal programlarına kabul edilmiş öğrencilerin ders, AKTS, belge, karar ve denetim süreçlerini yöneten web tabanlı otomasyon sistemidir.

---

## 1. Sistem Mimarisi ve Teknolojiler

Uygulama, sunucu taraflı güvenli işleme ve kapsayıcı (container) tabanlı taşınabilir kurulum prensipleriyle geliştirilmiştir:

* **Arka Uç (Backend):** PHP 8.2 (Apache)
* **Veritabanı:** MariaDB 10.11 (`utf8mb4_turkish_ci`, InnoDB)
* **Ön Yüz (Frontend):** HTML5, CSS3 (`tema.css` kurumsal tasarım sistemi), JavaScript
* **Dağıtım / Çalıştırma:** Docker & Docker Compose (`php:8.2-apache` + `mariadb:10.11`)

### Katmanlı Dosya Yapısı
* `index.php` & `cikis.php`: Oturum açma, kaba kuvvet (brute-force) koruma kontrolü, parola doğrulama ve güvenli çıkış.
* `guvenlik.php`: Merkezi güvenlik katmanı (oturum çerez parametreleri, XSS filtresi `e()`, CSRF token üretimi ve doğrulaması, rol bazlı `yetki_kontrol()` ve Bölüm Başkanı salt-okunur kilidi).
* `baglanti.php`: Ortam değişkeni destekli (Docker ve yerel kurulum uyumlu) PDO veritabanı bağlantısı.
* `panel.php`: Kabul edilmiş öğrencilerin kendi ders, AKTS, belge ve mesaj süreçlerini takip ettiği öğrenci paneli.
* `koordinator_panel.php`: Ders/protokol yönetimi, versiyonlu yönerge kuralları, onay/ret/kilit süreçleri, belge inceleme, mesajlaşma ve karar/uyarı yönetimi.
* `baskan_panel.php`: Bölüm Başkanı için salt-okunur (read-only) izleme, istatistik ve değiştirilemez işlem geçmişi denetim paneli.
* `belge_indir.php`: Yetki ve sahiplik kontrolü yaparak belgeleri sunan güvenli indirme kapısı.
* `form_yazdir.php`: Resmi form ve karar çıktıları için yazdırılabilir rapor ekranı.
* `403.php`: Yetkisiz erişim girişimleri için kurumsal erişim reddi sayfası.

---

## 2. Roller ve Çerçeve Kuralları

Sistem başvuru değerlendirme ve öğrenci seçimi yapmaz; yalnızca programa kabul edilmiş öğrencileri takip eder:

| Rol | Yetki Kapsamı |
| :--- | :--- |
| **Öğrenci** | Yalnızca kendi bilgilerini, ders/AKTS durumunu, belgelerini ve mesajlarını görüntüler; kendi işlemlerini yürütür. |
| **Koordinatör** | Yönerge kurallarını sürümleyerek günceller, ders/protokol süreçlerini yönetir, onay/gerekçeli ret/iptal işlemlerini yapar, sistem uyarılarına göre karar verir. |
| **Bölüm Başkanı** | **Salt-okunur (Read-Only)** izleme yetkisine sahiptir. Öğrenci durumlarını ve değiştirilemez işlem kayıtlarını (`islem_gecmisi`) denetler; sunucu tarafında hiçbir veriyi değiştiremez. |

---

## 3. Veri Modeli Özeti

Veritabanı (`cap_yandal_otomasyon`), kayıt silinmemesi ve geçmişe dönük denetlenebilirlik ilkeleri doğrultusunda tasarlanmıştır:

* **Kullanıcı ve Yetki Yönetimi (`kullanicilar`):** Rol, program türü (`cap`/`yandal`), aktiflik durumu ve `password_hash()` ile şifrelenmiş parolalar.
* **Yönerge ve Kural Sürümleri:** Sayısal eşiklerin yazılıma gömülmeden yönerge maddesi ve sürüm bilgisiyle saklanması; geçmiş değerlendirmelerin yeni kurallarla bozulmaması.
* **Ders, Protokol ve Takip Kayıtları:** Protokol ders listesi, deneme bazlı ders kayıtları, AKTS takibi, onay/kilit ve gerekçeli ret/iptal durumları.
* **Belge ve Mesajlaşma Kayıtları:** Belge arşiv/sürüm kayıtları, ek belge talepleri ve kalıcı mesajlaşma geçmişi.
* **Denetim İzi (`islem_gecmisi`):** Kim, ne zaman, hangi kayıt üzerinde işlem yaptı bilgisini eski ve yeni değerleriyle değiştirilemez biçimde saklar.
* **Güvenlik Kayıtları (`giris_denemeleri`):** Kullanıcı adı ve IP adresi bazında başarısız giriş denemelerini zaman damgasıyla izler.

---

## 4. Güvenlik Önlemleri ve Yerel Ortam Sızma Testleri

### Alınan Temel Güvenlik Önlemleri
* **Sunucu Taraflı Yetki & Salt-Okunur Kilit:** Tüm korunan sayfalarda `yetki_kontrol()` çalışır. `bolum_baskani` rolü için `GET` dışındaki tüm HTTP istekleri sunucu tarafından `403.php` ile reddedilir.
* **CSRF Koruması:** Tüm durum değiştiren formlarda oturum bazlı 64 karakterlik rastgele token üretilir ve `hash_equals()` ile doğrulanır.
* **Oturum Güvenliği:** Çerezlerde `httponly=true` ve `samesite=Lax` aktiftir; başarılı girişte `session_regenerate_id(true)` uygulanır.
* **Kaba Kuvvet (Brute-Force) Koruması:** 15 dakika içinde 5 başarısız giriş denemesinde hesap/IP geçici olarak kilitlenir.
* **Parola Güvenliği:** Parolalar `password_hash(..., PASSWORD_DEFAULT)` ile tek yönlü özetlenerek saklanır; her rol için farklı parolalar tanımlanmıştır.
* **SQL Injection ve XSS Koruması:** Tüm sorgular PDO Prepared Statements ile yürütülür; ekrana basılan kullanıcı çıktıları `e()` (`htmlspecialchars` UTF-8) ile temizlenir.
* **Dosya Güvenliği:** Yüklenen dosyalarda `finfo` ile gerçek MIME türü ve boyut kontrolü yapılır. `uploads/.htaccess` (`Require all denied`, `Options -Indexes`) doğrudan erişimi engeller; indirme yalnızca yetki kontrollü `belge_indir.php` üzerinden sağlanır.
* **Hata ve Bilgi Sızıntısı Önleme:** Konteyner PHP ayarlarında `display_errors = Off`, `display_startup_errors = Off`, `expose_php = Off` ve `.dockerignore` ile yapılandırma/SQL dosyalarının web dizinine kopyalanmaması sağlanmıştır.

### Yerel Test Ortamında Yapılan Güvenlik Testleri

| Test Alanı | Test Senaryosu | Gözlemlenen Sonuç | Koruyan Katman |
| :--- | :--- | :--- | :--- |
| **Yetkisiz URL Erişimi** | Öğrenci oturumuyla doğrudan `/koordinator_panel.php` veya `/baskan_panel.php` adresine gidilmesi | İçerik açılmadı, özel **403 Erişim Reddedildi** yanıtı döndü | `yetki_kontrol()`, `403.php` |
| **Salt-Okunur İhlali** | Bölüm Başkanı oturumundayken geliştirici araçlarıyla POST isteği gönderilmesi | İstek sunucu tarafında `HTTP 403` ile reddedildi | `guvenlik.php` |
| **CSRF Manipülasyonu** | Formdaki gizli `csrf_token` değerinin değiştirilerek gönderilmesi | İşlem durduruldu ve `HTTP 403` güvenlik uyarısı döndü | `csrf_dogrula()` |
| **Brute-Force Denemesi** | Giriş ekranında art arda 5 kez yanlış şifre girilmesi | 5. deneme sonrası 15 dakikalık geçici kilit devreye girdi | `index.php`, `giris_denemeleri` |
| **SQL Injection** | Giriş formunda `' OR '1'='1` payload'ı denenmesi | Parametre olarak işlendi, giriş reddedildi ve loglandı | PDO Prepared Statements |
| **XSS Testi** | Metin alanlarına `<script>alert(1)</script>` girilmesi | Kod çalışmadı, düz metin olarak güvenli biçimde gösterildi | `e()` (`htmlspecialchars`) |
| **Doğrudan Dosya & IDOR** | `/uploads/` altındaki PDF'e doğrudan URL ile erişim ve başka öğrencinin belge ID'sini deneme | Doğrudan URL Apache `403` ile engellendi; başkasının ID'si yetki kontrolünden reddedildi | `uploads/.htaccess`, `belge_indir.php` |
| **Sahte Dosya Yükleme** | `.php` dosyasının uzantısını `.pdf` yaparak yükleme girişimi | Gerçek MIME türü `finfo` tarafından tespit edilip reddedildi | Sunucu taraflı `finfo` denetimi |

---

## 5. Kurulum ve Çalıştırma (Docker — Önerilen)

### Gereksinimler
* Docker Desktop (Docker & Docker Compose)

### Çalıştırma Adımları
1. Proje klasöründe bir terminal açın ve şu komutu çalıştırın: `docker compose up -d --build`
2. MariaDB konteyneri ilk açılışta `cap_yandal_otomasyon.sql` dosyasını otomatik olarak içe aktaracaktır (ilk başlangıçta 10–15 saniye bekleyin).
3. Tarayıcınızdan uygulamaya erişin: `http://localhost:8080`
4. Uygulamayı durdurmak için şu komutu çalıştırın: `docker compose stop`

---

## 6. Test Hesapları

Sistemde üç farklı rol için hazır test hesapları tanımlanmıştır:

| Rol | Kullanıcı Adı | Şifre |
| :--- | :--- | :--- |
| **Koordinatör** | `koordinator` | `QWA2112` |
| **Bölüm Başkanı** | `baskan` | `ZXC2112` |
| **Öğrenci** | `222201001` | `MÖÇ2112` |