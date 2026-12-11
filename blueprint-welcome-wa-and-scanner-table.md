# Blueprint Pengembangan: Perbaikan UI `/scan`, Auto Welcome Message WA, & Akses Denah Meja Petugas Scanner

**Aplikasi:** Guest Information & Tracking Application (GITA)  
**Stack:** Laravel 13, PHP 8.3, Filament v3, Livewire v3, MySQL  
**Author / Attribution:** AAA-05 (2026)  

---

## 1. Ruang Lingkup & Tujuan

1. **Perbaikan UI Modal Konfirmasi `/scan`:** Menghapus elemen duplikat tombol `Batalkan Check-In` sehingga tata letak tombol footer modal kembali bersih dan konsisten.
2. **Auto Welcome Message via WhatsApp API (Per Event):** Mengirimkan pesan selamat datang secara otomatis melalui integrasi WhatsApp API yang sudah ada setiap kali tamu berhasil check-in (QR Scan, Walk-In, maupun Pendamping) dengan nomor HP yang valid—dikendalikan melalui toggle dan template khusus pada masing-masing acara di `/events`.
3. **Akses Terbatas `/denah-meja` untuk Petugas Scanner (`register`):** Membuka akses halaman `/denah-meja` bagi role `register` agar dapat melihat denah kursi dan mengelola plotting tamu (menempatkan/mengeluarkan tamu dari meja), sambil mengunci penuh seluruh fitur perubahan tata letak/posisi meja khusus untuk `admin`.

---

## 2. Perbaikan Bug UI: Duplikat Tombol `Batalkan Check-In` di `/scan`

* **File Target:** `resources/views/scan.blade.php`
* **Masalah:** Di footer modal konfirmasi tamu yang sudah check-in, terdapat dua elemen `Batalkan Check-In` (satu tombol baru bergaya *outline* merah, dan satu tombol teks lama di sebelah kanannya).
* **Perbaikan:**
  1. Hapus elemen tombol `Batalkan Check-In` lama/duplikat yang tersisa di dalam footer modal konfirmasi.
  2. Pastikan hanya ada **1 tombol** `Batalkan Check-In` (terhubung ke modal konfirmasi pembatalan baru `CheckInCancellationService`), berdampingan rapi dengan tombol **Konfirmasi & Check-In** dan tombol **Batal** (tutup modal).
  3. Pertahankan seluruh styling menggunakan CSS eksplisit `html:not(.dark)` dan `html.dark`.

---

## 3. Fitur Auto Welcome Message via WhatsApp API (Per Event)

### A. Perubahan Skema Database
Buat migrasi baru `add_welcome_wa_fields_to_events_and_guests_table`:

| Tabel | Kolom | Tipe Data | Default / Constraint | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `events` | `auto_welcome_wa` | `boolean` | `default(false)` | Saklar aktif/nonaktif pesan selamat datang otomatis per acara. |
| `events` | `wa_welcome_template` | `text` | `nullable` | Template isi pesan selamat datang khusus untuk acara tersebut. |
| `guests` | `welcome_wa_sent_at` | `timestamp` | `nullable` | Penanda waktu pengiriman Welcome WA (guard anti-kirim ganda). |

### B. Pembaruan Model (`Event` & `Guest`)
* **`App\Models\Event`:**
  * Tambahkan `auto_welcome_wa` (cast `boolean`) dan `wa_welcome_template` ke `$fillable` dan `$casts`.
  * Tambahkan helper `getDefaultWelcomeTemplate(): string` sebagai nilai bawaan apabila template belum diisi, contoh:
    ```text
    Selamat datang *{nama}* di acara *{acara}*!
    Silakan menuju *{meja}*. Terima kasih atas kehadiran Anda.
    ```
* **`App\Models\Guest`:**
  * Tambahkan `welcome_wa_sent_at` (cast `datetime`) ke `$fillable` dan `$casts`.

### C. Pengaturan di Menu `/events` (`EventResource.php`)
Tambahkan section atau blok pengaturan **"Pesan Selamat Datang Otomatis (WhatsApp API)"** pada form Create/Edit Acara:
1. **Toggle `auto_welcome_wa`:** Label *"Aktifkan Welcome Message Otomatis Saat Check-In"*, helper text: *"Pesan otomatis dikirim melalui WhatsApp API saat tamu berhasil check-in dan memiliki nomor HP valid."*
2. **Textarea `wa_welcome_template`:** Label *"Template Welcome Message"*, tampil/aktif (atau opsional selalu tampil dengan `visible(fn (Get $get) => $get('auto_welcome_wa'))`), dilengkapi helper text daftar variabel dinamis yang didukung:
   * `{nama}` — Nama Tamu
   * `{acara}` — Nama Acara
   * `{meja}` — Nama Meja (fallback: `"Meja belum ditentukan"` jika belum diplot)
   * `{pengundang}` — Nama Tenant / Pengundang
   * `{pax}` — Total jumlah kehadiran riil (Dewasa + Anak)

