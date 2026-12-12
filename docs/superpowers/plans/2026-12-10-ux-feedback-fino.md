# Perbaikan UX Feedback Fino: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fino's 7 feedback points plus persona fixes E1, E2 and admin fixes A1 to A4, shipped as one PR from `KonouKovalskia/findit-campus` to `hbtw25/findit-campus`.

**Architecture:** Changes stay inside the existing Laravel resource pattern: `ReportController` (captcha, details, short found form), `ClaimController` + `ClaimFlow` (finder decides), Blade views, and one page JS file per page. One migration adds `reports.details` and makes `reports.description` nullable.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Bootstrap 5.3, jQuery 3.7, PHPUnit on SQLite in memory.

**Spec:** `docs/superpowers/specs/2026-12-10-ux-feedback-fino-design.md`

## Global Constraints

- No Vite/Tailwind/React/Livewire, and no new composer or npm packages.
- Validation uses the string rule format; forms keep the single `form.blade.php`.
- UI text is in Indonesian, with no em dash, en dash or emoji. Code names are in English.
- New code adds no comments. Existing comments stay.
- `secret_detail` is never shown to the claimant or the public, never put in JSON, and never sent to AI.
- Report types are never told apart by color alone (icon + text).
- `php artisan test` stays green after every task (baseline: 48 passing).

## Review Focus

- A finder opening another finder's claim must not see its secret detail: `claims.show` renders it only for `isFinder` or an admin (test in Task 4).
- Old notification links to `/claims` and `/admin/claims/{id}` must keep working after the menu changes (test in Task 5).
- A wrong captcha keeps the user's input and their photo error message, not a blank form (test in Task 2).
- A found report with no title and no building gets the title "{Kategori} ditemukan di kampus" (test in Task 3).
- Unknown `details` keys (e.g. `details[secret_detail]`) are dropped, not stored (test in Task 1).

---

### Task 1: Per-category fields (`details`)

**Files:**
- Create: `database/migrations/2026_12_10_000001_add_details_to_reports_table.php`
- Modify: `config/findit.php`, `app/Models/Report.php`, `app/Http/Controllers/ReportController.php` (`validateReport`, `store`, `update`), `resources/views/reports/form.blade.php`, `resources/views/reports/show.blade.php`, `public/js/report-form.js`, `app/Services/MatchService.php` (text used for matching)
- Test: `tests/Feature/ReportTest.php`

**Interfaces:**
- Produces: `config('findit.category_fields')` is an array of `slug => [field_key => label]`. `Report::$casts['details'] = 'array'`. `ReportController::onlyKnownDetails(array $details, ?string $slug): array`.

- [ ] **Step 1: Write the failing tests** `test_details_kategori_tersimpan` (posting `details[model]=Redmi Note 13` for Elektronik gives `$report->details === ['model' => 'Redmi Note 13']`) and `test_details_key_asing_dibuang` (posting `details[secret_detail]=x` and `details[model]=A` stores only `['model' => 'A']`).
- [ ] **Step 2: Run** `php artisan test --filter=details`. Expected: FAIL (no column).
- [ ] **Step 3: Implement.** The migration adds `json('details')->nullable()` and `text('description')->nullable()->change()`. The config fields per slug come from the spec section "1. Field per kategori". The form renders every category's block with `data-slug` and `d-none`. `report-form.js` shows the block whose slug matches `category_id`'s option `data-slug`, and shows `#brand` only for `elektronik`, `tas`, `aksesoris`. The validation rule is `'details' => 'nullable|array', 'details.*' => 'nullable|string|max:60'`. The show page lists label: value pairs. MatchService appends the details values to the text it compares.
- [ ] **Step 4: Run** `php artisan test`. Expected: all pass.
- [ ] **Step 5: Commit** `feat: field tambahan sesuai kategori`

### Task 2: Math captcha when creating a report

**Files:** Modify `ReportController` (`create`, `store`), `reports/form.blade.php`. Test: `tests/Feature/ReportTest.php`.

**Interfaces:** Produces the session key `report_captcha` (int) and the form field `captcha`. Creating a new report requires them; editing does not.

