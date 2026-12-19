# Çift Anadal (ÇAP) ve Yandal Öğrenci Takip Otomasyonu

Selçuk Üniversitesi kurumsal kimliğine (lacivert-altın) uygun olarak geliştirilmiş; ÇAP ve Yandal programlarına kabul edilmiş öğrencilerin ders, AKTS, belge, karar ve denetim süreçlerini yöneten web tabanlı otomasyon sistemidir.

- **Canlı Uygulama (Demo):** http://selcuk-cap-otomasyon.infinityfreeapp.com
- **Kaynak Kod Deposu:** https://github.com/Mucahitgulluoglu67/cap-ydp-otomasyon

---

## 1. Sistem Mimarisi ve Teknolojiler

Uygulama, sunucu taraflı güvenli işleme ve kapsayıcı (container) tabanlı taşınabilir kurulum prensipleriyle geliştirilmiştir:

- **Arka Uç (Backend):** PHP 8.2 (Apache, PDO)
- **Veritabanı:** MariaDB 10.11 / MySQL (`utf8mb4_turkish_ci`, InnoDB)
- **Ön Yüz (Frontend):** HTML5, CSS3 (`tema.css` kurumsal tasarım sistemi), JavaScript
- **Konteynerleştirme:** Docker Engine `29.10.1` (build `c48360f`) & Docker Compose `v5.8.1` (`php:8.2-apache` + `mariadb:10.11`)
- **Canlı Barındırma:** InfinityFree (PHP 8.2 + MySQL)

### Katmanlı Dosya Yapısı
- `index.php` & `cikis.php`: Oturum açma, kaba kuvvet (brute-force) koruma kontrolü, parola doğrulama ve güvenli çıkış.
- `guvenlik.php`: Merkezi güvenlik katmanı (oturum çerez parametreleri, XSS filtresi `e()`, CSRF token üretimi ve doğrulaması, rol bazlı `yetki_kontrol()`, hata gizleme ve Bölüm Başkanı salt-okunur kilidi).
- `baglanti.php`: Ortam değişkeni destekli (`getenv`, Docker ve yerel/canlı kurulum uyumlu) PDO veritabanı bağlantısı.
- `panel.php`: Kabul edilmiş öğrencilerin kendi ders, AKTS, belge ve mesaj süreçlerini takip ettiği öğrenci paneli.
- `koordinator_panel.php`: Ders/protokol yönetimi, versiyonlu yönerge kuralları, onay/gerekçeli ret/kilit süreçleri, belge inceleme, ek belge talebi, mesajlaşma ve karar/uyarı yönetimi.
- `baskan_panel.php`: Bölüm Başkanı için salt-okunur (read-only) izleme, istatistik ve değiştirilemez işlem geçmişi denetim paneli.
- `belge_indir.php`: Yetki ve sahiplik kontrolü yaparak belgeleri sunan güvenli indirme kapısı.
- `form_yazdir.php`: Resmi form ve karar çıktıları için yazdırılabilir rapor ekranı.
- `403.php`: Yetkisiz erişim girişimleri için kurumsal erişim reddi sayfası.

---

## 2. Roller ve Çerçeve Kuralları

Sistem başvuru değerlendirme ve öğrenci seçimi yapmaz; yalnızca programa kabul edilmiş öğrencileri takip eder:

| Rol | Yetki Kapsamı |
| :--- | :--- |
| **Öğrenci** | Yalnızca kendi bilgilerini, ders/AKTS durumunu, belgelerini ve mesajlarını görüntüler; kendi işlemlerini yürütür. |
| **Koordinatör** | Yönerge kurallarını sürümleyerek günceller, ders/protokol süreçlerini yönetir, onay/gerekçeli ret/iptal işlemlerini yapar, ek belge talep eder ve sistem uyarılarına göre karar verir. |
| **Bölüm Başkanı** | **Salt-okunur (Read-Only)** izleme yetkisine sahiptir. Öğrenci durumlarını ve değiştirilemez işlem kayıtlarını (`islem_gecmisi`) denetler; sunucu tarafında hiçbir veriyi değiştiremez. |

---

## 3. Veri Modeli Özeti

Veritabanı (`cap_yandal_otomasyon`), kayıt silinmemesi ve geçmişe dönük denetlenebilirlik ilkeleri doğrultusunda **11 ilişkisel tablo** olarak tasarlanmıştır:

- **Kullanıcı ve Yetki Yönetimi (`kullanicilar`):** Rol, program türü (`cap`/`yandal`/`yok`), kabul dönemi, aktiflik durumu ve `password_hash()` ile özetlenmiş parolalar.
- **Yönerge ve Sistem Kuralları (`yonerge_kurallari`, `sistem_ayarlari`):** Sayısal eşiklerin yazılıma gömülmeden yönerge maddesi ve sürüm bilgisiyle (`v1.0`, `v1.1`) saklanması; geçmiş değerlendirmelerin yeni kurallarla bozulmaması.
- **Ders, Protokol ve Takip Kayıtları (`ders_katalogu`, `ogrenci_dersleri`):** Merkezi ders kataloğu, deneme bazlı ders kayıtları, harf notu ve AKTS takibi, onay/kilit ve gerekçeli ret/ekleme durumları.
- **Belge, Karar ve Mesajlaşma Kayıtları (`belgeler`, `ek_belge_talepleri`, `ogrenci_kararlari`, `mesajlar`):** Belge arşiv kayıtları, ek belge talepleri, yönerge sürümüne bağlı mezuniyet/sertifika/uyarı kararları ve kalıcı mesajlaşma geçmişi.
- **Denetim İzi (`islem_gecmisi`):** Kim, ne zaman, hangi tablo ve kayıt üzerinde işlem yaptı bilgisini eski ve yeni değerleriyle değiştirilemez biçimde saklar.
- **Güvenlik Kayıtları (`giris_denemeleri`):** Kullanıcı adı ve IP adresi bazında başarısız giriş denemelerini zaman damgasıyla izler.

---

## 4. Güvenlik Önlemleri ve Sızma Testleri

### Alınan Temel Güvenlik Önlemleri
- **Sunucu Taraflı Yetki & Salt-Okunur Kilit:** Tüm korunan sayfalarda `yetki_kontrol()` çalışır. `bolum_baskani` rolü için `GET` dışındaki tüm HTTP istekleri sunucu tarafından `403.php` ile reddedilir.
- **CSRF Koruması:** Tüm durum değiştiren formlarda oturum bazlı 64 karakterlik rastgele token üretilir ve `hash_equals()` ile doğrulanır.
- **Oturum Güvenliği:** Çerezlerde `httponly=true` ve `samesite=Lax` aktiftir; başarılı girişte `session_regenerate_id(true)` uygulanır.
- **Kaba Kuvvet (Brute-Force) Koruması:** 15 dakika içinde 5 başarısız giriş denemesinde hesap/IP geçici olarak kilitlenir.
- **Parola Güvenliği:** Parolalar `password_hash(..., PASSWORD_DEFAULT)` ile tek yönlü özetlenerek saklanır; her rol için farklı parolalar tanımlanmıştır.
- **SQL Injection ve XSS Koruması:** Tüm sorgular PDO Prepared Statements ile yürütülür; ekrana basılan kullanıcı çıktıları `e()` (`htmlspecialchars` UTF-8) ile temizlenir.
- **Dosya Güvenliği:** Yüklenen dosyalarda `finfo` ile gerçek MIME türü ve boyut kontrolü yapılır. `uploads/.htaccess` (`Require all denied`, `Options -Indexes`) doğrudan erişimi engeller; indirme yalnızca yetki kontrollü `belge_indir.php` üzerinden sağlanır.
- **Hata ve Bilgi Sızıntısı Önleme:** Konteyner ve canlı PHP ayarlarında `display_errors = Off`, `display_startup_errors = Off`, `expose_php = Off` yapılandırılmıştır; `.dockerignore` ile yapılandırma/SQL dosyalarının web dizinine kopyalanması engellenir ve canlı barındırma kimlik bilgileri kaynak koda dahil edilmez.

### Test Ortamında Yapılan Güvenlik Testleri

