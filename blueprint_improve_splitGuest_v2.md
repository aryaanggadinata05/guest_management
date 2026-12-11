# Blueprint Pengembangan: Data Pendamping Lengkap & Menu Laporan Web View

**Aplikasi:** Guest Information & Tracking Application (GITA)  
**Stack:** Laravel 13, PHP 8.3, Filament v3, Livewire v3, MySQL  
**Author / Attribution:** AAA-05 (2026)  

---

## 1. Tujuan Pengembangan

1. **Kelengkapan Profil Tamu Pendamping (Opsional):** Menambahkan input **Nomor Handphone**, **Jenis Kelamin**, dan **Catatan Keterangan** saat mencatatkan tamu pendamping di layar `/scan` (baik saat pemindaian QR maupun modal Walk-In Mode 2) serta pada form admin `/guests`.
2. **Keterangan Pendamping Terstruktur di Laporan:** Menampilkan identitas relasi pendamping (`Pendamping dari: [Nama Tamu Utama]`) beserta catatan keterangan pendamping secara jelas pada tabel web view maupun hasil ekspor Excel.
3. **Menu Laporan Web View Interaktif:** Menyediakan halaman khusus **Laporan Kehadiran** di panel admin Filament agar panitia dapat meninjau, memfilter, dan memverifikasi data kehadiran secara langsung di browser (*web view*) sebelum menekan tombol **Export Excel (.xlsx)** atau **Cetak / Print**.

---

## 2. Perubahan Skema Database & Model (`Guest`)

### A. Migrasi Tabel `guests`
Inspeksi terlebih dahulu kolom yang sudah ada pada tabel `guests` (misalnya `phone`, `notes`), lalu buat migrasi baru `add_companion_details_to_guests_table` untuk kolom yang belum tersedia:

| Kolom | Tipe Data | Constraint / Default | Keterangan |
| :--- | :--- | :--- | :--- |
| `phone` | `string(30)` (nullable) | Sudah ada / pastikan `nullable` | Nomor handphone tamu utama maupun pendamping (opsional untuk pendamping). |
| `gender` | `string(20)` (nullable) | `nullable`, default `NULL` | Jenis kelamin tamu (`Laki-laki` / `Perempuan` atau nilai enum/konstanta standar proyek). |
| `notes` / `companion_note` | `text` (nullable) | `nullable`, default `NULL` | Catatan keterangan tambahan (misal: relasi keluarga/rekan, kebutuhan khusus, atau catatan registrasi). |

### B. Pembaruan Model `App\Models\Guest`
* Tambahkan `gender` dan `notes` (atau `companion_note`) ke dalam array `$fillable`.
* Tambahkan *accessor* / *helper* `getCompanionSummaryAttribute()` atau `getReportDescription(): string` untuk menghasilkan teks keterangan laporan yang seragam:
  * Jika `isCompanion() === true`: menggabungkan `"Pendamping dari: {$this->parentGuest?->name}"` dengan isi catatan keterangan (jika diisi), contoh: `Pendamping dari: Ronald Lim — Rekan Kantor`.
  * Jika `isCompanion() === false`: menampilkan catatan tamu utama (jika ada) atau daftar nama pendampingnya (jika memiliki `companions`).

---

## 3. Pembaruan Input Pendamping di `/scan` & Admin Panel

> **Aturan Styling (`project-standards.md`):** Seluruh elemen baru pada `scan.blade.php` dan halaman laporan wajib menggunakan class CSS eksplisit pada blok `<style>` dengan dukungan `html:not(.dark)` dan `html.dark`.

### A. Panel Konfirmasi Scan QR (`/scan` — Skenario 1 & Skenario 2)
Di bawah input **Nama Lengkap Pendamping** (baik saat check-in pertama kali maupun saat check-in susulan sisa kuota), tambahkan grid 2 kolom + 1 baris catatan yang seluruhnya bersifat **opsional**:
1. **Nomor Handphone (Opsional):** Input `tel` (`placeholder: 08xxxxxxxxxx`), otomatis dinormalisasi format angkanya seperti input tamu utama.
2. **Jenis Kelamin (Opsional):** Pilihan `<select>` atau *segmented pill* (`-- Pilih (Opsional) --`, `Laki-laki`, `Perempuan`).
3. **Catatan / Keterangan Pendamping (Opsional):** Input teks singkat (`placeholder: Misal: Istri, Rekan Kerja, VIP Tamu...`).

### B. Modal `+ Tamu Walk-In` (Mode 2: Pendamping Tamu Terdaftar)
Saat pengguna memilih **Mode 2: Pendamping dari Tamu Terdaftar**, tampilkan kolom input yang sama persis:
* **Nama Lengkap Pendamping** *(wajib)*
* **Nomor Handphone** *(opsional)*
* **Jenis Kelamin** *(opsional)*
* **Catatan / Keterangan** *(opsional)*