- [ ] **Step 1: Failing tests.** `test_captcha_salah_ditolak`: `withSession(['report_captcha' => 7])` plus `captcha=5` gives `assertSessionHasErrors('captcha')`, 0 reports, and `old('title')` kept. `test_captcha_benar_diterima`: 7 and 7 creates the report. Also update the existing store tests to send `withSession(['report_captcha' => 7])` and `captcha=7`.
- [ ] **Step 2: Run** `--filter=captcha`. Expected: FAIL.
- [ ] **Step 3: Implement.** `create()` puts `random_int(1,9)+random_int(1,9)` in the session and passes `$a`, `$b` to the view. The label is "Berapa {a} + {b}? (cek anti spam)". The `store` rule is `'captcha' => 'required|integer|in:'.session('report_captcha')` with the message "Jawaban hitungan salah, coba lagi.". On failure a new question is generated. On success the session key is forgotten.
- [ ] **Step 4: Run** `php artisan test`. All pass.
- [ ] **Step 5: Commit** `feat: captcha hitung saat membuat laporan`

### Task 3: Short form for found items

**Files:** Modify `ReportController::validateReport/store`, `reports/form.blade.php`, `public/js/report-form.js`, `public/css/app.css` (category chips). Test: `ReportTest`.

- [ ] **Step 1: Failing tests.** `test_laporan_temuan_tanpa_judul_dan_deskripsi_diterima`: type found, Kunci, building "Gedung Deli (Gedung P)", no title or description, gives the title `Kunci ditemukan di Gedung Deli (Gedung P)` and description null. `test_judul_otomatis_tanpa_gedung`: the title is `Kunci ditemukan di kampus`. `test_laporan_hilang_tetap_wajib_judul`: a lost report without a title gives `assertSessionHasErrors('title')`.
- [ ] **Step 2: Run.** FAIL.
- [ ] **Step 3: Implement.** For found reports, the rules for `title` and `description` become `required_if:type,lost|nullable|...`, and `description` min:20 applies only when filled. When the title is empty, `store` sets the title from the category name and `campusLocation->name ?? 'kampus'`. In the form, the category select becomes radio chips (icon + name, same `name="category_id"`). When "Saya menemukan" is selected, the title, color, brand and description sit inside a collapsed `<details>` labelled "Tambah detail (opsional)". When "Saya kehilangan" is selected, they show as they do now.
- [ ] **Step 4: Run** all tests. Pass.
- [ ] **Step 5: Commit** `feat: lapor barang temuan cukup foto dan lokasi`

### Task 4: The finder decides claims; admin becomes a log

**Files:** Modify `routes/web.php`, `app/Http/Controllers/ClaimController.php`, `app/Http/Controllers/Admin/ClaimController.php`, `app/Services/ClaimFlow.php`, `resources/views/claims/show.blade.php`, `claims/create.blade.php`, `admin/claims/show.blade.php`, `admin/dashboard.blade.php`, `app/Http/Controllers/Admin/DashboardController.php`, and the secret-detail help text in `reports/form.blade.php`. Test: `tests/Feature/ClaimFlowTest.php`.

**Interfaces:**
- Produces: routes `claims.approve` `POST /claims/{claim}/approve` (optional `note`) and `claims.reject` `POST /claims/{claim}/reject` (`note` required, `min:5`), plus `admin.claims.cancel` `POST /admin/claims/{claim}/cancel` (`note` required). `ClaimFlow::approve(Claim, User $decider, ?string $note)` and `reject(Claim, User $decider, string $note)`. Routes `admin.claims.approve/reject` are removed.

- [ ] **Step 1: Failing tests.** Rename `test_admin_menyetujui...` to `test_penemu_menyetujui_dan_klaim_lain_otomatis_ditolak` (acting as `$this->finder` on `/claims/{id}/approve`). Add:
  - `test_bukan_penemu_tidak_bisa_memutuskan`: the owner and a random user get 403 from both routes.
  - `test_admin_tidak_lagi_menyetujui`: `post('/admin/claims/{id}/approve')` gives 404 or 405.
  - `test_admin_bisa_membatalkan_klaim`: the status becomes `cancelled`.
  - `test_ciri_rahasia_hanya_untuk_penemu`: `get('/claims/{id}')` as the claimant `assertDontSee($found->secret_detail)`, and as the finder `assertSee`.
  - `test_klaim_baru_memberi_tahu_penemu_bukan_admin`: the alert goes to the finder and not to the admin.

  Update or delete the other admin-approve tests (`penolakan_wajib_alasan`, `persetujuan_kedua...`, `admin_tidak_bisa_memutuskan_klaim_miliknya_sendiri`, which goes away) so they act as the finder.
