# Desain: fitur PRD yang belum dibuat

Sumber: `PRD FindIt Campus_Kelompok 4.docx` (folder Tubes Kelompok) dibandingkan dengan kode setelah PR #1.
PR terpisah, bercabang dari `feat/ux-feedback-fino` (butuh alur klaim baru). Semua keputusan di bawah dipilih pengguna 2026-12-10.

## Sasaran
1. **F10 kedaluwarsa + log status.** Laporan `open` atau `in_claim` berumur 30 hari (dari `expires_at`) menjadi `expired`
   lewat perintah harian `reports:expire`. Laporan yang punya klaim pending/approved tetap kedaluwarsa: klaimnya
   dibatalkan dan pengklaim diberi tahu (pakai `ClaimFlow::cancelForClosedReport`). Pelapor bisa memperpanjang satu kali
   (+30 hari, kembali `open`). Setiap perubahan status laporan dan klaim dicatat di `status_logs` (jenis, ref_id, dari, ke, oleh, alasan).
2. **F11 isi otomatis dengan AI.** Setelah foto pertama dipilih di form laporan, browser mengirim foto ke
   `POST /ajax/reports/detect`; server memanggil Gemini (kunci di `.env`) dan mengembalikan nama barang, slug kategori
   dari daftar yang ada, deskripsi singkat, warna, merek, dan `sensitive` (dokumen identitas/kartu bank terbaca).
   Hanya kolom kosong yang diisi, diberi label "Terisi otomatis oleh AI", tetap bisa diubah. `sensitive` memunculkan
   peringatan B9. Batas 10 deteksi per pengguna per jam (B11). Gagal atau tanpa kunci: pesan, form tetap manual.
3. **1 sampai 3 foto (F2/B2).** Tabel `report_photos` (report_id, path, thumb, position). Kolom `reports.photo/photo_thumb`
   tetap sebagai foto sampul (foto pertama) supaya peta, pencocokan, AI, dan poster tidak berubah. JPG/PNG/WEBP, maks 2 MB per foto.
   Detail laporan menampilkan galeri.
4. **Admin kelola gedung (F7).** CRUD `campus_locations` (nama, nama singkat, lat, lng) seperti CRUD kategori; gedung yang dipakai laporan tidak bisa dihapus.
5. **Bukti foto klaim (F5).** Unggahan opsional 1 foto di form klaim, terlihat penemu dan admin saja.
6. **Perbaikan kecil.** Login dikunci 15 menit setelah 5 gagal (B10); waktu kejadian maks 30 hari ke belakang (B3);
   filter rentang tanggal Dari/Sampai (tidak boleh terbalik) di samping preset 7/30/90; token berbagi acak 32 karakter
   untuk laporan baru, kode 6 karakter lama tetap bisa dibuka.

## Bukan sasaran
WhatsApp (tetap chat dalam aplikasi), panjang minimal jawaban klaim dan alasan (tetap 5, PRD yang disesuaikan).

## Batasan
Sama dengan desain PR #1: stack Laravel + Blade + jQuery tanpa paket baru, teks Indonesia tanpa em/en dash dan emoji,
kode baru tanpa komentar, `secret_detail` tidak pernah ke publik/JSON/AI, `php artisan test` hijau.

## Pendekatan (dipilih)
- Kedaluwarsa: perintah artisan + `Schedule::command(...)->daily()` di `routes/console.php`; README menjelaskan `php artisan schedule:work`
  atau menjalankan perintahnya manual. Ditolak: cek saat halaman dibuka (jalur kode kedua).
- Foto: `report_photos` + sampul tetap di `reports`. Ditolak: pindah total (banyak file berubah).
- AI: otomatis setelah foto pertama. Ditolak: tombol manual.
- Token: kolom baru `share_token` (32), rute `/s/{token}`; `/r/{code}` tetap.

## Perubahan PRD yang perlu ditulis kelompok (tidak diubah di docx oleh Claude)
- F5, F7, L8, Tabel 5: klaim diputuskan penemu, admin memantau dan membatalkan bila sengketa.
- Arah produk (dosen, 2026-12-10): kerja admin dikurangi, klaim diselesaikan komunitas. Akibatnya:
  - F6, Tabel 4, Tabel 5, Tabel 13 no. 9: serah terima selesai setelah penemu dan pengklaim sama-sama mengonfirmasi; admin tidak lagi mengonfirmasi.
  - Tabel 5: penemu sendiri bisa membatalkan persetujuan (Disetujui ke Ditolak, alasan wajib) bila serah terima gagal; admin hanya untuk penyalahgunaan dengan hasil yang sama.
  - Tabel 5: pengklaim boleh mundur saat klaim Menunggu atau Disetujui (Dibatalkan).
  - B6: klaim yang otomatis ditolak karena klaim lain disetujui boleh diajukan lagi bila persetujuan itu dibatalkan.
- F6: koordinasi lewat chat dalam aplikasi, bukan WhatsApp; nomor HP tidak diminta.
- B5 dan B7: panjang minimal 5 karakter.
- Tabel 4: status Kedaluwarsa juga berlaku untuk laporan Proses Klaim (klaimnya dibatalkan); pelapor diberi notifikasi.
- Tabel 4 dan 5.1: status Diklaim (Proses Klaim) mulai sejak klaim pertama masuk, bukan saat disetujui, dan laporan tetap tampil di peta.
- F7, B7, Tabel 4: admin menutup laporan tanpa kolom alasan (alasan tetap tertulis otomatis di riwayat status); kolom `alasan_penutupan` tidak dibuat.
- F10 dan L7: riwayat status tercatat di `status_logs`, tetapi belum ditampilkan di halaman mana pun.
- Bagian 7.3: tautan `/s/{token}` 32 karakter dipakai untuk berbagi, tetapi kode pendek `/r/{kode}` dan `/reports/{id}` tetap bisa dibuka, karena laporan memang publik.
- F2 dan B2: foto wajib hanya untuk laporan temuan; format WEBP juga diterima; judul dan deskripsi laporan temuan opsional.
- F9: poster berukuran A5, dan poster laporan temuan juga memuat judul dan deskripsi.
- Tabel 8: kolom `hasil_ai` tidak disimpan; isian AI langsung masuk ke form.
- Tabel 13 no. 2: pesan error "Foto wajib untuk laporan barang temuan."
- Data pribadi di field kategori (nama di kartu, nomor kartu 4 digit) hanya tampil untuk pelapor dan admin, dan tidak dikirim ke AI.
