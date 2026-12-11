# Blueprint Arsitektur: Manajemen Tamu Pendamping (Single Parent QR & Split Quota)

**Aplikasi:** Guest Information & Tracking Application (GITA)  
**Stack:** Laravel 13, PHP 8.3, Filament v3, Livewire v3, MySQL  
**Author / Attribution:** AAA-05 (2026)  

---

## 1. Tujuan & Prinsip Desain

Mengakomodir pencatatan **Tamu Pendamping** sebagai baris mandiri di daftar tamu dan laporan akhir kehadiran, **tanpa menerbitkan QR Code baru** dan **tanpa melebihi kuota kursi meja** yang telah ditetapkan (contoh: 1 meja = 10 kursi untuk 5 undangan × 2 dewasa).

### Prinsip Teknis Utama
1. **Satu QR Unik per Undangan Induk:** Kolom `qr_code` (UUID) hanya dimiliki oleh **Tamu Utama** agar proses pemindaian di `/scan` tidak mengalami ambiguitas *duplicate key*.
2. **Relasi Self-Referencing (`parent_guest_id`):** Tamu pendamping disimpan sebagai record baru di tabel `guests` dengan `parent_guest_id` mengarah ke `id` Tamu Utama, `qr_code = NULL`, serta mewarisi `event_id`, `tenant_id` (pengundang), dan `table_id` (meja) dari Tamu Utama.
3. **Transfer Kuota (Zero-Sum Seat Allocation):** Setiap pemecahan tamu pendamping otomatis mengurangi kuota rencana Tamu Utama sebesar `1` dan memindahkannya ke baris Pendamping, sehingga total okupansi kursi meja (`SUM` seluruh tamu pada `table_id`) tetap presisi (misal `10 / 10`).
4. **Opt-In di Lapangan:** Kolom nama pendamping bersifat opsional agar tidak memperlambat antrean registrasi apabila pasangan (suami/istri) hanya ingin mencatatkan satu nama saja.

---

## 2. Perubahan Skema Database & Model

### A. Migrasi Tabel `guests`
Buat migrasi baru `add_parent_guest_id_to_guests_table`:

| Kolom | Tipe Data | Constraint / Default | Keterangan |
| :--- | :--- | :--- | :--- |
| `parent_guest_id` | `foreignId` (nullable) | `constrained('guests')->nullOnDelete()`, `index()` | Referensi ke `id` Tamu Utama. `NULL` jika tamu utama. |
| `qr_code` | `string` (nullable) | `unique()` (diubah menjadi `nullable`) | Diisi UUID untuk Tamu Utama; `NULL` untuk Tamu Pendamping. |

> **Catatan Implementasi:** Pertahankan kolom status pengiriman WhatsApp (`wa_sent_at` / kolom terkait) tetap `NULL` pada baris pendamping agar tidak memicu badge palsu atau pengiriman WA ganda.

### B. Pembaruan Model `App\Models\Guest`
1. **Pengaman `boot()`:** Kecualikan pembuatan UUID otomatis (`Str::uuid()`) apabila `parent_guest_id` terisi agar `qr_code` pendamping tetap `NULL`.
2. **Pengaman Route Binding (`resolveRouteBinding`):** Karena `getRouteKeyName()` mengembalikan `'qr_code'`, tambahkan fallback pencarian berdasarkan `id` apabila nilai binding merupakan ID numerik atau record tidak ditemukan via `qr_code`, sehingga halaman Edit pada `/guests` tetap dapat dibuka untuk baris pendamping yang memiliki `qr_code = NULL`.
3. **Relasi & Helper Methods:**

```php
// Relasi ke Tamu Utama (Induk)
public function parentGuest(): BelongsTo
{
    return $this->belongsTo(self::class, 'parent_guest_id');
}

// Relasi ke Daftar Pendamping (Anak)
public function companions(): HasMany
{
    return $this->hasMany(self::class, 'parent_guest_id');
}

// Helper pengecekan peran tamu
public function isCompanion(): bool
{
    return ! is_null($this->parent_guest_id);
}

// Helper QR efektif (mengembalikan QR sendiri atau QR induknya)
public function getEffectiveQrCode(): ?string
{
    return $this->qr_code ?? $this->parentGuest?->qr_code;
}
```

---

## 3. Matriks Logika Bisnis: 3 Skenario Lapangan

Asumsi contoh kasus: **Budi Santoso** (Tamu Utama) memiliki kuota rencana **2 Dewasa, 0 Anak** di **Meja A** (kapasitas 10 kursi).