### D. Arsitektur Pengiriman (Non-Blocking & Anti-Spam)
1. **Validasi Nomor HP:**
   * Normalisasi nomor HP (hapus spasi/tanda baca, ubah awalan `08` menjadi `628` mengikuti helper normalisasi WA yang sudah ada di proyek).
   * Dianggap **valid** hanya jika nomor tidak kosong dan berupa angka dengan panjang minimal 10–15 digit setelah normalisasi. Jika kosong atau tidak valid, lewati pengiriman tanpa memunculkan error ke petugas scanner.
2. **Background Job (`App\Jobs\SendWelcomeWhatsAppJob`):**
   * Inspeksi service/integrasi WhatsApp API yang sudah dipakai proyek saat ini (misalnya pada fitur kirim undangan WA/Gateway), lalu gunakan service/konfigurasi yang sama di dalam Job ini.
   * Pengiriman dijalankan secara **asynchronous (Queue)** via `dispatch()->afterCommit()` agar transaksi check-in di `/scan` tetap instan dan tidak macet apabila API WA sedang lambat atau *timeout*.
   * Di dalam `handle()`:
     * Muat ulang model `Guest` beserta relasi `event`, `table`, dan `tenant`.
     * Cek ulang `event->auto_welcome_wa === true`, nomor HP valid, dan `welcome_wa_sent_at === null`.
     * Render template pesan dengan mengganti placeholder `{nama}`, `{acara}`, `{meja}`, `{pengundang}`, `{pax}`.
     * Kirim pesan via WhatsApp API; jika berhasil, simpan `welcome_wa_sent_at = now()` dan catat ke `ActivityLog`.
     * Jika gagal (network/API error), catat di `Log::warning()` / `ActivityLog` tanpa merusak status check-in tamu.
3. **Titik Pemicu di `ScanController`:**
   * **`submit()` (Scan QR — Skenario 1, 2, & 3):**
     * Picu `SendWelcomeWhatsAppJob::dispatch($guest->id)->afterCommit()` untuk Tamu Utama **hanya jika** `welcome_wa_sent_at === null`.
     * Jika pada saat yang sama tercipta baris **Tamu Pendamping** baru dan nomor HP pendamping diisi secara valid, picu juga `SendWelcomeWhatsAppJob::dispatch($companion->id)->afterCommit()`.
   * **`walkIn()` (Mode 1 Walk-In Baru & Mode 2 Pendamping):**
     * Picu `SendWelcomeWhatsAppJob::dispatch($newGuest->id)->afterCommit()` apabila nomor HP valid.
4. **Guard Anti Kirim Ganda:**
   * Apabila petugas membuka ulang modal tamu yang sudah check-in untuk mengoreksi meja/jumlah orang, `welcome_wa_sent_at` sudah terisi sehingga pesan selamat datang **tidak terkirim ulang**.
   * Saat terjadi `Undo Check-In` (`CheckInCancellationService`), biarkan `welcome_wa_sent_at` tetap tersimpan agar tamu tidak menerima spam pesan berkali-kali jika petugas salah klik batal lalu check-in ulang.

---

## 4. Akses Terbatas `/denah-meja` untuk Petugas Scanner (`register`)

### A. Matriks Hak Akses (RBAC)

| Fitur / Aksi pada `/denah-meja` | Admin (`admin`) | Petugas Scan (`register`) | Tenant (`tenant`) |
| :--- | :---: | :---: | :---: |
| Akses halaman & melihat navigasi `/denah-meja` | Ya | **Ya** | Tidak (`403`) |
| Melihat denah meja, kapasitas kursi, & drawer daftar tamu | Ya | **Ya** | Tidak |
| Menempatkan tamu ke meja (*Plot Tamu*) | Ya | **Ya** | Tidak |
| Memindahkan / mengeluarkan tamu dari meja (*Keluarkan*) | Ya | **Ya** | Tidak |
| Drag-and-drop ubah posisi koordinat meja (`x`, `y`) | Ya | **Tidak (`403`)** | Tidak |
| Tambah / Edit / Hapus Meja & Ubah ukuran/layout kanvas | Ya | **Tidak (`403`)** | Tidak |

