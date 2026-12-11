# Blueprint Arsitektur: Batalkan Check-In (Undo Check-In) & Auto-Restore Kuota Pendamping

**Aplikasi:** Guest Information & Tracking Application (GITA)  
**Stack:** Laravel 13, PHP 8.3, Filament v3, Livewire v3, MySQL  
**Author / Attribution:** AAA-05 (2026)  

---

## 1. Tujuan & Prinsip Desain

Menyediakan mekanisme pembatalan kehadiran (*Undo Check-In*) yang aman, teraudit, dan menjaga prinsip **Zero-Sum Seat Allocation** sehingga jatah kursi undangan maupun okupansi meja tidak pernah bocor atau hilang saat terjadi kesalahan pemindaian di lapangan.

### Prinsip Teknis & Hak Akses (RBAC)
1. **Hak Akses Ketat:** Fitur **Batalkan Check-In** hanya dapat diakses oleh **Admin** dan **Petugas Scan** (`scanner` / role petugas lapangan sesuai konstanta proyek). Role **Tenant** **dilarang keras** melihat tombol maupun memanggil endpoint pembatalan (wajib mengembalikan `HTTP 403 Forbidden` di lapisan backend).
2. **Transaksi Atomik (`DB::transaction` + `lockForUpdate`):** Seluruh proses penghapusan catatan kehadiran (`attendance`), penghapusan baris pendamping, dan pengembalian kuota rencana ke Tamu Utama wajib berjalan atomik.
3. **Anti Double-Restore:** Pengembalian kuota rencana ke Tamu Utama dipusatkan melalui satu *service* atau pengaman `deleting` event di Model `Guest` agar tidak terjadi penambahan kuota ganda saat baris pendamping dihapus baik lewat tombol **Batalkan Check-In** maupun tombol **Delete** di `/guests`.
4. **Audit Trail Wajib:** Setiap pembatalan check-in (baik induk maupun pendamping) wajib dicatat ke `ActivityLog` lengkap dengan nama petugas, mode pembatalan, dan jumlah kuota yang dikembalikan.

---

## 2. Matriks Logika Bisnis (4 Kondisi Pembatalan)

Asumsi contoh kasus: **Ronald Lim** (Tamu Utama, kuota awal `2` dewasa) sudah *split* dengan pendamping **Raymond** (`1` dewasa). Saat ini Ronald memegang kuota `1` dewasa (Hadir) dan Raymond memegang `1` dewasa (Hadir) di **VIP 2 (`10 / 10`)**.

| Kondisi | Aksi Petugas / Admin | Proses Atomik di Database (`DB::transaction`) | Hasil Akhir & Dampak Meja |
| :--- | :--- | :--- | :--- |
| **1. Batal Check-In Baris Pendamping (`Raymond`)** | Klik **Batalkan Check-In** pada baris Raymond (di `/scan` atau `/guests`) -> Konfirmasi. | 1. Kunci baris `parentGuest` (`Ronald`) dengan `lockForUpdate()`.<br>2. Hapus `attendance` milik Raymond.<br>3. Hapus baris `guests` milik Raymond.<br>4. Kembalikan kuota rencana (`+planned_adults`, `+planned_children`) ke Ronald.<br>5. Catat ke `ActivityLog`. | **Raymond** terhapus. **Ronald** kembali memiliki kuota rencana `2` dewasa (hadir `1`, sisa kuota `1`). Kursi **VIP 2** tetap `10 / 10`. |
| **2A. Batal Check-In Tamu Utama — Opsi A (Batalkan Semua)** | Klik **Batalkan Check-In** pada Ronald -> Pilih **"Batalkan Semua (Tamu Utama + Seluruh Pendamping)"**. | 1. Kunci baris Ronald dengan `lockForUpdate()`.<br>2. Hapus `attendance` milik Ronald.<br>3. Hapus `attendance` & seluruh baris `companions` (Raymond).<br>4. Kembalikan seluruh kuota rencana pendamping ke Ronald.<br>5. Catat ke `ActivityLog`. | **Raymond** terhapus. **Ronald** berstatus *Belum Hadir* dengan kuota rencana utuh `2` dewasa. Kursi **VIP 2** tetap `10 / 10`. |
| **2B. Batal Check-In Tamu Utama — Opsi B (Tamu Utama Saja)** | Klik **Batalkan Check-In** pada Ronald -> Pilih **"Batalkan Tamu Utama Saja (Pendamping Tetap Hadir)"**. | 1. Kunci baris Ronald dengan `lockForUpdate()`.<br>2. Hapus `attendance` milik Ronald saja.<br>3. Biarkan baris & `attendance` Raymond tetap utuh.<br>4. Catat ke `ActivityLog`. | **Ronald** berstatus *Belum Hadir* (kuota `1` dewasa). **Raymond** tetap *Hadir* (`1` dewasa). Kursi **VIP 2** tetap `10 / 10`. |
| **3. Batal Check-In Tamu Utama Tanpa Pendamping** | Klik **Batalkan Check-In** pada tamu biasa -> Konfirmasi. | 1. Hapus `attendance` milik tamu.<br>2. Catat ke `ActivityLog`. | Tamu kembali berstatus *Belum Hadir*. Kuota rencana tidak berubah. |
| **4. Hapus Manual Baris Pendamping via Delete `/guests`** | Admin menghapus baris Raymond langsung lewat tombol **Delete** di `/guests`. | Event `deleting` pada Model `Guest` mendeteksi `isCompanion() === true` -> otomatis mengembalikan `planned_adults` & `planned_children` ke `parentGuest` dalam transaksi. | Kuota rencana **Ronald** otomatis pulih menjadi `2` dewasa tanpa perlu edit manual. |