| Skenario | Kondisi Lapangan | Aksi Petugas di `/scan` | Perubahan Data di Database (`guests`) | Dampak Kuota Meja A |
| :--- | :--- | :--- | :--- | :--- |
| **1. Datang Bersamaan + Catat Nama Pendamping** | Budi datang bersama rekan (Andi) dan bersedia dicatat kedua namanya. | Scan QR Budi -> Isi **Nama Pendamping**: `Andi Wijaya` -> Klik **Konfirmasi Check-In**. | 1. **Budi (Induk):** Kuota rencana `2 -> 1` dewasa; Realisasi hadir = `1` dewasa.<br>2. **Andi (Pendamping):** Baris baru (`parent_guest_id = Budi.id`, `qr_code = NULL`, `table_id = Meja A`, `tenant_id = Budi.tenant_id`), kuota `1` dewasa, realisasi hadir = `1` dewasa, timestamp & petugas scanner tercatat. | **2 / 10 kursi** (1 Budi + 1 Andi). |
| **2. Datang Terpisah (1 QR Dipakai Bergantian)** | Pukul 19.00 Budi datang sendiri. Pukul 19.30 Andi menyusul memakai gambar QR Budi yang di-forward. | **19.00:** Scan QR Budi -> Input realisasi `1` dewasa (sisa kuota QR Budi = `1`).<br>**19.30:** Scan QR Budi lagi -> Muncul panel *"Sisa Kuota Undangan: 1 Orang"* -> Isi **Nama Pendamping**: `Andi Wijaya` (atau kosongkan jika hanya tambah jumlah). | **19.00:** Budi tercatat hadir `1` dewasa (sisa kuota `1`).<br>**19.30:** Jika nama diisi -> Kuota rencana Budi `2 -> 1`, baris baru **Andi** dibuat dengan realisasi `1` dewasa dan jam check-in `19.30`. Jika nama dikosongkan -> Realisasi Budi bertambah menjadi `2` dewasa. | **1 / 10 kursi** (19.00) -> **2 / 10 kursi** (19.30). |
| **3. Datang Bersamaan + Hanya 1 Nama** | Budi datang bersama istri, tetapi hanya ingin mencatatkan nama Budi saja. | Scan QR Budi -> **Kosongkan** kolom Nama Pendamping -> Konfirmasi realisasi `2` dewasa. | Tidak ada pemecahan baris. **Budi (Induk)** tetap 1 baris tunggal dengan kuota rencana `2` dewasa dan realisasi hadir `2` dewasa. | **2 / 10 kursi** (2 pada baris Budi). |

### Aturan Validasi Kuota (Guardrails)
1. **Batas Pemecahan:** Pemecahan pendamping hanya diizinkan apabila sisa kuota rencana undangan induk masih `>= 1` orang (baik saat check-in pertama kali maupun saat check-in susulan pada Skenario 2).
2. **Transaksi Atomik (`DB::transaction`):** Proses pengurangan kuota induk dan pembuatan baris pendamping wajib dibungkus dalam `DB::transaction()` dengan `lockForUpdate()` pada record Tamu Utama untuk mencegah *race condition* apabila dua petugas memindai QR yang sama secara bersamaan.
3. **Pencegahan Over-Capacity Meja:** Karena kuota pendamping diambil dari kuota rencana Tamu Utama (bukan menambah kuota baru), okupansi meja tidak pernah bertambah secara tidak sah.

---

## 4. Desain Antarmuka & Alur `/scan` (`scan.blade.php`)

> **Aturan Styling:** Wajib menggunakan class CSS eksplisit pada blok `<style>` dengan dukungan `html:not(.dark)` dan `html.dark` (dilarang memakai class Tailwind yang belum terkompilasi).

### A. Panel Konfirmasi Scan QR (Saat QR Induk Dipindai)
1. **Kondisi Belum Check-In (Kuota Rencana `>= 2`):**
   * Tampilkan informasi Tamu Utama (Nama, Pengundang, Meja, Kuota Rencana).
   * Tampilkan input realisasi jumlah hadir (Dewasa / Anak).
   * Tampilkan blok opsional **"Pecah Nama Pendamping (Opsional)"**:
     * Input teks: `Nama Lengkap Pendamping` (placeholder: *Kosongkan jika hanya 1 nama*).
     * Keterangan mikro: *"Otomatis memindahkan 1 jatah kursi dari undangan ini ke baris laporan terpisah."*
2. **Kondisi Sudah Check-In Sebagian (Skenario 2 — Sisa Kuota Undangan `> 0`):**
   * Ubah banner status dari *"Sudah Check-In"* menjadi banner informatif biru/amber:
     **"Tamu Utama Sudah Hadir (`X` dari `Y` Kuota) — Tersisa `Z` Kuota Kursi"**.
   * Sediakan dua aksi cepat dalam satu kartu:
     * **Opsi A (Catat Nama Pendamping):** Input `Nama Pendamping` + tombol **Check-In Pendamping (1 Kursi)**.
     * **Opsi B (Tanpa Nama Baru):** Tombol **Tambah +1 Kehadiran ke Tamu Utama**.