### C. Backend `ScanController`
* Perbarui validasi pada `submit()` dan `walkIn()` untuk menerima `companion_phone` (`nullable|string|max:30`), `companion_gender` (`nullable|in:Laki-laki,Perempuan`), dan `companion_note` (`nullable|string|max:255`).
* Simpan nilai tersebut ke record pendamping baru di dalam blok `DB::transaction()`.

### D. Form & Tabel `GuestResource` (`/guests`)
* Tambahkan field **Jenis Kelamin** (`Select`: `Laki-laki`, `Perempuan`) dan **Catatan / Keterangan** (`Textarea` / `TextInput`) pada form `Create/Edit Guest` agar admin tetap bisa melengkapi atau mengoreksi data pendamping setelah acara.
* Pada tabel `/guests`, pastikan kolom **Nomor Handphone** menampilkan `-` secara rapi jika kosong pada baris pendamping, dan tambahkan kolom **Jenis Kelamin** serta **Keterangan** (dapat di-*toggle* tampil/sembunyi melalui *column manager* Filament).

---

## 4. Menu Baru: Laporan Kehadiran (Web View + Export Excel)

### A. Registrasi Navigasi & Rute Filament
* Buat Filament Custom Page baru: `App\Filament\Pages\AttendanceReport` dengan view `resources/views/filament/pages/attendance-report.blade.php`.
* Daftarkan di menu navigasi utama dengan label **"Laporan Kehadiran"** (ikon `heroicon-o-document-chart-bar`, berada tepat di bawah grup menu **Daftar Tamu**).
* Pada halaman **Daftar Tamu (`/guests`)**, tambahkan/arahkan tombol sekunder **"Lihat Laporan Web"** menuju halaman **Laporan Kehadiran** ini agar alur kerja panitia menyatu.

### B. Filter Interaktif (Livewire Reactive)
Sediakan bar filter di bagian atas halaman **Laporan Kehadiran**:
1. **Acara (`event_id`):** Default ke acara yang sedang aktif.
2. **Pengundang / Tenant (`tenant_id`):** Semua Pengundang atau per Tenant.
3. **Meja (`table_id`):** Semua Meja atau per Meja tertentu.
4. **Status Kehadiran:** `Semua`, `Sudah Hadir`, `Belum Hadir`.
5. **Jenis Tamu:** `Semua Tamu`, `Tamu Utama Saja`, `Tamu Pendamping Saja`.
6. **Pencarian Cepat:** Nama tamu, nama induk, atau nomor handphone.

### C. Kartu Ringkasan (*KPI Summary Strip*)
Menghitung metrik secara *real-time* sesuai filter yang dipilih:
* **Total Undangan Utama** (jumlah baris `parent_guest_id IS NULL`)
* **Total Tamu Pendamping** (jumlah baris `parent_guest_id IS NOT NULL`)
* **Total Pax Hadir** (`SUM` realisasi Dewasa + Anak)
* **Total Pax Belum Hadir** (sisa kuota rencana yang belum tiba)

### D. Tabel Web View Laporan
Menampilkan daftar lengkap tamu dalam format tabel bersih dan responsif (mendukung Dark & Light Mode) dengan kolom:
1. **No**
2. **Nama Tamu** (disertai badge `Utama` atau `Pendamping`)
3. **Keterangan / Relasi Pendamping** (menampilkan `Pendamping dari: [Nama Tamu Utama]` + catatan keterangan jika ada, atau catatan tamu utama)
4. **No. Handphone**
5. **Jenis Kelamin**
6. **Pengundang (Tenant)**
7. **Meja**
8. **Status & Waktu Check-In**
9. **Hadir (Dewasa / Anak)**
10. **Petugas Scanner**

### E. Tombol Aksi pada Header Halaman Laporan
1. **Export Excel (.xlsx):** Menggunakan logika ekspor lengkap yang sudah ada (dengan parameter filter aktif dari Web View ikut diteruskan ke file Excel, serta menyertakan kolom **Jenis Tamu**, **Jenis Kelamin**, dan **Keterangan Pendamping** di dalam sheet Excel).
2. **Cetak / Print Web View:** Memicu `window.print()` dengan aturan `@media print` yang menyembunyikan sidebar, navbar, dan tombol filter sehingga hasil cetak PDF/kertas langsung rapi.

---

## 5. Rencana Verifikasi & Pengujian

1. **Automated Feature Tests (`php artisan test --compact`):**
   * Uji pembuatan pendamping lewat `/scan` (Skenario 1 & 2) dan Walk-In Mode 2 dengan mengisi `phone`, `gender`, dan `notes`, serta uji saat ketiganya dikosongkan (`null`).
   * Uji akses halaman Web View **Laporan Kehadiran**, pengujian seluruh filter (Acara, Tenant, Meja, Status Hadir, Jenis Tamu), dan verifikasi hasil unduhan **Export Excel** memuat kolom keterangan pendamping, nomor handphone, dan jenis kelamin.
2. **Code Style & Cache Hygiene (`project-standards.md`):**
   * Jalankan `vendor/bin/pint --test`, `php artisan test --compact`, dan `php artisan optimize:clear` (tanpa `config:cache` / `route:cache`).