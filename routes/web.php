<?php

use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminAkunController;
use App\Http\Controllers\CatatanController;
use App\Http\Controllers\CetakPdfController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\EvaluasiController;
use App\Http\Controllers\EksporAbsensiController;
use App\Http\Controllers\GuruController;
use App\Http\Controllers\GuruPembimbingController;
use App\Http\Controllers\HariLiburController;
use App\Http\Controllers\InformasiController;
use App\Http\Controllers\InstrukturController;
use App\Http\Controllers\JurnalController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\NilaiController;
use App\Http\Controllers\ObservasiController;
use App\Http\Controllers\PeriodePklController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\WakasekController;
use App\Models\Jurnal;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'welcome']);

Route::middleware(['auth', 'verified'])->get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {

    // ---- PROFILE (Breeze) ----
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');


    // ---- INFORMASI & PANDUAN PKL (semua role bisa melihat) ----
    Route::get('/informasi', [InformasiController::class, 'index'])->name('informasi.index');

    // ---- CETAK PDF (semua role: siswa/guru/instruktur/admin) ----
    // siswa: tanpa param (otomatis dirinya). guru/instruktur/admin: sertakan id siswa.
   Route::get('/cetak/jurnal/{siswa_id?}', [CetakPdfController::class, 'cetakJurnal'])->name('cetak.jurnal');
Route::get('/cetak/jurnal-semua', [CetakPdfController::class, 'cetakJurnalSemua'])->name('cetak.jurnal.semua');
    Route::get('/cetak/catatan/{siswa_id?}', [CetakPdfController::class, 'cetakCatatan'])->name('cetak.catatan');
Route::get('/cetak/catatan-semua', [CetakPdfController::class, 'cetakCatatanSemua'])->name('cetak.catatan.semua');
    Route::get('/cetak/observasi/{siswa_id?}', [CetakPdfController::class, 'cetakObservasi'])->name('cetak.observasi');
Route::get('/cetak/observasi-semua', [CetakPdfController::class, 'cetakObservasiSemua'])->name('cetak.observasi.semua');
    Route::get('/cetak/nilai/{siswa_id?}', [CetakPdfController::class, 'cetakNilai'])->name('cetak.nilai');
Route::get('/cetak/nilai-semua', [CetakPdfController::class, 'cetakNilaiSemua'])->name('cetak.nilai.semua');
// Route untuk cetak Nilai khusus PDF Guru
// Cetak format Penilaian Guru (siswa: tanpa id -> otomatis dirinya; guru/admin: sertakan id)
Route::get('/cetak-nilai-guru/{siswa_id?}', [CetakPdfController::class, 'cetakNilaiGuruSatuan'])->name('cetak.nilai.guru');
Route::get('/cetak-nilai-guru-semua', [CetakPdfController::class, 'cetakNilaiGuruSemua'])->name('cetak.nilai.guru.semua');

// Cetak TEMPLATE KOSONG untuk diisi instruktur
// Cetak template kosong penilaian (untuk diisi instruktur) — pakai ulang view pdf.nilai
Route::get('/cetak-template-nilai/{siswa_id?}', [CetakPdfController::class, 'cetakTemplatePenilaianKosong'])->name('cetak.nilai.template');
Route::get('/cetak/absensi/{siswa_id?}', [CetakPdfController::class, 'cetakAbsensi'])->name('cetak.absensi');
Route::get('/cetak/absensi-semua', [CetakPdfController::class, 'cetakAbsensiSemua'])->name('cetak.absensi.semua');

    // Surat Tugas (global)
    Route::get('/dokumen/surat-tugas/lihat', [DokumenController::class, 'lihatSuratTugas'])->name('dokumen.surat-tugas.lihat');
    Route::get('/dokumen/surat-tugas/download', [DokumenController::class, 'downloadSuratTugas'])->name('dokumen.surat-tugas.download');

    // Dokumen per-siswa (surat_penerimaan & laporan_akhir)
    Route::get('/dokumen/{siswa}/{jenis}/lihat', [DokumenController::class, 'lihat'])->name('dokumen.lihat');
    Route::get('/dokumen/{siswa}/{jenis}/download', [DokumenController::class, 'download'])->name('dokumen.download');

    // ============================================================
    // 1. ADMIN
    // ============================================================
    Route::middleware(['role:admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/monitoring/absensi/ekspor-excel', [EksporAbsensiController::class, 'excel'])->name('monitoring.absensi.excel');
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

        // ---- PENGATURAN: TANGGAL MERAH (HARI LIBUR) ----
        // PENTING: rute '/hari-libur/tahun' WAJIB didaftarkan SEBELUM
        // '/hari-libur/{hariLibur}'. Bila urutannya tertukar, kata "tahun"
        // akan ditangkap sebagai ID dan hapus-per-tahun tidak pernah jalan.
        Route::get('/hari-libur', [HariLiburController::class, 'index'])->name('hari-libur.index');
        Route::post('/hari-libur', [HariLiburController::class, 'store'])->name('hari-libur.store');
        Route::post('/hari-libur/massal', [HariLiburController::class, 'storeMassal'])->name('hari-libur.massal');
        Route::delete('/hari-libur/tahun', [HariLiburController::class, 'destroyTahun'])->name('hari-libur.destroy-tahun');
        Route::put('/hari-libur/{hariLibur}/aktif', [HariLiburController::class, 'toggle'])->name('hari-libur.toggle');
        Route::put('/hari-libur/{hariLibur}', [HariLiburController::class, 'update'])->name('hari-libur.update');
        Route::delete('/hari-libur/{hariLibur}', [HariLiburController::class, 'destroy'])->name('hari-libur.destroy');

        // ---- PENGATURAN: RIWAYAT AKTIVITAS ----
        // DIHAPUS: rute admin.riwayat.index beserta pencatatan log aktivitas
        // dihilangkan agar database tidak membengkak di shared hosting.
        // ---- PENGATURAN: KELOLA AKUN ADMIN ----
Route::get('/akun-admin', [AdminAkunController::class, 'index'])->name('akun-admin.index');
Route::get('/akun-admin/create', [AdminAkunController::class, 'create'])->name('akun-admin.create');
Route::post('/akun-admin', [AdminAkunController::class, 'store'])->name('akun-admin.store');
Route::get('/akun-admin/{admin}/edit', [AdminAkunController::class, 'edit'])->name('akun-admin.edit');
Route::put('/akun-admin/{admin}', [AdminAkunController::class, 'update'])->name('akun-admin.update');
Route::delete('/akun-admin/{admin}', [AdminAkunController::class, 'destroy'])->name('akun-admin.destroy');

// ---- BULK: ubah status PKL semua siswa dalam satu periode ----
        Route::post('/periode/update-status-siswa', [PeriodePklController::class, 'updateStatusSiswa'])
            ->name('periode.update-status-siswa');

        // ---- KELOLA INFORMASI PKL ----
        Route::get('/informasi', [InformasiController::class, 'adminIndex'])->name('informasi.index');
        Route::get('/informasi/create', [InformasiController::class, 'create'])->name('informasi.create');
        Route::post('/informasi', [InformasiController::class, 'store'])->name('informasi.store');
        Route::get('/informasi/{informasi}/edit', [InformasiController::class, 'edit'])->name('informasi.edit');
        Route::put('/informasi/{informasi}', [InformasiController::class, 'update'])->name('informasi.update');
        Route::delete('/informasi/{informasi}', [InformasiController::class, 'destroy'])->name('informasi.destroy');

        // ---- IMPORT / EXPORT SISWA ----
        Route::get('/siswa/export/excel', [SiswaController::class, 'exportExcel'])->name('siswa.export.excel');
        Route::get('/siswa/export/pdf', [SiswaController::class, 'exportPdf'])->name('siswa.export.pdf');
        Route::get('/siswa/template', [SiswaController::class, 'template'])->name('siswa.template');
        Route::post('/siswa/import', [SiswaController::class, 'import'])->name('siswa.import');

        // ---- MASTER DATA: PERIODE PKL ----
        Route::resource('periode', PeriodePklController::class)->except(['show']);
        Route::put('/periode/{periode}/aktifkan', [PeriodePklController::class, 'aktifkan'])
            ->name('periode.aktifkan');

// ---- IMPORT / EXPORT GURU ----
        Route::get('/guru/export/excel', [GuruPembimbingController::class, 'exportExcel'])->name('guru.export.excel');
        Route::get('/guru/export/pdf', [GuruPembimbingController::class, 'exportPdf'])->name('guru.export.pdf');
        Route::get('/guru/template', [GuruPembimbingController::class, 'template'])->name('guru.template');
        Route::post('/guru/import', [GuruPembimbingController::class, 'import'])->name('guru.import');

        // ---- MASTER DATA: AKUN GURU PEMBIMBING ----
        Route::delete('/guru/hapus-semua', [GuruPembimbingController::class, 'destroyAll'])->name('guru.hapus-semua');
        Route::resource('guru', GuruPembimbingController::class)->except(['show']);
        // ---- AKSI: TETAPKAN / BATALKAN WAKASEK ----
        Route::put('/guru/{guru}/jadikan-wakasek', [GuruPembimbingController::class, 'jadikanWakasek'])->name('guru.jadikan-wakasek');
        Route::put('/guru/{guru}/batalkan-wakasek', [GuruPembimbingController::class, 'batalkanWakasek'])->name('guru.batalkan-wakasek');
        // ---- AKSI: TETAPKAN / BATALKAN AKSES ADMIN ----
        Route::put('/guru/{guru}/jadikan-admin', [GuruPembimbingController::class, 'jadikanAdmin'])->name('guru.jadikan-admin');
        Route::put('/guru/{guru}/batalkan-admin', [GuruPembimbingController::class, 'batalkanAdmin'])->name('guru.batalkan-admin');
// ---- MASTER DATA: AKUN INSTRUKTUR INDUSTRI ----
        Route::get('/instruktur/export/excel', [InstrukturController::class, 'exportExcel'])->name('instruktur.export.excel');
        Route::get('/instruktur/export/pdf', [InstrukturController::class, 'exportPdf'])->name('instruktur.export.pdf');
        Route::get('/instruktur/template', [InstrukturController::class, 'template'])->name('instruktur.template');
        Route::post('/instruktur/import', [InstrukturController::class, 'import'])->name('instruktur.import');
        Route::delete('/instruktur/hapus-semua', [InstrukturController::class, 'destroyAll'])->name('instruktur.hapus-semua');
        Route::resource('instruktur', InstrukturController::class)->parameters(['instruktur' => 'perusahaan'])->except(['show']);
// ---- MASTER DATA: DATA SISWA PKL ----
        Route::delete('/siswa/hapus-periode', [SiswaController::class, 'destroyByPeriode'])->name('siswa.hapus-periode');

        // ---- ARSIP SISWA (data ter-soft-delete) ----
        // WAJIB didaftarkan SEBELUM Route::resource('siswa'), supaya ruas
        // '/siswa/arsip' tidak keburu ditangkap sebagai '/siswa/{siswa}'.
        Route::get('/siswa/arsip', [SiswaController::class, 'arsip'])->name('siswa.arsip');
        Route::put('/siswa/arsip/pulihkan-periode', [SiswaController::class, 'restoreByPeriode'])->name('siswa.arsip.pulihkan-periode');
        Route::put('/siswa/{siswa}/pulihkan', [SiswaController::class, 'restore'])->whereNumber('siswa')->name('siswa.pulihkan');

        Route::resource('siswa', SiswaController::class)->except(['show']);


       // ---- MONITORING (read + CRUD) ----
Route::get('/monitoring/jurnal', [MonitoringController::class, 'jurnal'])->name('monitoring.jurnal');
Route::post('/monitoring/jurnal', [MonitoringController::class, 'storeJurnal'])->name('monitoring.jurnal.store');

// ---- VALIDASI JURNAL MASSAL (beberapa NISN sekaligus / semua siswa) ----
// Didaftarkan SEBELUM route ber-parameter {jurnal} agar tidak tertangkap olehnya.
Route::post('/monitoring/jurnal/validasi', [MonitoringController::class, 'validasiJurnal'])->name('monitoring.jurnal.validasi');
Route::get('/monitoring/jurnal/validasi-pratinjau', [MonitoringController::class, 'pratinjauValidasiJurnal'])->name('monitoring.jurnal.validasi-pratinjau');

Route::put('/monitoring/jurnal/{jurnal}', [MonitoringController::class, 'updateJurnal'])->name('monitoring.jurnal.update');
Route::delete('/monitoring/jurnal/{jurnal}', [MonitoringController::class, 'destroyJurnal'])->name('monitoring.jurnal.destroy');

Route::get('/monitoring/catatan', [MonitoringController::class, 'catatan'])->name('monitoring.catatan');
Route::post('/monitoring/catatan', [MonitoringController::class, 'storeCatatan'])->name('monitoring.catatan.store');
Route::put('/monitoring/catatan/{catatan}', [MonitoringController::class, 'updateCatatan'])->name('monitoring.catatan.update');
Route::delete('/monitoring/catatan/{catatan}', [MonitoringController::class, 'destroyCatatan'])->name('monitoring.catatan.destroy');

Route::get('/monitoring/absensi', [MonitoringController::class, 'absensi'])->name('monitoring.absensi');
Route::post('/monitoring/absensi/pengaturan', [MonitoringController::class, 'pengaturanAbsensi'])->name('monitoring.absensi.pengaturan');
// Catatan: pengaturan JADWAL HARI KERJA sekarang menyatu pada modal
// "Cari & Edit Jam Kerja Siswa" (per siswa) dan modal Pengaturan Absensi
// (global), sehingga route/modal "Jadwal Absensi" yang lama dihapus.
Route::post('/monitoring/absensi/buka', [MonitoringController::class, 'bukaAbsensi'])->name('monitoring.absensi.buka');
Route::post('/monitoring/absensi', [MonitoringController::class, 'storeAbsensi'])->name('monitoring.absensi.store');
// Atur JUMLAH Hadir/Izin/Sakit/Alpha (per NISN atau semua siswa) dalam satu rentang tanggal.
Route::post('/monitoring/absensi/rekap', [MonitoringController::class, 'aturRekapAbsensi'])->name('monitoring.absensi.rekap');
// Info rekap absensi satu siswa (JSON, dipanggil modal admin saat NISN diketik).
Route::get('/monitoring/absensi/rekap-siswa', [MonitoringController::class, 'rekapSiswa'])->name('monitoring.absensi.rekap-siswa');
// VALIDASI ABSENSI (terpisah dari "Atur Jumlah"): banyak NISN sekaligus atau semua siswa,
// dengan filter hari tertentu / rentang tanggal / seluruh riwayat.
Route::post('/monitoring/absensi/validasi', [MonitoringController::class, 'validasiAbsensi'])->name('monitoring.absensi.validasi');
// Pratinjau jumlah baris yang akan divalidasi (JSON, dipanggil modal admin).
Route::get('/monitoring/absensi/validasi-pratinjau', [MonitoringController::class, 'pratinjauValidasi'])->name('monitoring.absensi.validasi-pratinjau');
// Validasi & edit jam kerja industri siswa oleh admin (letakkan sebelum rute generic {absensi}).
Route::put('/monitoring/absensi/jam/{siswa}/validasi', [MonitoringController::class, 'validasiJamAbsensi'])->name('monitoring.absensi.jam.validasi');
Route::put('/monitoring/absensi/jam/{siswa}', [MonitoringController::class, 'updateJamAbsensi'])->name('monitoring.absensi.jam.update');
Route::put('/monitoring/absensi/{absensi}', [MonitoringController::class, 'updateAbsensi'])->name('monitoring.absensi.update');
Route::delete('/monitoring/absensi/{absensi}', [MonitoringController::class, 'destroyAbsensi'])->name('monitoring.absensi.destroy');

// ---- EVALUASI & NILAI (read + CRUD) ----
Route::get('/evaluasi/observasi', [EvaluasiController::class, 'observasi'])->name('evaluasi.observasi');
Route::post('/evaluasi/observasi', [EvaluasiController::class, 'storeObservasi'])->name('evaluasi.observasi.store');

// ---- VALIDASI OBSERVASI MASSAL (beberapa NISN sekaligus / semua siswa) ----
// Didaftarkan SEBELUM route ber-parameter {observasi} agar tidak tertangkap olehnya.
Route::post('/evaluasi/observasi/validasi-massal', [EvaluasiController::class, 'validasiObservasiMassal'])->name('evaluasi.observasi.validasi-massal');
Route::get('/evaluasi/observasi/validasi-pratinjau', [EvaluasiController::class, 'pratinjauValidasiObservasi'])->name('evaluasi.observasi.validasi-pratinjau');

Route::put('/evaluasi/observasi/{observasi}', [EvaluasiController::class, 'updateObservasi'])->name('evaluasi.observasi.update');
Route::put('/evaluasi/observasi/{observasi}/validasi', [EvaluasiController::class, 'validasiObservasi'])->name('evaluasi.observasi.validasi');
Route::put('/evaluasi/observasi/{observasi}/batal-validasi', [EvaluasiController::class, 'batalValidasiObservasi'])->name('evaluasi.observasi.batal');
Route::delete('/evaluasi/observasi/{observasi}', [EvaluasiController::class, 'destroyObservasi'])->name('evaluasi.observasi.destroy');

Route::get('/evaluasi/penilaian', [EvaluasiController::class, 'penilaian'])->name('evaluasi.penilaian');
Route::post('/evaluasi/penilaian', [EvaluasiController::class, 'storePenilaian'])->name('evaluasi.penilaian.store');
Route::put('/evaluasi/penilaian/{nilai}', [EvaluasiController::class, 'updatePenilaian'])->name('evaluasi.penilaian.update');
Route::delete('/evaluasi/penilaian/{nilai}', [EvaluasiController::class, 'destroyPenilaian'])->name('evaluasi.penilaian.destroy');

// ---- MONITORING DOKUMEN ----
        Route::get('/dokumen', [DokumenController::class, 'adminIndex'])->name('dokumen.index');
        Route::get('/dokumen/surat-tugas', [DokumenController::class, 'suratTugasIndex'])->name('dokumen.surat-tugas.index');
        Route::post('/dokumen/surat-tugas', [DokumenController::class, 'uploadSuratTugas'])->name('dokumen.surat-tugas'); // ← global, tanpa {siswa}

        // ---- CRUD dokumen per-siswa oleh admin ----
        Route::post('/dokumen/{siswa}', [DokumenController::class, 'adminStore'])->whereNumber('siswa')->name('dokumen.store');
        Route::delete('/dokumen/{siswa}/{jenis}', [DokumenController::class, 'adminDestroy'])->whereNumber('siswa')->name('dokumen.destroy');
        

    });

    // ============================================================