### B. Perubahan Backend (`TableMapping.php` & Middleware)
1. **Akses Halaman & Navigasi:**
   * Perbarui `canAccess()` / `shouldRegisterNavigation()` pada `App\Filament\Pages\TableMapping` serta middleware rute (jika ada di `CheckRoleAccess.php`) agar mengizinkan `in_array($user->role, ['admin', 'register'], true)` dan tetap memblokir `tenant`.
   * Tambahkan computed property / variable view `$canManageLayout` yang bernilai `true` **hanya** jika `auth()->user()?->role === 'admin'`.
2. **Guard Backend pada Method Layout:**
   * Pada setiap method Livewire yang mengubah struktur atau posisi meja (misalnya simpan koordinat drag-and-drop `updateTablePosition`, tambah meja, edit meja, hapus meja, reset/ubah ukuran denah), tambahkan guard eksplisit di baris pertama:
     ```php
     abort_unless(auth()->user()?->role === 'admin', 403, 'Hanya Admin yang dapat mengubah tata letak meja.');
     ```
   * Pastikan method pengelolaan tamu di meja (plotting tamu ke meja, memindahkan tamu antar meja, mengeluarkan tamu dari meja) tetap dapat dijalankan oleh `admin` dan `register` (tetap mengikuti sinkronisasi otomatis `companions()` saat meja Tamu Utama berubah).

### C. Perubahan Frontend (`table-mapping.blade.php`)
1. **Kunci Drag-and-Drop untuk `register`:**
   * Oper flag `canManageLayout` ke script Alpine/JS di `table-mapping.blade.php`.
   * Jika `canManageLayout === false`:
     * Nonaktifkan event *drag/pointerdown* pemindahan posisi meja; ubah kursor meja menjadi `pointer` (klik untuk buka drawer daftar tamu), bukan `grab`/`move`.
     * Sembunyikan seluruh tombol/toolbar pengeditan layout (**Tambah Meja**, **Edit Meja**, **Hapus Meja**, **Simpan Posisi / Mode Edit Denah**).
     * Tampilkan badge/info halus di header denah (misal: *"Mode Plotting Tamu — Tata letak meja dikunci"*).
2. **Pertahankan Drawer Manajemen Tamu:**
   * Drawer **"Daftar Tamu di Meja"** beserta dropdown **"Plot Tamu ke Meja Ini"** dan tombol **"Keluarkan"** tetap aktif penuh untuk `register`.
   * Pastikan seluruh elemen baru memakai CSS eksplisit `html:not(.dark)` dan `html.dark`.

---

## 5. Rencana Verifikasi & Pengujian

1. **Automated Feature Tests (`WelcomeWhatsAppAndScannerTableTest`):**
   * **UI `/scan`:** Memastikan tombol `Batalkan Check-In` hanya dirender satu kali di modal konfirmasi.
   * **Auto Welcome WA (Aktif + HP Valid):** Menggunakan `Queue::fake()`, verifikasi `SendWelcomeWhatsAppJob` di-dispatch saat check-in QR, pendamping baru dengan HP valid, dan Walk-In, lalu verifikasi `welcome_wa_sent_at` terisi saat job dieksekusi serta placeholder template terganti dengan benar.
   * **Auto Welcome WA (Guardrails):** Verifikasi job **tidak** di-dispatch apabila `auto_welcome_wa = false`, nomor HP kosong/tidak valid, atau `welcome_wa_sent_at` sudah terisi (re-scan / edit data).
   * **RBAC `/denah-meja` (`register`):**
     * User `register` dapat mengakses `/denah-meja` (`200 OK`) dan berhasil menempatkan/mengeluarkan tamu pada meja.
     * User `register` mendapat `403 Forbidden` saat mencoba memanggil method ubah posisi/tambah/edit/hapus meja.
     * User `tenant` tetap ditolak (`403 Forbidden`) mengakses `/denah-meja`.
2. **Code Style & Cache Hygiene (`project-standards.md`):**
   * Jalankan `vendor/bin/pint --test`, `php artisan test --compact`, dan `php artisan optimize:clear` (tanpa `config:cache`/`route:cache`).
   * **Catatan Queue Worker:** Pastikan `QUEUE_CONNECTION` di `.env` dan service worker (Supervisor/systemd) aktif bila memakai `database`/`redis`; jika proyek saat ini berjalan dengan `sync` atau tanpa worker aktif, inspeksi terlebih dahulu `.env` dan informasikan konfigurasinya sebelum eksekusi.