| Test Alanı | Test Senaryosu | Gözlemlenen Sonuç | Koruyan Katman |
| :--- | :--- | :--- | :--- |
| **Yetkisiz URL Erişimi** | Öğrenci veya Bölüm Başkanı oturumuyla doğrudan `/koordinator_panel.php` adresine gidilmesi | İçerik açılmadı, özel **403 Erişim Reddedildi** yanıtı döndü | `yetki_kontrol()`, `403.php` |
| **Salt-Okunur İhlali** | Bölüm Başkanı oturumundayken geliştirici araçlarıyla POST isteği gönderilmesi | İstek sunucu tarafında `HTTP 403` ile reddedildi | `guvenlik.php` |
| **CSRF Manipülasyonu** | Formdaki gizli `csrf_token` değerinin değiştirilerek gönderilmesi | İşlem durduruldu ve `HTTP 403` güvenlik uyarısı döndü | `csrf_dogrula()` |
| **Brute-Force Denemesi** | Giriş ekranında art arda 5 kez yanlış şifre girilmesi | 5. deneme sonrası 15 dakikalık geçici kilit devreye girdi | `index.php`, `giris_denemeleri` |
| **SQL Injection** | Giriş formunda `' OR '1'='1` payload'ı denenmesi | Parametre olarak işlendi, giriş reddedildi ve loglandı | PDO Prepared Statements |
| **XSS Testi** | Metin alanlarına `<script>alert(1)</script>` girilmesi | Kod çalışmadı, düz metin olarak güvenli biçimde gösterildi | `e()` (`htmlspecialchars`) |
| **Doğrudan Dosya & IDOR** | `/uploads/` altındaki PDF'e doğrudan URL ile erişim ve başka öğrencinin belge ID'sini deneme | Doğrudan URL Apache `403` ile engellendi; başkasının ID'si yetki kontrolünden reddedildi | `uploads/.htaccess`, `belge_indir.php` |
| **Sahte Dosya Yükleme** | `.php` dosyasının uzantısını `.pdf` yaparak yükleme girişimi | Gerçek MIME türü `finfo` tarafından tespit edilip reddedildi | Sunucu taraflı `finfo` denetimi |

---

## 5. Kurulum ve Çalıştırma (Docker — Önerilen)

### Test Edilen Ortam ve Sürümler
- **İşletim Sistemi / Platform:** Windows + Docker Desktop (Linux Container)
- **Docker Engine:** `29.10.1` (build `c48360f`)
- **Docker Compose:** `v5.8.1`

### Konteyner ve Port Yapısı
- **Web Konteyneri (`cap_yandal_web`):** `Dockerfile` (`php:8.2-apache`), dışa açık port **`8080:80`** (`http://localhost:8080`), kalıcı dosya depolaması için `uploads_data` hacmi.
- **Veritabanı Konteyneri (`cap_yandal_db`):** `mariadb:10.11`, port **`3306`** (güvenlik gereği ana makineye kapalıdır; yalnızca Docker iç ağında `db` servisi üzerinden erişilir), kalıcı veri için `mariadb_data` hacmi.
- **Sağlık Kontrolü:** `cap_yandal_web` servisi, `cap_yandal_db` sağlık kontrolünden (`service_healthy`) geçtikten sonra otomatik başlatılır.

### Çalıştırma Adımları
1. Proje klasöründe bir terminal açın ve şu komutu çalıştırın: `docker compose up -d --build`
2. MariaDB konteyneri ilk açılışta `./cap_yandal_otomasyon.sql` dosyasını (`/docker-entrypoint-initdb.d/01_init.sql`) otomatik olarak içe aktaracaktır (ilk başlangıçta 10–15 saniye bekleyin).
3. Tarayıcınızdan uygulamaya erişin: `http://localhost:8080`
4. Uygulamayı durdurmak için `docker compose stop` (konteynerleri kaldırmak için `docker compose down`) komutunu çalıştırın.

---

## 6. Test Hesapları

Sistemde üç rolü ve farklı akademik/onay senaryolarını kapsayan **5 hazır test hesabı** tanımlanmıştır (hem canlı sunucuda hem Docker veritabanında geçerlidir):

| Rol | Kullanıcı Adı | Şifre | Kapsanan Test Senaryosu |
| :--- | :--- | :--- | :--- |
| **Koordinatör** | `koordinator` | `QWA2112` | Ders/belge onay-ret, intibak ekleme, ders kataloğu, yönerge `v1.1`, ek belge talebi, karar ve denetim geçmişi |
| **Bölüm Başkanı** | `baskan` | `ZXC2112` | Salt-okunur izleme, raporlama, işlem geçmişi denetimi ve `403` yetki sınırı testi |
| **Öğrenci 1 (ÇAP)** | `222201001` | `MÖÇ2112` | Onaylı ders (`END201-AA`), intibak dersi (`BIL102`), onaylı/reddedilmiş transkript, ek belge talebi ve mezuniyet kararı |
| **Öğrenci 2 (Yandal)** | `222201002` | `MÖÇ2112` | Onay bekleyen ders talebi (`BIL101`), onay bekleyen transkript PDF'i ve koordinatöre gönderilmiş yeni mesaj |
| **Öğrenci 3 (ÇAP)** | `222201003` | `MÖÇ2112` | Başarısız (`FF`) 2. deneme dersi (`MAT101`), gerekçeli reddedilmiş ders talebi (`END201`) ve akademik uyarı kararı |