---

## 3. Arsitektur Backend & Pengaman Model

### A. Service Terpusat: `App\Services\CheckInCancellationService`
Buat service khusus agar logika pembatalan dari `/scan` dan `/guests` 100% seragam:

```php
// Signature method utama
public function cancel(Guest $guest, User $actor, string $mode = 'single'): array
```
* **Parameter `$mode`:**
  * `'single'`: Membatalkan tamu tunggal (jika pendamping -> hapus baris pendamping & pulihkan kuota induk; jika tamu utama -> hapus `attendance` induk saja / **Opsi B**).
  * `'with_companions'`: Khusus Tamu Utama yang memiliki pendamping (**Opsi A**) -> hapus `attendance` induk + hapus seluruh pendamping & pulihkan semua kuota ke induk.
* **Validasi Otorisasi:** Periksa ulang `$actor` adalah `admin` atau `scanner` (bukan `tenant`); jika tidak memenuhi, lempar `AuthorizationException` (`403`).
* **Validasi Status:** Jika tamu tidak memiliki record `attendance` (belum check-in) dan tidak dalam mode `with_companions` dengan pendamping aktif, kembalikan pesan validasi informatif.

### B. Pengaman Model `App\Models\Guest` (`deleting` Hook)
* Tambahkan listener `static::deleting()` pada `Guest::boot()`:
  * Jika `$guest->isCompanion()` bernilai `true` dan `parent_guest_id` valid, sistem mengunci `parentGuest` (`lockForUpdate()`) lalu menambahkan kembali `planned_adults` dan `planned_children` ke `parentGuest`.
  * **Pencegahan Double-Restore:** Karena penghapusan pendamping di dalam `CheckInCancellationService` memanggil `$companion->delete()`, biarkan pengembalian kuota ditangani satu kali secara konsisten di hook `deleting` (atau gunakan *static guard* / flag jika diproses manual) agar kuota tidak pernah terhitung dua kali.

### C. Endpoint Baru di `ScanController` & `routes/web.php`
* Tambahkan rute `POST /scan/cancel-checkin` (nama: `scan.cancel-checkin`, middleware `auth`).
* Method `ScanController::cancelCheckIn(Request $request)`:
  * Guard RBAC: Tolak dengan `403` apabila role user adalah `tenant` (hanya izinkan `admin` dan `scanner`).
  * Validasi input: `guest_id` (`required|integer|exists:guests,id`), `mode` (`nullable|in:single,with_companions`).
  * Panggil `CheckInCancellationService::cancel()`.
  * Kembalikan JSON berisi status sukses, pesan ringkas, dan pembaruan statistik counter `/scan` agar UI langsung ter-refresh tanpa muat ulang halaman.
* Perbarui `ScanController::verify()` agar juga mengembalikan array ringkas `companions` (`id`, `name`, `attended_adults`, `attended_children`, `checked_in_at`) serta `can_cancel_checkin` (boolean berdasarkan role user) untuk memudahkan tampilan di layar `/scan`.

---

## 4. Desain Antarmuka (UI/UX)

> **Aturan Styling (`project-standards.md`):** Wajib menggunakan class CSS eksplisit pada blok `<style>` dengan dukungan `html:not(.dark)` dan `html.dark`.

