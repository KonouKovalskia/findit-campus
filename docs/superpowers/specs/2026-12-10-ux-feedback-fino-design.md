# Desain: perbaikan UX dari feedback Fino (12/5/2026)

## Tujuan

FindIt Campus harus lebih intuitif. Feedback Fino (7 poin) menunjuk alur yang terlalu panjang
(lapor temuan, klaim yang menunggu admin) dan tampilan yang membingungkan (laporan dan klaim
tercampur, pesan setelah klaim dobel atau hilang). Satu PR dari fork ke `hbtw25/findit-campus`.

## Sasaran, bukan sasaran, anti-sasaran

Sasaran (urut poin feedback):
1. Field tambahan sesuai kategori.
2. Captcha saat kirim laporan.
3. Lapor barang temuan cukup foto + lokasi (+ ciri rahasia).
4. Laporan hilang, laporan temuan, dan klaim terpisah jelas.
5. Teks kosong halaman klaim: "Tidak ada barang yang sedang Anda klaim."
6. Klaim tidak lagi diverifikasi admin; penemu yang memutuskan.
7. Setelah klaim terkirim tampil tepat satu status yang jelas.

Bukan sasaran: redesign visual, ubah peta, ubah algoritma auto-match, admin CRUD field kategori.

Anti-sasaran (gagal walau jalan): `secret_detail` bocor ke publik, JSON, atau AI; stack baru
(Vite/Tailwind/React/Livewire); captcha yang butuh internet atau API key saat demo; tes lama merah.

## Batasan (dari CLAUDE.md repo)

Laravel 13 + Blade + Bootstrap 5.3 + jQuery. Validasi format string, satu `form.blade.php`.
Teks antarmuka bahasa Indonesia, tanpa em/en dash, tanpa emoji. JS satu file per halaman di
`public/js`. `php artisan test` hijau setelah perubahan.
Kode baru di PR ini tanpa komentar (aturan pengguna untuk folder Kulyeah); komentar lama dibiarkan.

## Pendekatan (dipilih pengguna)

Field per kategori:
- **Dipilih: kolom JSON `details` + daftar field di `config/findit.php`.** Diff kecil, mudah dijelaskan.
- Ditolak: tabel `category_fields` + CRUD admin (sekitar 3x kode); kolom tetap (banyak kolom null).

Verifikasi klaim: **penemu memutuskan** (dipilih). Ditolak: tanpa cek sama sekali; cek otomatis teks.
Captcha: **soal hitung sederhana di session** (dipilih). Ditolak: reCAPTCHA/Turnstile (butuh internet + key).

## Desain per poin

### 1. Field per kategori
- Migrasi: `reports.details` JSON nullable. Model: `$casts = ['details' => 'array']`, masuk `$fillable`.
- `config/findit.php` key `category_fields`, dikunci slug kategori:
  - `kartu-dokumen`: `owner_name` (Nama di kartu), `id_number` (NIM/Nomor, 4 digit terakhir saja)
  - `elektronik`: `model` (Tipe/Model)
  - `kunci`: `key_type` (Jenis kunci: motor, mobil, loker, rumah)
  - `dompet`, `tas`: `contents_hint` (Isi yang terlihat)
  - lainnya: tidak ada field tambahan.
- Form: blok field dirender server untuk semua kategori, disembunyikan; `report-form.js` menampilkan
  blok sesuai `data-slug` kategori terpilih. Field `brand` hanya tampil untuk elektronik, tas, aksesoris.
- Validasi: `details.*` `nullable|string|max:60`; key di luar config dibuang di controller.
- Halaman detail laporan menampilkan details sebagai daftar label: nilai. `id_number` disimpan apa
  adanya tapi pengguna diarahkan menulis 4 digit terakhir (privasi).
- Details ikut dikirim ke teks MatchService/AI (bukan rahasia).

### 2. Captcha
- `ReportController@create/edit` membuat dua angka 1..9, simpan jumlah di session `report_captcha`.
- Form menampilkan "Berapa a + b?" + input `captcha`. Validasi di `store` (hanya buat baru, bukan ubah):
  cocok dengan session, lalu session dihapus. Salah: error di field, soal baru dibuat.
- Tes memakai `withSession(['report_captcha' => 7])`.

### 3. Lapor temuan cukup foto
- Bila jenis = temuan: judul, deskripsi opsional dan disembunyikan di balik tombol "Tambah detail
  (opsional)". Foto, lokasi, ciri rahasia, waktu tetap wajib.
- **Kategori tetap wajib (keputusan builder):** dipakai auto-match dan ikon peta. Ditampilkan sebagai
  deretan chip ikon satu ketukan, bukan dropdown, supaya tetap cepat.
- Judul kosong: diisi otomatis "{Kategori} ditemukan di {gedung atau 'kampus'}".
  Deskripsi kosong: disimpan null (kolom perlu nullable: migrasi ubah kolom).
- Laporan hilang tidak berubah (judul dan deskripsi tetap wajib, pencocokan butuh teks).

### 4. Pisahkan hilang, temuan, klaim
- Halaman "Laporan Saya" diganti tab: **Barang Hilang** | **Barang Temuan** | **Klaim Saya**.
  Tab Klaim Saya berisi daftar klaim terkirim (isi `claims.index` bagian sent); klaim masuk tetap
  muncul di tab Barang Temuan pada kartu laporan terkait (badge "2 klaim menunggu keputusanmu").
