# DESKMAP — Departman Masa ve Envanter Takip Sistemi

![DESKMAP Logo](assets/uploads/DESKMAP400200.png)

Kurumsal IT birimi ve yöneticiler için geliştirilmiş, tamamen web tabanlı masa yerleşim + envanter takip uygulaması.

## Özellikler

- Tek sayfa masa yerleşim dashboard’u (CSS Grid tabanlı)
- Masa seçimi ile sağ panelde özet + oturanlar + atanmış bilgisayar bilgileri
- Admin için düzenleme modu:
  - Masaları sürükle-bırak ile taşıma
  - Masaya sağ tık ile “Masa Düzenle” penceresi (boyut/konum/grup/çalışan/bilgisayar, boşalt, sil)
- Masa grupları ve renkleri (legend)
- Excel (.xlsx) ve PNG (A4/A3) çıktı
- Bilgisayar envanteri ekleme + bilgisayar şablonları
- Ayarlar: kullanıcı/rol yönetimi + grid boyutu (min 30)

## Roller

- **Admin (IT)**: tüm paneller, düzenleme, atama, kullanıcı yönetimi, grid ayarı
- **Yönetici (viewer)**: masa panelini görüntüleme

## Teknoloji

- PHP + PDO
- MySQL
- Vanilla JavaScript
- HTML5 / CSS Grid + Flexbox

## Kurulum (XAMPP)

1. Projeyi `C:\xampp\htdocs\` altına koyun.
2. MySQL’de şemayı içe aktarın: `database/schema.sql`
3. `config.php` içindeki DB ayarlarını ortamınıza göre düzenleyin.

> Not: `database/schema.sql` içinde oluşturulan veritabanı adı ile `config.php` içindeki `db.name` aynı olmalıdır.  
> Örnek: `schema.sql` deskManageDB oluşturuyorsa `config.php` içinde `name` değerini `deskManageDB` yapın (veya tersi).

4. Şablon yönetimi için `data/computer_templates.json` dosyasının web sunucusu tarafından yazılabilir olduğundan emin olun.
5. Tarayıcıdan açın: `http://localhost/login.php`

## Varsayılan Giriş Bilgileri (Demo)

`database/schema.sql` içinde:

- Admin: `itadmin` / `itadmin123`
- Viewer: `yonetici` / `yonetici123`

## Kullanım

### Masa Paneli

- Masaya tıklayın: sağ panel açılır ve masa detaylarını gösterir.
- Boş alana tıklayın: sağ panel kapanır.
- Gezinti: yakınlaştır / uzaklaştır / sıfırla, sürükleyerek harita gibi dolaşma.
- **Kilit**: Edit kapalıyken editörün sağ üstünde kilit simgesi görünür.

### Düzenleme (Admin)

- `Edit` butonuna basınca düzenleme aktif olur.
- Sol tık + sürükle: masa taşıma
- Sağ tık: “Masa Düzenle” penceresi (konum/boyut/grup/çalışan(çoklu)/bilgisayar, boşalt, sil)

### Bilgisayar Envanteri

- `Bilgisayar Envanteri` sayfasından bilgisayar kaydı ekleyin.
- Şablonlar: hızlı doldurma için “Sablonu Kullan”.
- Şablon yönetimi (JSON): “Sablonlari Duzenle” → şablon ekle/sil.
  - Şablonlar DB’ye yazılmaz; `data/computer_templates.json` dosyasında tutulur.

### Ayarlar (Admin)

- Kullanıcı ekleme, rol değiştirme, şifre güncelleme ve kullanıcı silme
- Grid boyutu ayarı:
  - Minimum `30`
  - Mevcut masaları “kesecek” şekilde küçültmeye izin verilmez
  - Değişiklikleri görmek için editör sayfasını yenileyin

## API (JSON)

- `api/desks/index.php`
- `api/employees/index.php`
- `api/computers/index.php`
- `api/groups/index.php`
- `api/settings/index.php` (grid ayarı)
- `api/users/index.php` (kullanıcı/rol yönetimi)
- `api/computer_templates/index.php` (şablon ekle/sil, JSON dosyası)

## Veri Modeli (Özet)

- `desks`: masalar (grid_x/grid_y + width/height + group_id)
- `desk_assignments`: masaya çalışan(lar) + bilgisayar atamaları (normalize)
- `employees`: çalışanlar
- `computers`: bilgisayar envanteri
- `desk_groups`: masa grupları + renk
- `users`: uygulama kullanıcıları + roller
- `app_settings`: uygulama ayarları (grid_cols/grid_rows)

## Sorun Giderme

- **401 / Login ekranına yönleniyor**: oturum açılmamış.
- **Şablon ekle/sil çalışmıyor**: `data/computer_templates.json` yazma izni yok olabilir.
- **Grid küçültme hata veriyor**: mevcut masaların kapladığı alanın altına düşmeye çalışıyorsunuz.

## Güvenlik Notları (Öneri)

- Varsayılan şifreleri değiştirin.
- DB kullanıcısı için `GRANT` yetkilerini ve host erişimini mümkün olduğunca daraltın.
- Uygulamayı şirket içi ağda ve mümkünse HTTPS arkasında çalıştırın.

