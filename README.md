<div align="center">

# Guest Management & Event Operations Platform

<p>
  <strong>Sistem Manajemen Tamu, Registrasi QR Code Real-Time, Import Multi-Sheet, WhatsApp Broadcast &amp; Denah Meja Visual</strong>
</p>

<p>
  <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Filament-v3-FDAE4B?style=for-the-badge&logo=laravel&logoColor=white" alt="Filament v3">
  <img src="https://img.shields.io/badge/MySQL-8.0-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL">
</p>

</div>

<hr />

<h2>📌 Tentang Aplikasi</h2>

<p>
  <strong>Guest Management</strong> adalah platform operasional acara berbasis web untuk mengelola acara berskala besar seperti <em>Gala Dinner</em>, <em>Gathering</em>, Konferensi, maupun Resepsi. Dibangun dengan <strong>Laravel 13</strong> dan <strong>Filament v3</strong>, aplikasi ini mengintegrasikan manajemen kuota rekanan (<em>tenant</em>), import data terstruktur, distribusi undangan &amp; e-tiket WhatsApp, pemetaan meja visual berbasis denah ruangan, meja registrasi real-time, serta audit trail aktivitas.
</p>

<hr />

<h2>🚀 Fitur Utama &amp; Pembaruan</h2>

<table>
  <thead>
    <tr>
      <th width="26%">Modul</th>
      <th>Kemampuan &amp; Fitur</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td><strong>🔐 RBAC, Keamanan &amp; Audit Trail</strong></td>
      <td>
        <ul>
          <li><strong>3 Peran Pengguna</strong>: <code>admin</code> (akses penuh), <code>tenant</code> (kelola tamu sesuai kuota acara), dan <code>register</code> (terkunci khusus di <code>/scan</code> dengan dukungan ploting per event).</li>
          <li><strong>URL Aman Berbasis UUID</strong>: Route key pada <code>/guests</code> (<code>qr_code</code>) dan <code>/manajemen-meja</code> (<code>uuid</code>) menggunakan UUID untuk mencegah enumerasi ID angka.</li>
          <li><strong>Master Tenant Unik</strong>: Validasi form dan <em>unique constraint</em> database pada nama tenant di <code>/tenants</code> untuk mencegah duplikasi data pengundang.</li>
          <li><strong>Log Aktivitas (<code>/activity-logs</code>)</strong>: Halaman audit <em>read-only</em> khusus Admin yang mencatat setiap aksi <em>Check-In</em>, <em>Batal Check-In</em>, <em>Walk-In</em>, dan <em>Import Multi-Sheet</em>.</li>
          <li><strong>Ubah Password Mandiri</strong>: Tersedia di dropdown profil Admin/Tenant dan modal di header <code>/scan</code> untuk Petugas.</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>📷 Meja Registrasi &amp; Scanner QR (<code>/scan</code>)</strong></td>
      <td>
        <ul>
          <li><strong>Mode Ganda</strong>: Kamera HP/Webcam (HTML5-QRCode) dan Barcode Scanner Fisik / Pencarian Manual.</li>
          <li><strong>Pencarian Multi-Kriteria</strong>: Cari tamu berdasarkan <strong>Nama</strong>, <strong>No. HP</strong>, <strong>QR Code</strong>, <strong>Pekerjaan/Instansi</strong> (<code>job_type</code>), maupun <strong>Nama Tenant Pengundang</strong>.</li>
          <li><strong>Eksposur Pekerjaan / Instansi</strong>: Ditampilkan pada hasil pencarian, banner khusus di modal <em>Konfirmasi Data Tamu</em> (jika terisi), dan feed 5 tamu terakhir check-in.</li>
          <li><strong>Manajemen Tamu Pendamping (Single Parent QR &amp; Split Quota)</strong>: Pencatatan tamu pendamping (<code>parent_guest_id</code>) tanpa menerbitkan QR baru dan tanpa melebihi kuota meja, lengkap dengan input opsional <strong>No. HP</strong>, <strong>Jenis Kelamin</strong> (<code>L</code>/<code>P</code>), dan <strong>Catatan Keterangan</strong>.</li>
          <li><strong>Batalkan Check-In &amp; Auto-Restore Kuota</strong>: Petugas/Admin dapat membatalkan status check-in (baik baris pendamping, induk beserta seluruh pendamping, maupun induk saja) dari modal konfirmasi maupun feed 5 tamu terakhir dengan pemulihan kuota otomatis.</li>
          <li><strong>Walk-In On-the-Spot (<code>+ Tamu Walk-In</code>)</strong>: Mendukung pendaftaran <em>Tamu Walk-In Baru</em> maupun <em>Pendamping Tamu Terdaftar</em> lengkap dengan validasi kuota &amp; sisa kursi meja.</li>
          <li><strong>Indikator Koneksi &amp; Ballroom Mode</strong>: Badge status <em>Online / Offline</em> real-time di header, switch tema Gelap/Terang, dan preferensi mode/event tersimpan per petugas.</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>👥 Daftar Tamu &amp; Import Multi-Sheet (<code>/guests</code>)</strong></td>
      <td>
        <ul>
          <li><strong>Import Multi-Sheet (<code>.xlsx</code>)</strong>: Khusus Admin untuk mengisi sheet <code>Tenants</code>, <code>Tables</code>, dan <code>Guests</code> sekaligus dalam satu transaksi atomik (<em>auto-rollback</em> jika ada kesalahan input), lengkap dengan tombol <strong>Download Template Excel</strong> berdropdown.</li>
          <li><strong>Import Tamu Standar (CSV)</strong>: Mendukung import massal per tenant dengan pengecekan kuota acara otomatis.</li>
          <li><strong>Aksi Tabel Ringkas</strong>: Tombol ikon berwarna berdasarkan fungsi (<code>Edit</code> kuning, <code>Preview QR</code> biru, <code>Download QR</code> hijau, <code>Batalkan Check-In</code> merah khusus Admin/Petugas), dropdown <strong>Kirim</strong> (<code>Kirim WA</code> &amp; <code>Kirim Gateway</code>), pagination ringkas (<code>10</code>, <code>25</code>, <code>50</code>), serta tombol <strong>Lihat Laporan Web</strong>.</li>
          <li><strong>Filter Cepat</strong>: Filter berdasarkan Status Acara, Tenant, <strong>Status Undangan WA</strong>, <strong>Alokasi Meja</strong>, dan <strong>Jenis Tamu</strong> (<em>Tamu Utama</em> / <em>Tamu Pendamping</em>).</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>📊 Laporan Kehadiran Web View (<code>/laporan-kehadiran</code>)</strong></td>
      <td>
        <ul>
          <li><strong>Filter Interaktif &amp; KPI Real-Time</strong>: Filter berdasarkan Acara, Pengundang, Meja, Status Kehadiran, Jenis Tamu, dan Pencarian Cepat disertai 4 kartu ringkasan KPI.</li>
          <li><strong>Tabel Web View, Print &amp; Export Excel</strong>: Mendukung mode Gelap/Terang, cetak langsung (<code>@media print</code>), serta <strong>Export Excel (<code>.xlsx</code>)</strong> yang meneruskan filter aktif beserta kolom <em>Jenis Tamu</em> dan <em>Keterangan Pendamping</em>.</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>💬 Undangan WhatsApp &amp; E-Tiket</strong></td>
      <td>
        <ul>
          <li><strong>Direct <code>wa.me</code></strong>: Pengiriman instan dengan template pesan dinamis (Nama, Acara, Pax, Link E-Tiket QR).</li>
          <li><strong>WhatsApp Gateway &amp; Bulk Broadcast</strong>: Pengiriman massal ke tamu terpilih dengan pencatatan status <code>wa_sent_at</code> yang akurat.</li>
          <li><strong>Auto Welcome Message Saat Check-In (Hybrid Template)</strong>: Pengiriman pesan selamat datang otomatis via WhatsApp API saat check-in (QR Scan, Walk-In, maupun Pendamping) jika toggle acara aktif &amp; nomor HP valid (<code>10–15</code> digit). Menggunakan prioritas template <strong>Override Acara &rarr; Global Setting &rarr; Default</strong> dengan variabel <code>{nama}</code>, <code>{acara}</code>, <code>{meja}</code>, <code>{pengundang}</code>, <code>{pax}</code>, dan <code>{link_tiket}</code> / <code>{link_eticket}</code> (via <code>getEffectiveQrCode()</code>), guard anti-spam <code>welcome_wa_sent_at</code>, timeout API singkat, dan pencatatan <code>ActivityLog</code>.</li>
          <li><strong>E-Tiket Publik</strong>: Halaman mobile-friendly untuk menampilkan QR Code unik tamu dan detail acara.</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>🗺️ Denah &amp; Plotting Meja Visual (<code>/denah-meja</code>)</strong></td>
      <td>
        <ul>
          <li>Unggah denah venue per acara dengan koordinat pin berbasis persentase (<code>pos_x%</code>, <code>pos_y%</code>).</li>
          <li>Mode <em>Atur Posisi Pin</em> (drag-and-drop &amp; reset pin khusus <code>admin</code>) serta mode <em>Plotting &amp; Monitoring</em> dengan kode warna kapasitas meja (Hijau, Amber, Merah).</li>
          <li><strong>Akses Terbatas Petugas Scanner (<code>register</code>)</strong>: Petugas <code>/scan</code> dapat membuka <code>/denah-meja</code> (via tombol navigasi cepat) khusus untuk memantau kursi dan mengelola plotting tamu pada acara yang ditugaskan, dengan tata letak/posisi meja terkunci (<code>403 Forbidden</code> untuk perubahan layout).</li>
          <li>Mode <strong>Fullscreen</strong> (keluar via <kbd>ESC</kbd>), pilihan zoom, <em>drag-to-pan</em>, serta tampilan mobile <em>Quick Table Switcher</em> dengan filter zona.</li>
        </ul>
      </td>
    </tr>
    <tr>
      <td><strong>🎨 Dynamic Branding</strong></td>
      <td>
        <ul>
          <li>Kustomisasi Nama Aplikasi, Subtitle Login, Logo, Favicon, Wallpaper Login, serta Warna Primary &amp; Secondary melalui menu <strong>Pengaturan Tampilan</strong>.</li>
        </ul>
      </td>
    </tr>
  </tbody>