- [ ] **Step 2: Run** `--filter=ClaimFlowTest`. FAIL.
- [ ] **Step 3: Implement.** The `ClaimController` approve/reject methods check `abort_unless($claim->report->user_id === Auth::id(), 403)`. In `claims.show`, when `$isFinder` and the claim is pending, a "Cocokkan jawaban" card shows "Ciri rahasia yang kamu tulis" next to the answer, with a Setujui form and a Tolak form (reason required). Copy changes:
  - "Klaim disetujui admin" becomes "Klaim disetujui penemu".
  - The claim form subtitle becomes "Penemu akan mencocokkan jawabanmu dengan ciri rahasia yang ia catat."
  - The secret-detail help becomes "Hanya kamu dan admin yang melihat. Dipakai untuk mencocokkan jawaban pengklaim."

  The `store` alert to the finder reads "Ada klaim, cocokkan jawabannya", and `sendToAdmins` is removed. The admin claim page keeps the read-only details plus a "Batalkan klaim" form. The dashboard card becomes "Klaim aktif" (pending + approved).
- [ ] **Step 4: Run** all tests. Pass.
- [ ] **Step 5: Commit** `feat: penemu memutuskan klaim, admin hanya memantau`

### Task 5: Separate tabs and one status after claiming

**Files:** Modify `ReportController::mine`, `reports/mine.blade.php`, `ClaimController::index` and `store`, `claims/show.blade.php` (pending box), `partials/navbar.blade.php`, `partials/tabbar.blade.php`. `claims/index.blade.php` is deleted (its content moves into a tab). Test: `ClaimFlowTest`, `ReportTest`.

**Interfaces:** `GET /my/reports?tab=lost|found|claims` (default `lost`). `claims.index` redirects to `reports.mine` with `tab=claims`.

- [ ] **Step 1: Failing tests.**
  - `test_tab_klaim_kosong`: the user with no claims sees `Tidak ada barang yang sedang Anda klaim.`
  - `test_route_klaim_lama_dialihkan`: `get('/claims')` redirects to `/my/reports?tab=claims`.
  - `test_setelah_klaim_hanya_satu_pesan`: following the redirect after posting a claim, `assertSee('Klaim terkirim. Menunggu penemu mencocokkan jawabanmu.')`, `assertDontSee('Admin akan mencocokkan')`, and the session has no `success`.
- [ ] **Step 2: Run.** FAIL.
- [ ] **Step 3: Implement.** `mine()` passes `$lost`, `$found`, `$claims` (claims sent) and `$tab`. There are three Bootstrap pill tabs, each with an icon + text and a count, and each tab splits into Aktif and Riwayat. Found-report cards show the badge "{n} klaim menunggu keputusanmu" when the report has pending claims. The `store` redirect drops `->with('success')`. The pending box text reads "Klaim terkirim. Menunggu penemu mencocokkan jawabanmu." The navbar and tabbar "Klaim" links point to `route('reports.mine', ['tab' => 'claims'])`.
- [ ] **Step 4: Run** all tests. Pass.
- [ ] **Step 5: Commit** `feat: tab hilang, temuan, klaim dan satu status setelah klaim`

### Task 6: E1 guest welcome and E2 plain match label

**Files:** Modify `resources/views/map/index.blade.php`, `app/Models/ReportMatch.php`, `alerts/index.blade.php:37`, `reports/show.blade.php:144`, `public/css/app.css`. Test: `tests/Feature/ReportTest.php`.

**Interfaces:** `ReportMatch::getStrengthLabelAttribute(): string` returns `Sangat mirip` for a score of 80 or more, `Mirip` for 60 to 79, and `Mungkin` below 60.