// 2. GURU PEMBIMBING
// ============================================================
Route::middleware(['role:guru_pembimbing'])->prefix('guru')->name('guru.')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'guru'])->name('dashboard');

    Route::get('/siswa', [GuruController::class, 'index'])->name('siswa.index');

    // ---- MONITORING + VALIDASI JURNAL ----
    Route::get('/monitoring/jurnal', [GuruController::class, 'monitoringJurnal'])->name('monitoring.jurnal');
    Route::put('/monitoring/jurnal/{id}/validasi', [JurnalController::class, 'validasiByGuru'])->name('jurnal.validasi');

    // ---- MONITORING + VALIDASI ABSENSI ----
    Route::get('/monitoring/absensi', [GuruController::class, 'monitoringAbsensi'])->name('monitoring.absensi');
    Route::post('/monitoring/absensi/buka', [GuruController::class, 'bukaAbsensi'])->name('monitoring.absensi.buka');
    // Tanda tangan tersimpan milik guru: diunggah sekali di halaman ini, lalu
    // tinggal dipilih pada pop up "Beri Nilai" tanpa mengunggah ulang.
    Route::post('/monitoring/absensi/tanda-tangan', [GuruController::class, 'simpanTtdTersimpan'])->name('monitoring.absensi.ttd');
    // Validasi & edit jam kerja industri siswa oleh guru pembimbing (letakkan sebelum rute generic).
    Route::put('/monitoring/absensi/jam/{siswa}/validasi', [AbsensiController::class, 'validasiJamByGuru'])->name('absensi.jam.validasi');
    Route::put('/monitoring/absensi/jam/{siswa}', [AbsensiController::class, 'updateJamByGuru'])->name('absensi.jam.update');
    Route::put('/monitoring/absensi/{id}/validasi', [AbsensiController::class, 'validasiByGuru'])->name('absensi.validasi');

    // ---- MONITORING + VALIDASI CATATAN KEGIATAN ----
    Route::get('/catatan', [CatatanController::class, 'indexGuru'])->name('catatan.index');
    Route::put('/catatan/{id}/validasi', [CatatanController::class, 'validasiByGuru'])->name('catatan.validasi');

    // Observasi (tetap dikelola ObservasiController)
   Route::get('/observasi', [ObservasiController::class, 'indexGuru'])->name('observasi.index');