</table>

<hr />

<h2>🛠️ Tech Stack &amp; Kebutuhan Sistem</h2>

<table>
  <thead>
    <tr>
      <th>Komponen</th>
      <th>Versi / Paket</th>
    </tr>
  </thead>
  <tbody>
    <tr><td><strong>Bahasa</strong></td><td>PHP <code>^8.3</code></td></tr>
    <tr><td><strong>Framework</strong></td><td>Laravel <code>^13.17</code></td></tr>
    <tr><td><strong>Admin Panel</strong></td><td>Filament <code>^3.2</code> + Livewire v3</td></tr>
    <tr><td><strong>Database</strong></td><td>MySQL <code>^8.0</code> / MariaDB <code>^10.4</code></td></tr>
    <tr><td><strong>Frontend</strong></td><td>Tailwind CSS, Alpine.js, HTML5-QRCode</td></tr>
    <tr><td><strong>Excel &amp; QR</strong></td><td><code>pxlrbt/filament-excel</code> (PhpSpreadsheet), <code>simplesoftwareio/simple-qrcode</code></td></tr>
  </tbody>
</table>

<hr />

<h2>📦 Panduan Instalasi Lokal</h2>

<details open>
<summary><strong>Klik untuk melihat langkah instalasi &amp; konfigurasi</strong></summary>

