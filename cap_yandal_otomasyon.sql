/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.20-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: cap_yandal_otomasyon
-- ------------------------------------------------------
-- Server version	10.11.20-MariaDB-ubu2204

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `belgeler`
--

DROP TABLE IF EXISTS `belgeler`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `belgeler` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ogrenci_id` int(11) NOT NULL,
  `yukleyen_id` int(11) NOT NULL,
  `belge_turu` varchar(50) DEFAULT NULL,
  `dosya_yolu` varchar(255) NOT NULL,
  `onay_durumu` enum('bekliyor','onaylandi','reddedildi') DEFAULT 'bekliyor',
  `yuklenme_tarihi` timestamp NOT NULL DEFAULT current_timestamp(),
  `iptal_mi` tinyint(1) DEFAULT 0,
  `ret_gerekcesi` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ogrenci_id` (`ogrenci_id`),
  KEY `yukleyen_id` (`yukleyen_id`),
  CONSTRAINT `belgeler_ibfk_1` FOREIGN KEY (`ogrenci_id`) REFERENCES `kullanicilar` (`id`),
  CONSTRAINT `belgeler_ibfk_2` FOREIGN KEY (`yukleyen_id`) REFERENCES `kullanicilar` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `belgeler`
--

LOCK TABLES `belgeler` WRITE;
/*!40000 ALTER TABLE `belgeler` DISABLE KEYS */;
INSERT INTO `belgeler` VALUES
(1,3,3,'ÇAP Transkripti','uploads/belge_6acf5daed87865.07232519.pdf','onaylandi','2026-10-14 10:47:10',0,NULL),
(3,3,3,'ÇAP Transkripti','uploads/belge_5ae840f338cf6b9d996b4ebc.pdf','onaylandi','2026-12-12 18:32:03',0,NULL),
(4,3,3,'ÇAP Transkripti','uploads/belge_ee111967ebdae8896d343feb.pdf','reddedildi','2026-12-12 18:46:18',0,'deneme gerekçesi');
/*!40000 ALTER TABLE `belgeler` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ders_katalogu`
--

DROP TABLE IF EXISTS `ders_katalogu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ders_katalogu` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ders_kodu` varchar(20) NOT NULL,
  `ders_adi` varchar(150) NOT NULL,
  `kredi` int(11) DEFAULT NULL,
  `akts` int(11) DEFAULT NULL,
  `aktif_mi` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ders_kodu` (`ders_kodu`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ders_katalogu`
--

LOCK TABLES `ders_katalogu` WRITE;
/*!40000 ALTER TABLE `ders_katalogu` DISABLE KEYS */;
INSERT INTO `ders_katalogu` VALUES
(1,'BIL101','Programlamaya Giriş',3,5,1),
(2,'BIL102','Nesne Yönelimli Programlama',3,6,1),
(3,'MAT101','Matematik I',4,6,1),
(4,'END201','Yöneylem Araştırması',3,5,1),
(5,'23616','veritabanı',4,5,1);
/*!40000 ALTER TABLE `ders_katalogu` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ek_belge_talepleri`
--

DROP TABLE IF EXISTS `ek_belge_talepleri`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ek_belge_talepleri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ogrenci_id` int(11) NOT NULL,
  `belge_turu` varchar(120) NOT NULL,
  `aciklama` text NOT NULL,
  `durum` enum('bekliyor','yuklendi') NOT NULL DEFAULT 'bekliyor',
  `talep_eden_id` int(11) NOT NULL,
  `talep_tarihi` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ek_belge_ogr` (`ogrenci_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ek_belge_talepleri`
--

LOCK TABLES `ek_belge_talepleri` WRITE;
/*!40000 ALTER TABLE `ek_belge_talepleri` DISABLE KEYS */;
INSERT INTO `ek_belge_talepleri` VALUES
(1,3,'transkript','kontrol','bekliyor',1,'2026-12-14 11:33:48');
/*!40000 ALTER TABLE `ek_belge_talepleri` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `giris_denemeleri`
--

DROP TABLE IF EXISTS `giris_denemeleri`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `giris_denemeleri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kullanici_adi` varchar(100) NOT NULL,
  `ip_adresi` varchar(45) NOT NULL,
  `deneme_zamani` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kullanici_zaman` (`kullanici_adi`,`deneme_zamani`),
  KEY `idx_ip_zaman` (`ip_adresi`,`deneme_zamani`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `giris_denemeleri`
--

LOCK TABLES `giris_denemeleri` WRITE;
/*!40000 ALTER TABLE `giris_denemeleri` DISABLE KEYS */;
/*!40000 ALTER TABLE `giris_denemeleri` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `islem_gecmisi`
--

DROP TABLE IF EXISTS `islem_gecmisi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `islem_gecmisi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kullanici_id` int(11) NOT NULL,
  `islem_turu` varchar(50) NOT NULL,
  `tablo_adi` varchar(50) NOT NULL,
  `kayit_id` int(11) NOT NULL,
  `eski_deger` text DEFAULT NULL,
  `yeni_deger` text DEFAULT NULL,
  `islem_tarihi` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `kullanici_id` (`kullanici_id`),
  CONSTRAINT `islem_gecmisi_ibfk_1` FOREIGN KEY (`kullanici_id`) REFERENCES `kullanicilar` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `islem_gecmisi`
--

LOCK TABLES `islem_gecmisi` WRITE;
/*!40000 ALTER TABLE `islem_gecmisi` DISABLE KEYS */;
INSERT INTO `islem_gecmisi` VALUES
(1,1,'ONAYLANDI','ogrenci_dersleri',1,'bekliyor','onaylandi','2026-10-14 10:38:03'),
(2,1,'ONAYLANDI','ogrenci_dersleri',1,'onaylandi','onaylandi','2026-10-14 10:46:22'),
(3,3,'NOT_GIRISI','ogrenci_dersleri',1,NULL,'AA','2026-10-14 11:32:46'),
(4,1,'ONAYLANDI','ogrenci_dersleri',1,'bekliyor','onaylandi','2026-10-14 11:33:46'),
(5,1,'ONAYLANDI','ogrenci_dersleri',1,'onaylandi','onaylandi','2026-10-14 12:15:55'),
(8,1,'ONAYLANDI','belgeler',1,'bekliyor','onaylandi','2026-10-14 12:30:50'),
(9,1,'ONAYLANDI','belgeler',1,'onaylandi','onaylandi','2026-10-14 12:30:54'),
(12,1,'OGRENCI_EKLENDI','kullanicilar',4,NULL,'2099999','2026-10-14 12:49:58'),
(13,1,'KATALOG_EKLENDI','ders_katalogu',5,NULL,'{\"id\":5,\"ders_kodu\":\"23616\",\"ders_adi\":\"veritabanı\",\"kredi\":4,\"akts\":5,\"aktif_mi\":1}','2026-10-15 12:22:16'),
(14,1,'KATALOG_PASIFE_ALINDI','ders_katalogu',5,'{\"id\":5,\"ders_kodu\":\"23616\",\"ders_adi\":\"veritabanı\",\"kredi\":4,\"akts\":5,\"aktif_mi\":1}','{\"id\":5,\"ders_kodu\":\"23616\",\"ders_adi\":\"veritabanı\",\"kredi\":4,\"akts\":5,\"aktif_mi\":0}','2026-12-12 18:18:49'),
(15,1,'KATALOG_PASIFE_ALINDI','ders_katalogu',2,'{\"id\":2,\"ders_kodu\":\"BIL102\",\"ders_adi\":\"Nesne Yönelimli Programlama\",\"kredi\":3,\"akts\":6,\"aktif_mi\":1}','{\"id\":2,\"ders_kodu\":\"BIL102\",\"ders_adi\":\"Nesne Yönelimli Programlama\",\"kredi\":3,\"akts\":6,\"aktif_mi\":0}','2026-12-12 18:18:55'),
(16,1,'KATALOG_AKTIFE_ALINDI','ders_katalogu',5,'{\"id\":5,\"ders_kodu\":\"23616\",\"ders_adi\":\"veritabanı\",\"kredi\":4,\"akts\":5,\"aktif_mi\":0}','{\"id\":5,\"ders_kodu\":\"23616\",\"ders_adi\":\"veritabanı\",\"kredi\":4,\"akts\":5,\"aktif_mi\":1}','2026-12-12 18:18:57'),
(17,1,'KATALOG_AKTIFE_ALINDI','ders_katalogu',2,'{\"id\":2,\"ders_kodu\":\"BIL102\",\"ders_adi\":\"Nesne Yönelimli Programlama\",\"kredi\":3,\"akts\":6,\"aktif_mi\":0}','{\"id\":2,\"ders_kodu\":\"BIL102\",\"ders_adi\":\"Nesne Yönelimli Programlama\",\"kredi\":3,\"akts\":6,\"aktif_mi\":1}','2026-12-12 18:18:58'),
(18,1,'YONERGE_VERSIYONU','yonerge_kurallari',2,NULL,'v1.1 (ÇAP:3.20, YDP:2.60, MB:5)','2026-12-12 18:47:36'),
(19,1,'YONERGE_VERSIYONU','yonerge_kurallari',3,NULL,'v1.1 (ÇAP:3.20, YDP:2.60, MB:5)','2026-12-12 18:50:47'),
(20,1,'YONERGE_VERSIYONU','yonerge_kurallari',4,NULL,'v1.1 (ÇAP:3.20, YDP:2.60, MB:5)','2026-12-12 18:56:22'),
(21,1,'KARAR_MEZUNIYET','ogrenci_kararlari',1,NULL,'mezuniyet (v1.1): mezun olmuştur','2026-12-12 19:36:33'),
(22,1,'REDDEDILDI','belgeler',4,'bekliyor','reddedildi (Gerekçe: deneme gerekçesi)','2026-12-14 08:07:48'),
(23,1,'ONAYLANDI','belgeler',3,'bekliyor','onaylandi','2026-12-14 08:08:42'),
(24,1,'KOORDINATOR_DERS_EKLE','ogrenci_dersleri',2,NULL,'BIL102 eklendi (Gerekçe: intibak dersi)','2026-12-14 08:20:27'),
(25,1,'EK_BELGE_TALEBI','ek_belge_talepleri',1,NULL,'transkript: kontrol','2026-12-14 08:33:48');
/*!40000 ALTER TABLE `islem_gecmisi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kullanicilar`
--

DROP TABLE IF EXISTS `kullanicilar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kullanicilar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kullanici_adi` varchar(50) NOT NULL,
  `sifre` varchar(255) NOT NULL,
  `ad_soyad` varchar(100) NOT NULL,
  `eposta` varchar(100) DEFAULT NULL,
  `rol` enum('ogrenci','koordinator','bolum_baskani') NOT NULL,
  `program_turu` enum('cap','yandal','yok') DEFAULT 'yok',
  `kabul_donemi` varchar(20) DEFAULT NULL,
  `aktif_mi` tinyint(1) DEFAULT 1,
  `kayit_tarihi` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `kullanici_adi` (`kullanici_adi`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kullanicilar`
--

LOCK TABLES `kullanicilar` WRITE;
/*!40000 ALTER TABLE `kullanicilar` DISABLE KEYS */;
INSERT INTO `kullanicilar` VALUES
(1,'koordinator','$2y$10$Ba3v3Lu5wSOVolgIKlEhLOBb/gbFgHMMJZgeK/j7Fzi58vdLaTZHi','Sistem Koordinatörü','koordinator@uni.edu.tr','koordinator','yok',NULL,1,'2026-10-14 10:07:40'),
(2,'baskan','$2y$10$51BhCAc/F2qymdk/4FHaeeY948gzMZYeRx2tmNnqPAgYM.EE3ubHq','Bölüm Başkanı','baskan@uni.edu.tr','bolum_baskani','yok',NULL,1,'2026-10-14 10:07:40'),
(3,'222201001','$2y$10$/XfMhJE8utQCfxrE3D3UdeaqxNFraHWP1vUm0BPzAsiuQiDv6d6/S','Örnek Öğrenci','222201001@ogrenci.uni.edu.tr','ogrenci','cap',NULL,1,'2026-10-14 10:07:40');
/*!40000 ALTER TABLE `kullanicilar` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `mesajlar`
--

DROP TABLE IF EXISTS `mesajlar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mesajlar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `gonderen_id` int(11) NOT NULL,
  `alici_id` int(11) NOT NULL,
  `mesaj` text NOT NULL,
  `okundu_mu` tinyint(1) DEFAULT 0,
  `gonderim_tarihi` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `gonderen_id` (`gonderen_id`),
  KEY `alici_id` (`alici_id`),
  CONSTRAINT `mesajlar_ibfk_1` FOREIGN KEY (`gonderen_id`) REFERENCES `kullanicilar` (`id`),
  CONSTRAINT `mesajlar_ibfk_2` FOREIGN KEY (`alici_id`) REFERENCES `kullanicilar` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `mesajlar`
--

LOCK TABLES `mesajlar` WRITE;
/*!40000 ALTER TABLE `mesajlar` DISABLE KEYS */;
INSERT INTO `mesajlar` VALUES
(1,3,1,'merhabalar hocam belgelerimi kontrol edebilirmisniz',1,'2026-10-14 11:09:17'),
(2,1,3,'bakıyorumm',0,'2026-10-14 11:15:03'),
(3,1,3,'tamam',0,'2026-10-14 12:16:50');
/*!40000 ALTER TABLE `mesajlar` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ogrenci_dersleri`
--

DROP TABLE IF EXISTS `ogrenci_dersleri`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ogrenci_dersleri` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ogrenci_id` int(11) NOT NULL,
  `ders_kodu` varchar(20) NOT NULL,
  `ders_adi` varchar(150) NOT NULL,
  `kredi` int(11) DEFAULT NULL,
  `akts` int(11) DEFAULT NULL,
  `akademik_yil_donem` varchar(20) DEFAULT NULL,
  `harf_notu` varchar(5) DEFAULT NULL,
  `durum` enum('planlandi','alindi','gecti','kaldi','muaf','cikarildi') DEFAULT 'planlandi',
  `onay_durumu` enum('bekliyor','onaylandi','reddedildi') DEFAULT 'bekliyor',
  `koordinator_notu` text DEFAULT NULL,
  `iptal_mi` tinyint(1) DEFAULT 0,
  `deneme_sayisi` int(11) NOT NULL DEFAULT 1,
  `alinan_donem` varchar(50) DEFAULT NULL,
  `ret_gerekcesi` text DEFAULT NULL,
  `ekleme_gerekcesi` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ogrenci_id` (`ogrenci_id`),
  CONSTRAINT `ogrenci_dersleri_ibfk_1` FOREIGN KEY (`ogrenci_id`) REFERENCES `kullanicilar` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ogrenci_dersleri`
--

LOCK TABLES `ogrenci_dersleri` WRITE;
/*!40000 ALTER TABLE `ogrenci_dersleri` DISABLE KEYS */;
INSERT INTO `ogrenci_dersleri` VALUES
(1,3,'END201','Yöneylem Araştırması',3,5,'2026','AA','gecti','onaylandi',NULL,0,1,NULL,NULL,NULL),
(2,3,'BIL102','Nesne Yönelimli Programlama',3,6,'2025-2026 Bahar',NULL,'','onaylandi',NULL,0,1,NULL,NULL,'intibak dersi');
/*!40000 ALTER TABLE `ogrenci_dersleri` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ogrenci_kararlari`
--

DROP TABLE IF EXISTS `ogrenci_kararlari`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ogrenci_kararlari` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ogrenci_id` int(11) NOT NULL,
  `karar_turu` enum('mezuniyet','sertifika','kayit_silme','uyari') NOT NULL,
  `sistem_uyarisi` varchar(255) DEFAULT NULL,
  `gerekce` text NOT NULL,
  `yonerge_versiyon` varchar(20) DEFAULT NULL,
  `karar_veren_id` int(11) NOT NULL,
  `karar_tarihi` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ogr_karar` (`ogrenci_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ogrenci_kararlari`
--

LOCK TABLES `ogrenci_kararlari` WRITE;
/*!40000 ALTER TABLE `ogrenci_kararlari` DISABLE KEYS */;
INSERT INTO `ogrenci_kararlari` VALUES
(1,3,'mezuniyet','Normal süreç devam ediyor','mezun olmuştur','v1.1',1,'2026-12-12 22:36:33');
/*!40000 ALTER TABLE `ogrenci_kararlari` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sistem_ayarlari`
--

DROP TABLE IF EXISTS `sistem_ayarlari`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sistem_ayarlari` (
  `ayar_anahtari` varchar(50) NOT NULL,
  `ayar_degeri` varchar(255) NOT NULL,
  `aciklama` varchar(255) DEFAULT NULL,
  `guncellenme_tarihi` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ayar_anahtari`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sistem_ayarlari`
--

LOCK TABLES `sistem_ayarlari` WRITE;
/*!40000 ALTER TABLE `sistem_ayarlari` DISABLE KEYS */;
INSERT INTO `sistem_ayarlari` VALUES
('cap_min_gano','3.20','ÇAP başvurusu için gereken minimum GANO','2026-10-14 11:29:00'),
('max_belge_boyutu_mb','5','Yüklenecek belgeler için maksimum boyut','2026-10-14 10:07:40'),
('yandal_min_gano','2.60','Yandal başvurusu için gereken minimum GANO','2026-10-14 11:29:19');
/*!40000 ALTER TABLE `sistem_ayarlari` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `yonerge_kurallari`
--

DROP TABLE IF EXISTS `yonerge_kurallari`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `yonerge_kurallari` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `versiyon_kodu` varchar(20) NOT NULL,
  `yonerge_maddesi` varchar(100) DEFAULT 'Madde 14',
  `cap_min_gano` decimal(3,2) NOT NULL DEFAULT 3.00,
  `yandal_min_gano` decimal(3,2) NOT NULL DEFAULT 2.50,
  `cap_hedef_akts` int(11) NOT NULL DEFAULT 60,
  `yandal_hedef_akts` int(11) NOT NULL DEFAULT 30,
  `max_belge_boyutu_mb` int(11) NOT NULL DEFAULT 5,
  `aciklama` varchar(255) DEFAULT NULL,
  `aktif_mi` tinyint(1) NOT NULL DEFAULT 1,
  `olusturan_id` int(11) NOT NULL,
  `yururluk_tarihi` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aktif` (`aktif_mi`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `yonerge_kurallari`
--

LOCK TABLES `yonerge_kurallari` WRITE;
/*!40000 ALTER TABLE `yonerge_kurallari` DISABLE KEYS */;
INSERT INTO `yonerge_kurallari` VALUES
(1,'v1.0','Madde 14',3.00,2.50,60,30,5,'Başlangıç yönerge kuralları',0,1,'2026-12-12 21:34:30'),
(2,'v1.1','Madde 14',3.20,2.60,60,30,5,'Yönerge güncellemesi',0,1,'2026-12-12 21:47:36'),
(3,'v1.1','Madde 14',3.20,2.60,60,30,5,'Yönerge güncellemesi',0,1,'2026-12-12 21:50:47'),
(4,'v1.1','Madde 14',3.20,2.60,60,30,5,'Yönerge güncellemesi',1,1,'2026-12-12 21:56:22');
/*!40000 ALTER TABLE `yonerge_kurallari` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-16 11:31:43
INSERT INTO `kullanicilar` (`id`, `kullanici_adi`, `sifre`, `ad_soyad`, `eposta`, `rol`, `program_turu`, `kabul_donemi`, `aktif_mi`) VALUES
(5, '222201002', '$2y$10$/XfMhJE8utQCfxrE3D3UdeaqxNFraHWP1vUm0BPzAsiuQiDv6d6/S', 'Zeynep Kaya', '222201002@ogrenci.uni.edu.tr', 'ogrenci', 'yandal', '2025-2026 Güz', 1),
(6, '222201003', '$2y$10$/XfMhJE8utQCfxrE3D3UdeaqxNFraHWP1vUm0BPzAsiuQiDv6d6/S', 'Ahmet Demir', '222201003@ogrenci.uni.edu.tr', 'ogrenci', 'cap', '2024-2025 Güz', 1);

INSERT INTO `ogrenci_dersleri` (`ogrenci_id`, `ders_kodu`, `ders_adi`, `kredi`, `akts`, `akademik_yil_donem`, `harf_notu`, `durum`, `onay_durumu`, `iptal_mi`, `deneme_sayisi`, `ret_gerekcesi`) VALUES
(5, 'BIL101', 'Programlamaya Giriş', 3, 5, '2025-2026 Güz', NULL, 'planlandi', 'bekliyor', 0, 1, NULL),
(5, 'MAT101', 'Matematik I', 4, 6, '2025-2026 Güz', 'BA', 'gecti', 'onaylandi', 0, 1, NULL),
(6, 'MAT101', 'Matematik I', 4, 6, '2024-2025 Güz', 'FF', 'kaldi', 'onaylandi', 0, 2, NULL),
(6, 'END201', 'Yöneylem Araştırması', 3, 5, '2025-2026 Güz', NULL, 'planlandi', 'reddedildi', 0, 1, 'Ön koşul dersi tamamlanmamış');

INSERT INTO `belgeler` (`ogrenci_id`, `yukleyen_id`, `belge_turu`, `dosya_yolu`, `onay_durumu`, `iptal_mi`, `ret_gerekcesi`) VALUES
(5, 5, 'Yandal Transkripti', 'uploads/belge_5ae840f338cf6b9d996b4ebc.pdf', 'bekliyor', 0, NULL),
(6, 6, 'ÇAP Transkripti', 'uploads/belge_ee111967ebdae8896d343feb.pdf', 'onaylandi', 0, NULL);

INSERT INTO `ogrenci_kararlari` (`ogrenci_id`, `karar_turu`, `sistem_uyarisi`, `gerekce`, `yonerge_versiyon`, `karar_veren_id`) VALUES
(6, 'uyari', 'GANO yönerge alt sınırının altında (Başarısız ders mevcut)', 'İlk dönem akademik uyarı verildi', 'v1.1', 1);

INSERT INTO `mesajlar` (`gonderen_id`, `alici_id`, `mesaj`, `okundu_mu`) VALUES
(5, 1, 'Hocam Yandal ders seçimimi ve transkriptimi yükledim, onayınızı bekliyorum.', 0);