Route::get('/observasi/create', [ObservasiController::class, 'createGuru'])->name('observasi.create');
Route::post('/observasi', [ObservasiController::class, 'storeGuru'])->name('observasi.store');
Route::get('/observasi/{id}/edit', [ObservasiController::class, 'editGuru'])->name('observasi.edit');
Route::put('/observasi/{id}', [ObservasiController::class, 'updateGuru'])->name('observasi.update');
Route::delete('/observasi/{id}', [ObservasiController::class, 'destroyGuru'])->name('observasi.destroy');
Route::put('/observasi/{id}/validasi', [ObservasiController::class, 'validasiGuru'])->name('observasi.validasi');
// ---- AJUKAN VALIDASI (alur baru: guru mengajukan seperti siswa) ----
Route::put('/observasi/{id}/ajukan', [ObservasiController::class, 'ajukanGuru'])->name('observasi.ajukan');

// ---- WAKASEK: VALIDASI LEMBAR OBSERVASI (hanya guru yang ditetapkan admin) ----
Route::get('/wakasek/observasi', [WakasekController::class, 'observasi'])->name('wakasek.observasi');
Route::put('/wakasek/observasi/{id}/validasi', [WakasekController::class, 'validasi'])->name('wakasek.observasi.validasi');
Route::put('/wakasek/observasi/{id}/batal', [WakasekController::class, 'batal'])->name('wakasek.observasi.batal');

    Route::get('/nilai', [NilaiController::class, 'indexGuru'])->name('nilai.index');
    Route::post('/nilai', [NilaiController::class, 'storeGuru'])->name('nilai.store');

    Route::get('/dokumen', [DokumenController::class, 'guruIndex'])->name('dokumen.index');
});


    // ============================================================
    // 3. SISWA PKL
    // ============================================================
    Route::middleware(['role:siswa_pkl'])->prefix('siswa')->name('siswa.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'siswa'])->name('dashboard');

       Route::get('/jurnal', [JurnalController::class, 'indexSiswa'])->name('jurnal.index');
Route::get('/jurnal/tambah', [JurnalController::class, 'createSiswa'])->name('jurnal.create');
Route::post('/jurnal', [JurnalController::class, 'storeSiswa'])->name('jurnal.store');
Route::get('/jurnal/{id}/edit', [JurnalController::class, 'editSiswa'])->name('jurnal.edit');   // ⬅️ baru
Route::put('/jurnal/{id}', [JurnalController::class, 'updateSiswa'])->name('jurnal.update');     // ⬅️ baru
Route::delete('/jurnal/{id}', [JurnalController::class, 'destroySiswa'])->name('jurnal.destroy');

        Route::get('/catatan', [CatatanController::class, 'indexSiswa'])->name('catatan.index');
Route::get('/catatan/create', [CatatanController::class, 'createSiswa'])->name('catatan.create');
Route::post('/catatan', [CatatanController::class, 'storeSiswa'])->name('catatan.store');
Route::get('/catatan/{id}/edit', [CatatanController::class, 'editSiswa'])->name('catatan.edit');   // ⬅️ baru
Route::put('/catatan/{id}', [CatatanController::class, 'updateSiswa'])->name('catatan.update');     // ⬅️ baru
Route::delete('/catatan/{id}', [CatatanController::class, 'destroySiswa'])->name('catatan.destroy'); // ⬅️ baru

        Route::get('/observasi', [ObservasiController::class, 'indexSiswa'])->name('observasi.index');
        Route::get('/nilai', [NilaiController::class, 'indexSiswa'])->name('nilai.index');

        Route::get('/dokumen', [DokumenController::class, 'siswaIndex'])->name('dokumen.index');
        Route::post('/dokumen', [DokumenController::class, 'siswaStore'])->name('dokumen.store');

        // Lihat rekap kehadiran sendiri
        Route::get('/absensi', [AbsensiController::class, 'indexSiswa'])->name('absensi.index');
        Route::put('/absensi/{id}',    [AbsensiController::class, 'updateSiswa'])->name('absensi.update');
Route::delete('/absensi/{id}', [AbsensiController::class, 'destroySiswa'])->name('absensi.destroy');
        // ---- AJUKAN (submit bukti fisik) ----
Route::put('/jurnal/{id}/ajukan',  [JurnalController::class, 'ajukanSiswa'])->name('jurnal.ajukan');
Route::put('/catatan/{id}/ajukan', [CatatanController::class, 'ajukanSiswa'])->name('catatan.ajukan');

// Absensi: siswa mengelola & mengajukan absensinya sendiri
// (Pengajuan jam kerja industri; letakkan sebelum rute /absensi/{id}.)
Route::put('/absensi/jam/ajukan',  [AbsensiController::class, 'ajukanJamSiswa'])->name('absensi.jam.ajukan');
Route::post('/absensi',            [AbsensiController::class, 'storeSiswa'])->name('absensi.store');

// Ganti foto absensi yang DITOLAK guru pembimbing.
// Data absensi (status & jam) tetap; yang diperbarui hanya fotonya.
Route::post('/absensi/{id}/ganti-foto', [AbsensiController::class, 'gantiFotoSiswa'])->name('absensi.ganti-foto');

    });

   

});



require __DIR__ . '/auth.php';