3. **Kondisi Kuota Undangan Habis (Realisasi `>=` Kuota Rencana):**
   * Tampilkan peringatan **"Kuota Undangan Penuh (`Y`/`Y` Kursi Terpakai)"** agar QR tidak disalahgunakan melebihi jatah meja.

### B. Modal `+ Tamu Walk-In` (Penambahan Manual Tanpa Scan QR)
Tambahkan opsi radio/toggle di bagian atas modal Walk-In:
* **Mode 1: Tamu Walk-In Baru** (perilaku yang sudah ada saat ini).
* **Mode 2: Pendamping dari Tamu Terdaftar**
  * Dropdown pencarian **Pilih Tamu Utama** (hanya menampilkan tamu utama yang masih memiliki sisa kuota rencana `>= 1`, menampilkan info `[Nama] — [Meja] (Sisa: X kursi)`).
  * Saat Tamu Utama dipilih, dropdown **Acara**, **Pengundang**, dan **Meja** otomatis terkunci mengikuti Tamu Utama, dan kuota rencana Tamu Utama otomatis dipotong `1` saat disimpan.

---

## 5. Penyesuaian Admin Panel & Laporan

### A. Daftar Tamu (`app/Filament/Resources/GuestResource.php`)
1. **Kolom Nama Tamu:** Jika `isCompanion()` bernilai `true`, tampilkan sub-label / badge netral di bawah nama:  
   `↳ Pendamping dari: [Nama Tamu Utama]`
2. **Kolom QR Code (UUID) & Aksi `Preview QR`:**
   * Pada baris pendamping, tampilkan label `Mengikuti QR Induk` (atau potongan UUID induk dengan indikator ikon rantai).
   * Klik **Preview QR** pada baris pendamping tetap membuka modal QR milik `parentGuest` disertai keterangan: *"QR Code Bersama (Induk: [Nama Tamu Utama])"*.
   * Sembunyikan aksi kirim undangan WhatsApp mandiri pada baris pendamping agar tidak terjadi pengiriman ganda.
3. **Filter Tabel:** Tambahkan filter **"Jenis Tamu"** (`Semua`, `Tamu Utama`, `Tamu Pendamping`) untuk memudahkan audit panitia.

### B. Denah Meja (`/denah-meja` — `table-mapping.blade.php`)
* Perhitungan kursi terisi pada setiap meja (`Terisi X / 10`) otomatis menjumlahkan seluruh record di `table_id` tersebut (baik Tamu Utama maupun Tamu Pendamping).
* Pada drawer **"Daftar Tamu di Meja"**, baris tamu pendamping menampilkan indikator `Pendamping: [Nama Induk]` agar petugas tata letak meja memahami relasi kursinya.
* Jika Tamu Utama dipindahkan mejanya (`table_id` berubah) lewat `/denah-meja` atau `GuestResource`, sistem otomatis ikut memindahkan seluruh `companions()`-nya ke meja baru tersebut agar satu kelompok undangan tidak terpisah meja.

### C. Cetak Laporan Lengkap
* Tamu pendamping tampil sebagai **baris tersendiri** lengkap dengan:
  * Nama Pendamping + keterangan `(Pendamping: [Nama Tamu Utama])`
  * Pengundang (Tenant) & Nama Meja yang sama
  * Jam Check-in riil & Petugas Scanner yang melayani
* Ringkasan total kehadiran dan okupansi meja di bagian atas/bawah laporan tetap akurat tanpa penghitungan ganda (*double-counting*).

---

## 6. Rencana Verifikasi & Pengujian

1. **Automated Feature Tests (`php artisan test --compact`):**
   * Uji **Skenario 1**: Scan QR induk (kuota 2) + isi nama pendamping -> induk menjadi kuota 1 (hadir 1), pendamping tercipta (kuota 1, hadir 1, `parent_guest_id` terisi, `qr_code` null), total kursi meja = 2.
   * Uji **Skenario 2**: Scan pertama (hadir 1 dari 2) -> scan kedua dengan QR sama + isi nama pendamping -> pendamping tercipta dengan timestamp kedua, total kursi meja = 2.
   * Uji **Skenario 3**: Scan QR induk (kuota 2) tanpa nama pendamping -> tidak ada baris anak, induk tercatat hadir 2, total kursi meja = 2.
   * Uji **Guardrail**: Scan saat kuota undangan sudah penuh ditolak; pemindahan meja induk otomatis memindahkan meja pendamping.
2. **Code Style & Cache Hygiene:**
   * Jalankan `vendor/bin/pint --test` dan `php artisan optimize:clear` (tanpa `config:cache` / `route:cache` sesuai `project-standards.md`).
3. **Uji Visual Browser (Dark Mode & Light Mode):**
   * Verifikasi tampilan kartu konfirmasi di `/scan`, modal Walk-In mode pendamping, tabel `/guests`, dan drawer `/denah-meja`.