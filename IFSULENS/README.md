# IFSU Lens — Sistem Peminjaman Alat Lab Multimedia

Aplikasi PHP + MySQL untuk peminjaman kamera/alat Lab Multimedia SMK Informatika Sumedang.
Tiga peran: **Siswa** (mengajukan), **Guru Pembina** (menyetujui), **Admin Lab** (serah terima & pengembalian).


## Pengaturan akun (siswa, guru, admin)
Ikon ⚙️ di pojok kanan atas semua dashboard membuka halaman `settings.php`:
- **Tema**: Terang / Gelap / Otomatis (ikut perangkat).
- **Bahasa**: English / Bahasa Indonesia. Tersimpan per akun dan berlaku di semua halaman (halaman login/katalog punya tombol cepat 🌐 dan 🌙 yang disimpan di cookie).
- **Foto profil**: unggah JPG/PNG/WEBP (maks. 3 MB, dipotong persegi, diproses ulang dengan GD sehingga aman), atau hapus.
- **Ganti password**: wajib memasukkan password lama, minimal 8 karakter, harus berbeda dari yang lama, ada batas percobaan salah. Lupa password: admin menekan *Reset PW* di Kelola Pengguna.

Terjemahan ada di `includes/lang/id.php` (kunci = teks English, nilai = Indonesia; `%s` = bagian dinamis). Teks yang belum ada di kamus tampil dalam English; data dari database (nama alat, kategori, catatan) sengaja tidak diterjemahkan. Untuk menambah teks baru cukup tambah satu baris di file itu.

## Alur peminjaman
Siswa mengajukan → Guru menyetujui/menolak → Admin serah terima (kartu pelajar ditahan) → Admin memproses pengembalian (kondisi dicek **per alat**).
Siswa dapat membatalkan pengajuan selama masih *pending*. Status `overdue` otomatis terpasang saat halaman dibuka.

## Aturan ketersediaan alat
- Alat berstatus *maintenance* tidak bisa dipinjam.
- Jadwal approved/borrowed yang beririsan = bentrok (dicek saat mengajukan **dan** saat guru menyetujui, di dalam transaksi database).
- Alat *overdue* tidak tersedia sampai dikembalikan.
- Durasi maksimal & aturan lain ada di `config.php` (`BORROW_MAX_DAYS`, dll).

## Struktur folder
```
config.php            koneksi DB, zona waktu, session, header keamanan
includes/helpers.php  e(), CSRF, flash, login/guard role, upload aman, pagination
includes/borrowing.php  logika inti: ketersediaan, ajukan, setujui, serah terima, kembali
index.php login.php register.php logout.php letter.php
settings.php set_pref.php   pengaturan akun (tema, bahasa, foto, password)
includes/i18n.php includes/lang/id.php   preferensi tampilan & penerjemah
student/ teacher/ admin/    halaman per peran (+ student/availability.php, receipt.php)
assets/css  assets/js  assets/vendor   (CSS/JS dipisah dari PHP; Chart.js lokal, tanpa CDN)
database/schema.sql (instalasi baru)  database/migration.sql (DB lama)  database/migration_v2_settings.sql
uploads/equipment, uploads/avatars (publik)  uploads/letters (privat, lewat letter.php)
```

## Ringkasan keamanan
- Semua aksi ubah-data memakai **POST + token CSRF** (hapus/ubah status lewat link GET sudah dihapus).
- Slip peminjaman & surat izin hanya bisa dibuka pemiliknya, guru, dan admin.
- Upload: cek MIME asli, ukuran, nama acak; folder `uploads/letters` tertutup (`.htaccess`) dan folder upload tidak mengeksekusi PHP.
- Login: `session_regenerate_id`, batas percobaan gagal (5x / 15 menit), cookie `HttpOnly` + `SameSite`.
- Role & status akun dibaca ulang dari database di tiap request (akun nonaktif langsung keluar).
- Output di-escape; error database tidak ditampilkan ke pengguna (masuk log server).
- Ganti password memverifikasi password lama dan memperbarui ID sesi; foto profil divalidasi MIME + dire-encode (tidak ada file asli yang disimpan); `set_pref.php` hanya menerima redirect ke path lokal.
- Akun dinonaktifkan, bukan dihapus, sehingga riwayat peminjaman aman.

## Sebelum dipakai sungguhan
- Ganti/hapus akun demo, gunakan user database khusus, aktifkan HTTPS.
- Pastikan Apache mengizinkan `.htaccess` (`AllowOverride All`) agar `uploads/letters` benar-benar tertutup.