- Tiap tab punya ikon + label teks (bukan warna saja) dan teks kosong sendiri.
- Navbar dan tabbar: menu "Klaim" diarahkan ke tab Klaim Saya. Route `claims.index` tetap ada
  (redirect ke `reports.mine?tab=claims`) supaya tautan notifikasi lama tidak rusak.

### 5. Teks kosong
- Tab Klaim Saya kosong: "Tidak ada barang yang sedang Anda klaim." + tautan ke Peta Global.

### 6. Penemu memutuskan klaim
- Route baru (auth): `POST /claims/{claim}/approve`, `POST /claims/{claim}/reject` di `ClaimController`,
  hanya pemilik laporan temuan (`abort_unless` penemu, 403). Memanggil `ClaimFlow::approve/reject`;
  parameter `User $admin` diganti `User $decider`, `reviewed_by` diisi penemu.
- `claims.show` untuk penemu: kartu "Cocokkan jawaban" berisi ciri rahasia yang ia tulis di samping
  jawaban + bukti pengklaim, tombol Setujui dan Tolak (alasan wajib). Ciri rahasia hanya dirender
  untuk penemu dan admin, tidak pernah untuk pengklaim, tidak masuk JSON.
- Notifikasi: klaim baru dikirim ke penemu ("Ada klaim, cocokkan jawabannya"), tidak lagi ke admin.
- Admin: halaman klaim jadi log baca saja; tombol setujui/tolak dihapus; tambah tombol "Batalkan klaim"
  untuk sengketa (memakai `ClaimFlow::cancel` + catatan). Route `admin.claims.approve/reject` dihapus.
  Kartu "klaim menunggu" di dashboard admin diganti "klaim aktif".
- Teks yang menyebut admin diperbarui: form klaim ("Penemu akan mencocokkan jawabanmu..."), form
  laporan ciri rahasia ("Hanya kamu dan admin yang melihat..."), status klaim ("Disetujui penemu").
- Aturan lama tetap: satu klaim aktif per barang per orang, maks 3 menunggu, klaim ditolak tidak bisa diulang.

### 7. Satu status setelah klaim
- Sudah direproduksi (persona Dimas): tepat setelah kirim tampil flash "Klaim terkirim. Admin akan..."
  DAN kotak status "Menunggu verifikasi admin...", dua pesan dengan isi sama. Setelah refresh hanya kotak.
- Perbaikan: `ClaimController@store` redirect tanpa flash `success`; kotak status `pending` jadi satu-satunya
  pesan: "Klaim terkirim. Menunggu penemu mencocokkan jawabanmu." 

## Temuan uji persona (2026-12-10)

Dijalankan lokal dengan data demo, dibaca lewat HTTP (browser tidak tersambung).
- **Dimas (kehilangan kunci, pertama kali):** halaman Laporan Saya mencampur Hilang dan Ditemukan
  dalam satu daftar (menguatkan poin 4). Kandidat match tampil sebagai "80 · Skor aturan", istilah
  teknis yang tidak dipahami mahasiswa. Detail laporan punya 5 tombol pemilik sejajar (Ubah, Barang
  sudah ketemu, Bagikan, Tutup laporan, Hapus); beda "Tutup" dan "Barang sudah ketemu" dan "Hapus" tidak jelas.
- **Rani (penemu):** klaim masuk dari Dimas hanya bisa dilihat, tertulis "Menunggu verifikasi admin",
  tidak ada yang bisa ia lakukan (jalan buntu, menguatkan poin 6).
- **Tamu (belum login):** beranda langsung peta + filter tanpa satu kalimat penjelasan; filter
  Semua/Hilang/Ditemukan muncul dua kali (bar atas dan panel).

Usulan tambahan (disetujui pengguna 2026-12-10; temuan lain yang sejenis boleh ikut, dicatat di PR): E1 kalimat sambutan + dua tombol "Saya kehilangan" /
"Saya menemukan" untuk tamu; E2 "Skor aturan 80" jadi label "Sangat mirip / Mirip / Mungkin";
E3 dan E4 dibatalkan setelah membaca kode: Tutup/Hapus sudah berupa tautan kecil, dan dua set filter adalah versi desktop dan HP yang tidak tampil bersamaan (uji lewat HTTP tidak melihat layout).

- **Admin:** panel sudah cukup jelas (label bahasa Indonesia, dashboard ringkas, konfirmasi sebelum hapus).
  Perbaikan (disetujui): A1 hapus teks teknis "Data dimuat dari JSON lewat jQuery DataTables"; A2 "Verifikasi
  Klaim" jadi "Pantau Klaim" + filter bawaan Aktif (konsekuensi poin 6); A3 tombol Hapus kategori yang dipakai
  laporan dinonaktifkan dengan alasan; A4 konfirmasi hapus menyebut nama kategori.

## Tes
- Perbarui `ClaimFlowTest` (approve oleh penemu, bukan admin; non-penemu 403; admin tidak bisa approve).
- `ReportTest`: captcha salah ditolak; laporan temuan tanpa judul/deskripsi diterima dan judul otomatis;
  details key asing dibuang; laporan hilang tanpa judul tetap ditolak.
- Tes: `secret_detail` tidak tampil di `claims.show` untuk pengklaim.

## Diserahkan ke builder
Urutan commit, wording kecil, CSS untuk chip kategori (pakai token di `public/css/app.css`),
update `docs/manual` tidak termasuk PR ini (catat di deskripsi PR).