<br />

<ol>
  <li>
    <strong>Klon Repositori</strong>
    <pre><code>git clone &lt;URL_REPOSITORY_ANDA&gt;
cd guest_management</code></pre>
  </li>
  <li>
    <strong>Instal Dependensi PHP &amp; Asset Frontend</strong>
    <pre><code>composer install
npm install && npm run build</code></pre>
  </li>
  <li>
    <strong>Konfigurasi Environment</strong>
    <pre><code>cp .env.example .env
php artisan key:generate</code></pre>
    <p>Sesuaikan koneksi database pada file <code>.env</code>:</p>
    <pre><code>DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=guest_management
DB_USERNAME=root
DB_PASSWORD=</code></pre>
  </li>
  <li>
    <strong>Migrasi Database, Seeder &amp; Storage Symlink</strong>
    <pre><code>php artisan migrate --seed
php artisan storage:link</code></pre>
  </li>
  <li>
    <strong>Jalankan Server &amp; Queue Worker</strong>
    <pre><code>php artisan serve
php artisan queue:work</code></pre>
    <p><em>Catatan: Jalankan <code>php artisan queue:work</code> (atau Supervisor di production) agar proses import CSV dan job background berjalan otomatis. Jika melakukan pembaruan kode view, bersihkan cache dengan <code>php artisan optimize:clear</code>.</em></p>
  </li>
</ol>

</details>

<hr />

<h2>🔑 Akun Bawaan (Default Credentials)</h2>

<table>
  <thead>
    <tr>
      <th>Peran (Role)</th>
      <th>Username</th>
      <th>Password</th>
      <th>Akses URL</th>
      <th>Deskripsi</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td><strong>Administrator</strong></td>
      <td><code>admin</code></td>
      <td><code>P123</code></td>
      <td><code>/</code></td>
      <td>Akses penuh seluruh sistem</td>
    </tr>
    <tr>
      <td><strong>Tenant</strong></td>
      <td><code>joko</code></td>
      <td><code>P123</code></td>
      <td><code>/</code></td>
      <td>Pengelolaan tamu per tenant</td>
    </tr>
    <tr>
      <td><strong>Petugas Scanner</strong></td>
      <td><code>petugas1</code></td>
      <td><code>P123</code></td>
      <td><code>/scan</code></td>
      <td>Khusus meja registrasi &amp; scan QR</td>
    </tr>
  </tbody>
</table>

<hr />

<h2>🧪 Pengujian &amp; Standar Kode</h2>

<p>Jalankan seluruh suite pengujian otomatis (90 feature/unit tests):</p>

<pre><code>php artisan test --compact</code></pre>

<p>Periksa kepatuhan format kode PHP (Laravel Pint):</p>

<pre><code>vendor/bin/pint --test</code></pre>

<hr />

<div align="center">
  <p><sub>Hak Cipta &copy; 2026 Guest Management System &bull; AAA-05. Seluruh hak cipta dilindungi.</sub></p>
</div>