### A. Halaman `/scan` (`resources/views/scan.blade.php`)
1. **Pada Banner Status *"Sudah Check-In"* (Kuota Penuh maupun Sebagian):**
   * Jika user adalah **Admin** atau **Petugas Scan**, tampilkan tombol sekunder bergaya *outline* merah: **`Batalkan Check-In`**.
   * Jika Tamu Utama memiliki daftar pendamping yang sudah hadir, tampilkan ringkasan singkat pendamping tersebut di kartu konfirmasi (masing-masing dengan tombol kecil `Batal` khusus pendamping itu sendiri).
2. **Pada Daftar *"5 Tamu Terakhir Check-In"* di Bawah Panel Scan:**
   * Tambahkan tombol aksi kecil **`Batal`** (ikon *undo* / silang) di samping tiap baris untuk memudahkan petugas langsung membatalkan salah scan terakhir tanpa perlu memindai ulang QR.
3. **Modal Konfirmasi Pembatalan (`/scan`):**
   * Jika yang dibatalkan adalah **Tamu Pendamping**: Tampilkan konfirmasi *"Batalkan check-in pendamping [Nama]? Baris pendamping akan dihapus dan 1 kuota kursi dikembalikan ke [Nama Induk]."*
   * Jika yang dibatalkan adalah **Tamu Utama yang memiliki Pendamping**: Tampilkan 2 pilihan radio eksplisit:
     * **Opsi A:** Batalkan Semua (`[Nama Induk]` + `[N]` Pendamping) — seluruh kuota dikembalikan ke Tamu Utama.
     * **Opsi B:** Batalkan `[Nama Induk]` Saja — baris pendamping tetap berstatus Hadir.
   * Jika **Tamu Utama tanpa Pendamping**: Tampilkan konfirmasi standar *"Batalkan status hadir untuk [Nama]?"*.

### B. Admin Panel `/guests` (`app/Filament/Resources/GuestResource.php`)
* Tambahkan Table Row Action **`Batalkan Check-In`** (warna `danger`, ikon `heroicon-o-arrow-uturn-left`):
  * **Visibilitas (`visible`):** Hanya tampil apabila `$record->attendance !== null` **DAN** user saat ini memiliki role **Admin** atau **Petugas Scan** (**tersembunyi total untuk role Tenant**).
  * **Form Modal Konfirmasi:**
    * Jika `$record` adalah Tamu Utama yang memiliki `companions()->exists()`, tampilkan komponen `Radio::make('mode')` dengan **Opsi A (`with_companions`)** dan **Opsi B (`single`)**.
    * Jika `$record` adalah Tamu Pendamping, tampilkan deskripsi modal yang menjelaskan bahwa baris pendamping akan dihapus dan kuota dikembalikan ke Tamu Utama.
  * Eksekusi memanggil `CheckInCancellationService::cancel()` dan memunculkan `Notification::make()->success()`.

---

## 5. Rencana Verifikasi & Pengujian

1. **Automated Feature Tests (`UndoCheckInCompanionTest`):**
   * **Batal Pendamping:** Pendamping terhapus, `attendance` terhapus, kuota `parentGuest` bertambah kembali (`1 -> 2`), dan tercatat di `ActivityLog`.
   * **Batal Tamu Utama — Opsi A (`with_companions`):** Induk kembali *Belum Hadir*, seluruh pendamping terhapus, kuota induk utuh kembali (`2`), total kursi meja tetap konsisten.
   * **Batal Tamu Utama — Opsi B (`single`):** Induk kembali *Belum Hadir* (kuota `1`), pendamping tetap ada & tetap *Hadir* (kuota `1`), total kursi meja tetap konsisten.
   * **Batal Tamu Tanpa Pendamping:** Status kembali *Belum Hadir*, kuota tetap.
   * **Hapus Manual Pendamping (Delete di `/guests`):** Kuota induk otomatis pulih tepat `+1` (tidak terjadi *double-restore*).
   * **Keamanan RBAC:**
     * `Admin` berhasil membatalkan via `/scan/cancel-checkin` dan aksi `/guests`.
     * `Petugas Scan` berhasil membatalkan via `/scan/cancel-checkin` (dan `/guests` jika memiliki akses panel).
     * `Tenant` mendapat respons **`403 Forbidden`** pada endpoint `/scan/cancel-checkin` dan tidak melihat aksi `Batalkan Check-In` pada tabel `/guests`.
2. **Code Style & Cache Hygiene (`project-standards.md`):**
   * Jalankan `vendor/bin/pint --test`, `php artisan test --compact`, dan `php artisan optimize:clear` (tanpa `config:cache`/`route:cache`).