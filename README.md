# 🌾 Çiftçi Parça - Tarım Ürünleri E-Ticaret Platformu

Modern bir tarım ürünleri e-ticaret platformu. PHP backend ve vanilla JavaScript frontend ile geliştirilmiştir.

## 📋 Özellikler

- ✅ Kullanıcı kayıt ve giriş sistemi
- ✅ Ürün listeleme, arama ve filtreleme
- ✅ Sepet yönetimi
- ✅ Sipariş sistemi
- ✅ Kullanıcı ürün ekleme (admin onayı ile)
- ✅ Admin paneli
- ✅ Adres yönetimi
- ✅ Responsive tasarım

## 🛠️ Teknoloji Stack

- **Backend:** PHP 7.4+ (PDO ile MySQL)
- **Frontend:** HTML5, CSS3, Vanilla JavaScript (ES6+)
- **Veritabanı:** MySQL (utf8mb4)
- **Mimari:** RESTful API

## 📦 Kurulum

### XAMPP Kurulumu

1. XAMPP'i indirip kurun
2. Apache ve MySQL'i başlatın
3. Dosyaları `C:\xampp\htdocs\ciftci_parca_new\` klasörüne kopyalayın
4. phpMyAdmin'de `database_xampp.sql` dosyasını çalıştırın
5. `http://localhost/ciftci_parca_new/` adresini açın

### Production (InfinityFree)

1. Dosyaları FTP ile `htdocs` klasörüne yükleyin
2. phpMyAdmin'de `database_infinityfree.sql` dosyasını çalıştırın
3. `config.php` dosyasındaki InfinityFree veritabanı bilgilerini güncelleyin
4. Projenizi açın

## 🔐 Varsayılan Giriş Bilgileri

### Admin
- **E-posta:** admin@cifciparca.com
- **Şifre:** admin123

### Test Kullanıcı
- **E-posta:** ahmet@example.com
- **Şifre:** password

## 📁 Proje Yapısı

```
ciftci_parca_new/
├── api/                      # REST API endpoint'leri
│   ├── auth.php             # Kullanıcı kimlik doğrulama
│   ├── products.php         # Ürün CRUD işlemleri
│   ├── cart.php             # Sepet yönetimi
│   ├── orders.php           # Sipariş yönetimi
│   ├── address.php          # Adres yönetimi
│   └── admin.php            # Admin panel API'leri
├── js/
│   ├── api-service.js       # JavaScript API client
│   ├── script.js            # Ana sayfa JavaScript
│   ├── admin.js             # Admin panel JavaScript
│   └── sales-area.js        # Satış alanı JavaScript
├── uploads/                 # Yüklenen ürün resimleri
├── config.php               # Veritabanı konfigürasyonu
├── index.html               # Ana sayfa
├── admin.html               # Admin paneli
├── product-detail.html      # Ürün detay sayfası
├── profil.html              # Kullanıcı profili
├── sales-area.html          # Satış alanı
├── sepet.html               # Sepet sayfası
├── upload.php               # Resim yükleme endpoint'i
├── test-connection.php      # Veritabanı bağlantı testi
├── check_and_fix_database.php # Veritabanı düzeltme
├── database_xampp.sql        # XAMPP veritabanı scripti
└── database_infinityfree.sql # InfinityFree veritabanı scripti
```

## 🔧 Konfigürasyon

`config.php` dosyası otomatik olarak localhost/production algılama yapar:
- **Localhost:** XAMPP ayarları kullanılır
- **Production:** InfinityFree ayarları kullanılır (manuel güncelleme gerekir)

## 📝 API Dokümantasyonu

Tüm API endpoint'leri JSON formatında request/response kullanır. Detaylı dokümantasyon için proje prompt'una bakın.

## 🚀 Kullanım

1. Veritabanını oluşturun (SQL scriptlerini çalıştırın)
2. `config.php` dosyasını güncelleyin (production için)
3. `uploads/` klasörüne yazma izni verin
4. Projeyi tarayıcıda açın

## 📄 Lisans

Bu proje eğitim amaçlı geliştirilmiştir.

## 👨‍💻 Geliştirici

Çiftçi Parça E-Ticaret Platformu
