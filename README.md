# YemekKart — Öğrenci Yemek Hakkı Takip Sistemi (PHP + MySQL)

Mobil uyumlu, yönetim panelli, estetik görünümlü ve internetsiz yerel ağda bile çalışabilen **öğrenci yemek hakkı ve QR kimlik takip uygulaması**.

## Öne Çıkan Özellikler

- **Yemekhane Geçiş & QR Okutma Ekranı (`kiosk.php`)**
  - Öğrencinin **QR kodu**, **okul kimlik kartı ID**, **okul numarası** veya **ad soyadı** ile anında arama ve yemek hakkı düşme.
  - USB QR / barkod okuyucularla doğrudan çalışır.
  - Mobil / tablet / laptop kamerasıyla canlı QR kod tarama (Chrome/Edge `BarcodeDetector` desteği).
  - Sabah kahvaltısı / Öğle yemeği / Akşam yemeği öğün seçimi ve aynı gün aynı öğünde mükerrer geçiş uyarısı.
  - Yanlışlıkla düşülen yemek hakkını tek tıkla **Geri Al / İade Et**.
  - Sesli geri bildirim (Web Audio API — internetsiz çalışır).
- **Yönetim Paneli (`dashboard.php`)**
  - Toplam öğrenci, bugün yemek yiyenler, kalan toplam hak, hakkı biten/azalan uyarıları.
  - Son 7 günün yemek kullanım grafiği.
  - Son hareketler ve hızlı işlem butonları.
- **Öğrenci & QR Kimlik Kartı Yönetimi (`students.php`, `student_form.php`, `student_card.php`)**
  - Öğrenci ekleme, düzenleme, silme, fotoğraf yükleme.
  - T.C. Kimlik Numarası alanı isteğe bağlıdır ve doğrulama zorunluluğu kaldırılmıştır (listelerde/kartlarda KVKK maskeleme ayarı isteğe bağlı olarak kullanılabilir).
  - **%100 Saf PHP QR Kod Üretici** (`inc/qr.php`, `api/qr_svg.php`) — dış kütüphane veya internet gerektirmez.
  - Tekli, sınıf bazlı veya tüm aktif öğrenciler için A4 yazdırılabilir **Okul Yemek Kimlik Kartı**.
- **Toplu İşlemler & Raporlama**
  - Tüm okula veya sınıfa toplu yemek hakkı ekleme / eşitleme / aylık kotaya sıfırlama (`credits.php`).
  - Detaylı hareket filtreleme ve iade (`transactions.php`).
  - Excel (UTF-8 BOM) uyumlu CSV şablon indirme, toplu öğrenci içe aktarma ve rapor dışa aktarma (`import_export.php`).
- **Öğrenci / Veli Sorgulama Ekranı (`sorgula.php`)**
  - Giriş yapmadan **Okul No + Okul Kimlik Kartı ID (veya QR kod)** eşleşmesiyle kalan yemek hakkı, son hareketler ve dijital QR kimlik kartı görüntüleme.
- **Rol Bazlı Yetkilendirme & Güvenlik**
  - `admin` (Yönetici) ve `personel` (Yemekhane Görevlisi) hesapları (`users.php`).
  - PDO prepared statements (SQL Injection koruması), CSRF token, XSS escaping, `password_hash` / `password_verify`.

---

## Kurulum (XAMPP / WAMP / Laragon / Hosting)

1. Proje klasörünü web sunucunuzun kök dizinine kopyalayın:
   - **XAMPP:** `C:\xampp\htdocs\yemekkarti`
   - **WAMP:** `C:\wamp64\www\yemekkarti`
   - **Laragon:** `C:\laragon\www\yemekkarti`
2. Apache ve MySQL servislerini başlatın.
3. Gerekirse `config/config.php` dosyasındaki veritabanı bilgilerini (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) düzenleyin. *(XAMPP varsayılanı `root` ve boş şifre ile hazırdır.)*
4. Tarayıcıdan kurulum sihirbazını açın:
   ```
   http://localhost/yemekkarti/install.php
   ```
   - Okul adını ve yönetici şifresini belirleyin.
   - İsterseniz 6 örnek öğrenciyi otomatik yükleyip hemen QR kartlarıyla test edin.
   - *(Alternatif olarak `database/schema.sql` dosyasını phpMyAdmin üzerinden içe aktarabilirsiniz.)*
5. Kurulum tamamlandıktan sonra güvenliğiniz için `install.php` dosyasını sunucudan silebilirsiniz.

### Örnek Demo Öğrenciler (Kurulumda seçerseniz)

| Kart ID | Okul No | T.C. Kimlik | Ad Soyad | Sınıf | Hak |
|---|---|---|---|---|---|
| OKL-2026-001 | 1042 | 10000000146 | Ayşe Yılmaz | 9-A | 18 |
| OKL-2026-002 | 1043 | 20000000282 | Mehmet Kaya | 9-A | 3 |
| OKL-2026-003 | 1087 | 30000000328 | Zeynep Demir | 10-B | 22 |
| OKL-2026-004 | 1105 | 40000000464 | Emirhan Çelik | 10-B | 0 |
| OKL-2026-005 | 1128 | 50000000500 | Elif Şahin | 11-C | 14 |
| OKL-2026-006 | 1154 | 60000000646 | Kerem Arslan | 12-A | 2 |

## Klasör Yapısı

```text
├── api/
│   ├── meal_scan.php      # Yemek geçişi, arama ve iade JSON API
│   └── qr_svg.php         # Saf PHP SVG QR kod endpoint'i
├── assets/
│   ├── css/style.css      # Mobil uyumlu modern tasarım sistemi
│   └── js/app.js          # Menü, modal, toast ve ses yardımcıları
├── config/
│   ├── config.php         # Veritabanı ve uygulama ayarları
│   └── db.php             # PDO bağlantısı
├── database/
│   └── schema.sql         # MySQL veritabanı şeması
├── inc/
│   ├── auth.php           # Oturum ve rol yetkilendirme
│   ├── helpers.php        # Güvenlik, CSRF, TC doğrulama, ayarlar
│   ├── icons.php          # Yerel SVG ikon seti
│   ├── layout.php         # Yönetim paneli şablonu
│   └── qr.php             # Saf PHP QR kod üreteci (ISO/IEC 18004)
├── uploads/students/      # Öğrenci fotoğrafları
├── credits.php            # Toplu yemek hakkı yükleme
├── dashboard.php          # Genel bakış ve grafik
├── import_export.php      # CSV içe / dışa aktarma
├── index.php              # Akıllı yönlendirme
├── install.php            # Web kurulum sihirbazı
├── kiosk.php              # Yemekhane QR okutma / geçiş ekranı
├── login.php / logout.php # Giriş / Çıkış
├── settings.php           # Sistem ayarları
├── sorgula.php            # Öğrenci / veli bakiye & QR kart ekranı
├── student_card.php       # Yazdırılabilir QR kimlik kartı
├── student_form.php       # Öğrenci ekleme / düzenleme
├── students.php           # Öğrenci listesi
├── transactions.php       # Hareket geçmişi ve iade
└── users.php              # Yönetici / personel hesap yönetimi
```

> **Not:** Mobil tarayıcıda canlı kamera ile QR okutma için HTTPS veya `localhost` bağlantısı gerekir.