- [ ] **Step 1: Failing tests.**
  - `test_tamu_melihat_sambutan`: a guest `get('/')` sees `Kehilangan atau menemukan barang di kampus?`, plus links to `/reports/create?type=lost` and `?type=found`.
  - `test_pengguna_login_tidak_melihat_sambutan`.
  - `test_label_kemiripan`: (80 gives Sangat mirip, 65 gives Mirip, 40 gives Mungkin).
- [ ] **Step 2: Run.** FAIL.
- [ ] **Step 3: Implement.** A `@guest` card at the top of `.map-panel-head` and of `.map-overlay-top` holds one sentence and two buttons (`btn-lost` with a search icon "Saya kehilangan", `btn-found` with a check icon "Saya menemukan"), and it can be closed with a close button. `ReportController::create` pre-selects `type` from the query. The score pill shows `strength_label`, and the number moves to `title="Skor {score}"`.
- [ ] **Step 4: Run** all tests. Pass.
- [ ] **Step 5: Commit** `feat: sambutan untuk tamu dan label kemiripan yang mudah dipahami`

### Task 7: Clearer admin panel (A1 to A4)

**Files:** Modify `resources/views/admin/reports/index.blade.php:7`, `resources/views/layouts/admin.blade.php:17`, `resources/views/admin/claims/index.blade.php`, `app/Http/Controllers/Admin/ClaimController.php` (`data`, default filter), `resources/views/admin/categories/index.blade.php:34`. Test: `tests/Feature/ClaimFlowTest.php` (admin) and `tests/Feature/ReportTest.php`.

**Interfaces:** Consumes Task 4 (admin claims are read-only plus `admin.claims.cancel`). The admin claims filter has a new value `active` (pending + approved) and becomes the default.

- [ ] **Step 1: Failing tests.**
  - `test_admin_laporan_tanpa_teks_teknis`: `get('/admin/reports')` `assertDontSee('DataTables')`.
  - `test_menu_admin_klaim_bukan_verifikasi`: `get('/admin')` `assertSee('Pantau Klaim')` and `assertDontSee('Verifikasi Klaim')`.
  - `test_filter_klaim_aktif_default`: `get('/admin/ajax/claims')` with no status returns only pending and approved claims.
  - `test_hapus_kategori_terpakai_dinonaktifkan`: `get('/admin/categories')` `assertSee('Dipakai 2 laporan')` for Dompet.
- [ ] **Step 2: Run** `--filter=admin`. FAIL.
- [ ] **Step 3: Implement.** Copy changes:
  - A1: the reports subtitle becomes "Sembunyikan laporan yang melanggar aturan, atau tutup laporan yang sudah tidak relevan."
  - A2: the sidebar and page title become "Pantau Klaim", and the subtitle becomes "Penemu memutuskan klaim. Batalkan klaim bila ada laporan penyalahgunaan." The status select starts with "Aktif".
  - A3: when `reports_count > 0`, render a disabled `btn` with `title="Dipakai {n} laporan"` and the text "Dipakai {n} laporan" instead of the delete form.
  - A4: the confirm text becomes "Hapus kategori {name}?" (escape it with `e()` and `addslashes`).
- [ ] **Step 4: Run** all tests. Pass.
- [ ] **Step 5: Commit** `feat: panel admin lebih jelas setelah klaim diputuskan penemu`

### Task 8: Check in the app, then open the PR

- [ ] **Step 1:** Run `migrate:fresh --seed` on the scratchpad SQLite, start `php artisan serve --port=8765`, and walk through the four personas again over HTTP: Dimas claims, Rani approves, the guest sees the welcome, the admin views and cancels. The captcha and the found form were already checked in the tests.
- [ ] **Step 2:** Run `php artisan test`. All pass, and the count is reported.
- [ ] **Step 3:** `git push -u origin feat/ux-feedback-fino`, then `gh pr create --repo hbtw25/findit-campus --base main --head KonouKovalskia:feat/ux-feedback-fino`. The body maps each of Fino's points to its commit, lists E1, E2 and A1 to A4, states that `docs/manual` was not updated, and notes that you need to run `php artisan migrate` after pulling. It ends with the Claude Code attribution line.
