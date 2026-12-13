# HydroLog

Sistem monitoring dan marketplace hidroponik berbasis **PHP dan MySQL**: petani mengelola tanaman, instalasi, batch tanam, panen, bahan, dan monitoring nutrisi (pH & PPM), sedangkan pelanggan dapat melihat katalog hasil panen, memesan, dan menelusuri riwayat produksinya (*traceability*).

## Daftar Isi

- [Fitur](#fitur)
- [Teknologi yang Digunakan](#teknologi-yang-digunakan)
- [Prasyarat](#prasyarat)
- [Instalasi](#instalasi)
- [Menjalankan Aplikasi](#menjalankan-aplikasi)
- [Akun Demo](#akun-demo)
- [Cara Penggunaan](#cara-penggunaan)
- [Monetisasi & Paket](#monetisasi--paket)
- [Struktur Proyek](#struktur-proyek)
- [Keamanan](#keamanan)
- [Troubleshooting](#troubleshooting)

## Fitur

- **Autentikasi & role** — registrasi dan login dengan hak akses per role: `admin`, `petani`, dan `pelanggan`. Mitra petani baru berstatus verifikasi dan diaktifkan oleh admin.
- **Dashboard petani** — ringkasan batch berjalan, instalasi, jenis tanaman, dan hasil panen.
- **Pengelolaan hidroponik** — data tanaman, sistem & instalasi kebun, batch tanam (semai → tanam → estimasi panen), panen, inventaris bahan beserta pemakaiannya, serta pencatatan hama/penyakit dan serangannya.
- **Monitoring nutrisi** — pencatatan dan riwayat pH, PPM, dan suhu air per batch.
- **Katalog & pemesanan pelanggan** — pelanggan melihat lot hasil panen mitra aktif (termasuk harga per kg dan sisa stok), memesan berdasarkan berat (kg), serta menerima notifikasi.
- **Traceability** — pelanggan dapat menelusuri asal-usul produk dari batch tanam sampai panen.
- **Pesanan & komplain** — pengelolaan pesanan, status penyelesaian, dan tanggapan komplain bagi petani/admin.
- **Laporan bulanan** — rekap kegiatan dan transaksi bulanan.
- **Admin platform** — pengelolaan pelanggan, mitra petani, verifikasi mitra, pesanan, dan komplain.

## Teknologi yang Digunakan

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8.1+ (MySQLi, prepared statements) |
| Database | MySQL 8 / MariaDB |
| Frontend | CSS kustom (`assets/css/style.css`), font Inter |
| Server lokal | Laragon/Apache atau PHP built-in server |

Tidak ada dependensi Composer — aplikasi bisa langsung dijalankan setelah database terpasang.

## Prasyarat

- PHP 8.1 atau lebih baru dengan ekstensi **MySQLi**
- MySQL 8 atau MariaDB
- Apache/Laragon **atau** PHP built-in server

## Instalasi

### 1. Clone repository

```sh
git clone https://github.com/Galihh-Cloud/hidrolog.git
```

> Di Laragon, clone ke folder `C:\laragon\www\hydrolog` agar bisa diakses lewat virtual host bawaan.

### 2. Buat dan impor database

1. Buat database MySQL kosong bernama **`hydrolog`**.
2. Impor file **`hydrolog.sql`** yang ada di root proyek (skema 21 tabel + data demo: 1 admin, 3 petani, 2 pelanggan, serta contoh tanaman, instalasi, batch, panen, dan bahan).

```sh
mysql -u root -p -e "CREATE DATABASE hydrolog;"
mysql -u root -p hydrolog < hydrolog.sql
```

### 3. Atur koneksi database

Sesuaikan kredensial pada `config/koneksi.php` bila server MySQL kamu berbeda dari default Laragon:

```php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "hydrolog";
```

Di file yang sama juga terdapat konstanta monetisasi platform (lihat bagian [Monetisasi & Paket](#monetisasi--paket)).

### 4. Pastikan folder upload bisa ditulis

Foto tanaman, foto profil, dan bukti paket Pro disimpan di `assets/images/` — pastikan PHP dapat menulis ke folder tersebut.

## Menjalankan Aplikasi

**Lewat Laragon:** nyalakan Apache + MySQL, lalu buka proyek di `http://localhost/hydrolog/` (atau virtual host-nya, mis. `http://hydrolog.test`).

**Lewat PHP built-in server** (MySQL harus berjalan):

```sh
php -S 127.0.0.1:8000
```

Lalu buka **http://127.0.0.1:8000/** di browser. Halaman `/` akan mengalihkan pengguna sesuai role: pelanggan ke portal pelanggan, admin/petani ke dashboard.

## Akun Demo

Data demo pada `hydrolog.sql` berisi akun berikut (password disimpan sebagai hash bcrypt):

| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Pelanggan | `pelanggan` | `pelanggan123` |
| Petani | `petani` | *tidak tercatat di dump* — buat akun petani baru lewat halaman **Register**, lalu aktifkan dari halaman admin (*Data Petani → verifikasi mitra*) |

Akun demo lain yang ikut terimpor: `ameliaatirta_` (pelanggan) dan `salmahidroponik` (petani, status `pending_mitra`).

> ⚠️ Ganti kata sandi akun demo sebelum aplikasi digunakan di lingkungan bersama atau produksi.

## Cara Penggunaan

1. **Petani** mendaftar lewat *Register* (nama kebun, kontak/WhatsApp, alamat kebun) dan menunggu verifikasi admin, kemudian mengelola kebunnya: *Data Tanaman*, *Sistem & Instalasi Kebun*, *Batch Tanam*, *Panen*, *Bahan & Pemakaian*, *Monitoring Nutrisi*, dan *Hama & Penyakit*.
2. **Petani** mencatat hasil panen per batch — lot panen inilah yang tampil di katalog pelanggan. Pastikan `harga_per_kg` terisi (> 0); lot tanpa harga tampil sebagai “Harga Belum Ditentukan” dan tidak bisa dipesan.
3. **Pelanggan** membuka *Katalog*, memilih lot yang tersedia, mengisi jumlah berat (kg), lalu memesan. Pesanan masuk ke halaman petani/admin untuk diproses sampai selesai.
4. **Pelanggan** dapat mengajukan komplain dari halaman pesanannya dan menelusuri asal produk lewat menu *Traceability*; notifikasi perubahan status muncul di menu *Notifikasi*.
5. **Admin** memverifikasi mitra petani, mengelola data pelanggan, memantau pesanan & komplain, serta melihat pendapatan platform (biaya layanan dan komisi).

## Monetisasi & Paket

Konstanta monetisasi diatur di `config/koneksi.php`:

| Konstanta | Nilai | Keterangan |
|---|---|---|
| `BIAYA_ADMIN_PER_TRANSAKSI` | Rp2.000 | Biaya layanan platform per kg pada pemesanan pelanggan |
| `PERSEN_KOMISI_PLATFORM` | 5% | Komisi platform dari omzet petani |
| `HARGA_PAKET_PRO_BULANAN` | Rp49.000 | Harga Paket Pro petani per bulan |
| `BATAS_INSTALASI_GRATIS` | 5 | Maksimal instalasi untuk paket Gratis |

## Struktur Proyek

```text
hydrolog/
├── index.php                  # Redirect awal sesuai role yang login
├── auth/
│   ├── login.php              # Login semua role
│   ├── register.php           # Registrasi (petani mitra menunggu verifikasi)
│   ├── logout.php
│   └── role_guard.php         # Pembatasan akses per role + navigasi aplikasi
├── config/
│   ├── koneksi.php            # Koneksi MySQLi, konstanta monetisasi, error handler
│   └── pelanggan_helper.php   # Helper profil/CSRF portal pelanggan
├── pages/
│   ├── dashboard.php          # Dashboard admin & petani
│   ├── tanaman.php            # Data tanaman
│   ├── instalasi.php          # Instalasi kebun
│   ├── sistem.php             # Sistem hidroponik
│   ├── batch.php              # Batch tanam
│   ├── panen.php              # Hasil panen (lot untuk katalog)
│   ├── bahan.php              # Inventaris bahan
│   ├── pemakaian.php          # Pemakaian bahan
│   ├── monitoring.php         # Monitoring nutrisi (pH/PPM/suhu)
│   ├── hama.php               # Hama, penyakit & serangannya
│   ├── pesanan.php            # Pesanan & komplain (petani/admin)
│   ├── laporan_bulanan.php    # Laporan bulanan petani
│   ├── petani_admin.php       # Verifikasi & data mitra (admin)
│   ├── pelanggan_admin.php    # Data pelanggan (admin)
│   ├── profil_petani.php      # Profil kebun petani
│   └── pelanggan*.php         # Portal pelanggan: beranda, katalog, pesanan,
│                              # traceability, notifikasi, profil, bantuan
├── assets/
│   ├── css/style.css          # Tema aplikasi
│   └── images/                # Foto tanaman, profil, maskot, banner
├── hydrolog.sql               # Skema database (21 tabel) + data demo
└── uiux.pen                   # Desain UI/UX (Pen.dev): halaman hi-fi,
                               # wireframe, design system, ER Diagram, bahan tayang
```

## Keamanan

- Kata sandi disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`.
- Query utama memakai prepared statements; input ditampilkan kembali dengan escaping (`htmlspecialchars`).
- Akses halaman dibatasi per role melalui `auth/role_guard.php`; form pelanggan dilindungi token CSRF.
- Form pelanggan memakai transaksi database saat pembuatan pesanan agar stok tidak terhitung ganda.
- Untuk produksi: gunakan HTTPS, ganti seluruh password demo, dan simpan kredensial database di luar repository.

## Troubleshooting

- **“Koneksi database gagal”** — pastikan MySQL berjalan, database `hydrolog` sudah dibuat, `hydrolog.sql` sudah diimpor, dan kredensial di `config/koneksi.php` benar.
- **Login selalu gagal** — pastikan akun demo yang dipakai sesuai tabel di atas, atau buat akun baru lewat *Register*. Akun petani baru harus diverifikasi admin dulu sebelum bisa dipakai penuh.
- **Produk tampil tapi tidak bisa dipesan** — lot panen tersebut belum memiliki harga (`harga_per_kg` = 0) sehingga tombol pesan nonaktif (“Harga Belum Ditentukan”); lengkapi harga pada pencatatan panennya.
- **Stok di katalog tidak berkurang** — stok tersedia adalah berat panen dikurangi total berat pada `detail_penjualan`; periksa apakah pesanan benar-benar tersimpan di halaman *Pesanan*.
- **Foto tidak tampil** — pastikan file fotonya ada di `assets/images/` sesuai nama pada database dan folder tersebut dapat dibaca/diakses web server.
