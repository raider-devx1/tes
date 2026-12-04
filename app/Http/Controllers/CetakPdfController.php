<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\CatatanKegiatan;
use App\Models\Jurnal;
use App\Models\Nilai;
use App\Models\Observasi;
use App\Models\Pengaturan;
use App\Models\PeriodePkl;
use App\Services\RekapAbsensi;
use Carbon\Carbon;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;

class CetakPdfController extends Controller
{
    /**
     * Tentukan siswa target + cek hak akses sesuai role.
     * Guru & instruktur hanya boleh mencetak siswa bimbingannya.
     */
    private function resolveSiswa($siswaId = null): User
    {
        $user = auth()->user();

        // Siswa hanya boleh mencetak miliknya sendiri (param diabaikan)
        if ($user->role === 'siswa_pkl') {
            return $user;
        }

        abort_if(empty($siswaId), 404, 'Siswa tidak ditemukan.');
        // withTrashed(): laporan siswa yang SUDAH DIARSIPKAN tetap bisa dicetak.
        // Justru mencetak berkas angkatan lama itulah alasan utama arsip dibuat.
        // Jangan ganti menjadi siswaBerjalan() -- itu akan mengembalikan 404.
        $siswa = User::siswa()->withTrashed()->findOrFail($siswaId);

        // Menggunakan perbandingan longgar (==) karena di beberapa environment hosting (seperti Namecheap),
        // ID dari database bisa terbaca sebagai string sedangkan auth ID bertipe integer.
        if ($user->role === 'guru_pembimbing') {
            abort_unless(
                $siswa->guru_id == $user->id,
                403,
                'Bukan siswa bimbingan Anda.'
            );
        }
        // admin: tanpa batasan (instruktur tidak lagi punya akun)

        return $siswa;
    }

    /** Cache pengaturan selama satu request (hindari query berulang di loop "Cetak Semua"). */
    private ?array $pengaturanCache = null;

    /** Cache periode PKL aktif selama satu request. */
    private bool $periodeAktifResolved = false;
    private $periodeAktifCache = null;

    private function getPengaturan(): array
    {
        // Memoize: data pengaturan tidak berubah selama satu request.
        // Sebelumnya endpoint "Cetak Semua" memanggil query ini BERULANG untuk
        // setiap siswa (N query). Kini cukup dijalankan sekali per request.
        return $this->pengaturanCache ??= Pengaturan::pluck('nilai', 'kunci')->toArray();
    }

    /** Ambil periode PKL aktif (di-cache sekali per request). */
    private function periodeAktif()
    {
        if (! $this->periodeAktifResolved) {
            $this->periodeAktifCache = PeriodePkl::aktif();
            $this->periodeAktifResolved = true;
        }

        return $this->periodeAktifCache;
    }

    // ====== 1. JURNAL (FK: siswa_id) ======
    /** Bangun data lembar jurnal: 1 siswa = 1 lembar, semua jurnal jadi baris bernomor urut. */
    private function buildJurnalLembar(User $siswa, ?string $tanggal = null): array
    {
        $query = Jurnal::where('siswa_id', $siswa->id)->with('items');

        if ($tanggal) {
            $query->whereDate('hari_tanggal', $tanggal);
        }

        $jurnals = $query->orderBy('hari_tanggal', 'asc')->get();

        // Satu lembar berisi SEMUA jurnal -> tampil sebagai baris bernomor urut (1,2,3,...)
        return [
            'siswa'   => $siswa,
            'jurnals' => $jurnals,
        ];
    }

    public function cetakJurnal($siswa_id = null)
    {
        $siswa = $this->resolveSiswa($siswa_id);
        $siswa->loadMissing(['perusahaan', 'guru']);

        $query = Jurnal::where('siswa_id', $siswa->id)->with('items');

        // Cetak SATU entri jurnal (tombol PDF per baris)
        if (request()->filled('jurnal_id')) {
            $query->where('id', request('jurnal_id'));
        }
        // (opsional) semua jurnal pada satu tanggal
        elseif (request()->filled('tanggal')) {
            $query->whereDate('hari_tanggal', request('tanggal'));
        }
        // Tanpa filter -> semua jurnal siswa (tombol "Cetak Semua PDF")

        $jurnals = $query->orderBy('hari_tanggal', 'asc')->get();

        abort_if(
            (request()->filled('jurnal_id') || request()->filled('tanggal')) && $jurnals->isEmpty(),
            404,
            'Jurnal tidak ditemukan untuk dicetak.'
        );

        // Semua jurnal dalam SATU lembar/tabel, bernomor urut (tanggal berikutnya jadi nomor 2, dst.)
        $lembar = $jurnals->isEmpty() ? [] : [[
            'siswa'   => $siswa,
            'jurnals' => $jurnals,
        ]];

        $pengaturan = $this->getPengaturan();

        $pdf = Pdf::loadView('pdf.jurnal', compact('lembar', 'pengaturan'))
                  ->setPaper('a4', 'portrait');

        $suffix = request('jurnal_id')
            ? '_'.request('jurnal_id')
            : (request('tanggal') ? '_'.request('tanggal') : '');

        return $pdf->stream('Jurnal_PKL_'.$siswa->name.$suffix.'.pdf');
    }

    // ====== 1b. JURNAL - CETAK SEMUA (semua siswa bimbingan, 1 siswa 1 halaman) ======
    public function cetakJurnalSemua()
    {
        $user = auth()->user();

        if (!in_array($user->role, ['guru_pembimbing', 'admin'])) {
            abort(403, 'Akses ditolak.');
        }

        // Default: hanya jurnal HARI INI. Jika ada filter tanggal → pakai tanggal itu.
        $tanggal = request()->filled('tanggal')
            ? request('tanggal')
            : Carbon::today()->toDateString();

        $query = User::siswa()
            ->where('status_pkl', 'aktif')
            ->with(['perusahaan', 'guru']);

        if ($user->role === 'guru_pembimbing') {
            $query->where('guru_id', $user->id);
        }

        $siswas = $query->orderBy('name')->get();

        // Hanya sertakan siswa yang punya jurnal pada tanggal tsb (1 siswa = 1 halaman)
        $lembar = [];
        foreach ($siswas as $siswa) {
            $data = $this->buildJurnalLembar($siswa, $tanggal);
            if ($data['jurnals']->isNotEmpty()) {
                $lembar[] = $data;
            }
        }

        abort_if(empty($lembar), 404, 'Tidak ada jurnal pada tanggal tersebut untuk dicetak.');

        $pengaturan = $this->getPengaturan();

        $pdf = Pdf::loadView('pdf.jurnal', compact('lembar', 'pengaturan'))
                  ->setPaper('a4', 'portrait');

        return $pdf->stream('Jurnal_PKL_Semua_'.$tanggal.'.pdf');
    }

    // ====== 2. CATATAN (FK: user_id) ======
    public function cetakCatatan($siswa_id = null)
    {
        $siswa = $this->resolveSiswa($siswa_id);

        $query = CatatanKegiatan::with(['user.perusahaan', 'user.guru'])
            ->where('user_id', $siswa->id);

        // Jika ada catatan_id → cetak SATU data (baris yang dipilih) saja
        if (request()->filled('catatan_id')) {
            $query->where('id', request('catatan_id'));
        } else {
            // Tanpa catatan_id → cetak semua yang sudah disetujui (milik siswa ini)
            $query->where('is_approved', true);
        }

        $catatan = $query->orderBy('created_at', 'asc')->get();

        $data = [
            'tanggal_cetak' => Carbon::now()->locale('id')->translatedFormat('d F Y'),
            'catatan'       => $catatan,
        ];

        $pdf = Pdf::loadView('pdf.catatan', $data)->setPaper('a4', 'portrait');
        return $pdf->stream('Catatan_Kegiatan_PKL_'.$siswa->name.'.pdf');
    }

    // ====== 2b. CATATAN - CETAK SEMUA (semua siswa bimbingan, 1 catatan 1 halaman) ======
    public function cetakCatatanSemua()
    {
        $user = auth()->user();

        if (!in_array($user->role, ['guru_pembimbing', 'admin'])) {
            abort(403, 'Akses ditolak.');
        }

        $catatan = CatatanKegiatan::with(['user.perusahaan', 'user.guru'])
            ->where('is_approved', true)
            ->whereHas('user', function ($u) use ($user) {
                $u->siswaBerjalan()->where('status_pkl', 'aktif');

                if ($user->role === 'guru_pembimbing') {
                    $u->where('guru_id', $user->id);
                }
            })
            ->orderBy('user_id')
            ->orderBy('created_at', 'asc')
            ->get();

        abort_if($catatan->isEmpty(), 404, 'Belum ada catatan yang disetujui untuk dicetak.');

        $data = [
            'tanggal_cetak' => Carbon::now()->locale('id')->translatedFormat('d F Y'),
            'catatan'       => $catatan,
        ];

        $pdf = Pdf::loadView('pdf.catatan', $data)->setPaper('a4', 'portrait');
        return $pdf->stream('Catatan_Kegiatan_PKL_Semua.pdf');
    }

    // ====== 3. OBSERVASI (FK: user_id) ======
    /** Bangun data 1 lembar observasi (identitas siswa + daftar poin). */
    private function buildObservasiLembar(Observasi $obs): array
{
    $siswa = $obs->user;

    $rows = collect();
    foreach ($obs->items as $poin) {
        $rows->push((object) [
            'permasalahan' => $poin->permasalahan,
            'solusi'       => $poin->solusi,
        ]);
    }

   return [
    'nama_siswa'       => $siswa->name ?? '-',
    'kelas'            => $siswa->kelas ?? 'Belum Diatur',
    'dunia_kerja'      => $siswa->perusahaan->nama_perusahaan ?? 'Belum Diatur',
    'nama_instruktur'  => $siswa->instruktur->name ?? 'Belum Diatur',
    'nama_guru'        => $siswa->guru->name ?? 'Belum Diatur',
    'pekerjaan_projek' => $obs->pekerjaan_projek ?? '-',
    'foto_dokumentasi' => $obs->foto_dokumentasi,
    // Paraf digital: otomatis dicetak pada kolom PARAF INST. & PARAF PEMB.
    'ttd_guru'            => $obs->ttd_guru,
    'ttd_guru_nama'       => $obs->ttd_guru_nama,
    'ttd_instruktur'      => $obs->ttd_instruktur,
    'ttd_instruktur_nama' => $obs->ttd_instruktur_nama,
    'status'           => $obs->status ?? 'draft',
    'validated_at'     => $obs->validated_at,
    'rows'             => $rows,
];
}

    public function cetakObservasi($siswa_id = null)
    {
        $siswa = $this->resolveSiswa($siswa_id);

        $query = Observasi::with(['items', 'user.perusahaan', 'user.guru'])
            ->where('user_id', $siswa->id);

        // Jika ada observasi_id → cetak SATU observasi saja
        if (request()->filled('observasi_id')) {
            $query->where('id', request('observasi_id'));
        }

        $observasi = $query->orderBy('hari_tanggal', 'asc')->get();
        abort_if(request()->filled('observasi_id') && $observasi->isEmpty(), 404, 'Observasi tidak ditemukan.');

        // Tiap observasi = 1 lembar (1 halaman)
        $lembar = $observasi->map(fn ($obs) => $this->buildObservasiLembar($obs))->all();

        $pdf = Pdf::loadView('pdf.observasi', ['lembar' => $lembar])->setPaper('a4', 'portrait');
        // Nama aman untuk header unduhan; sertakan ID observasi jika diminta.
        $nama = \Illuminate\Support\Str::slug($siswa->name) ?: 'siswa-'.$siswa->id;
        $idObservasi = request()->filled('observasi_id') && $observasi->isNotEmpty()
            ? '_'.$observasi->first()->id : '';
        $namaFile = 'Lembar_Observasi_PKL_'.$nama.$idObservasi.'.pdf';
        return request()->boolean('unduh') ? $pdf->download($namaFile) : $pdf->stream($namaFile);
    }

    // ====== 3b. OBSERVASI - CETAK SEMUA (semua siswa bimbingan, 1 observasi 1 halaman) ======
    public function cetakObservasiSemua()
    {
        $user = auth()->user();

        if (!in_array($user->role, ['guru_pembimbing', 'admin'])) {
            abort(403, 'Akses ditolak.');
        }

        $observasi = Observasi::with(['items', 'user.perusahaan', 'user.guru'])
            ->whereHas('user', function ($u) use ($user) {
                $u->siswaBerjalan()->where('status_pkl', 'aktif');

                if ($user->role === 'guru_pembimbing') {
                    $u->where('guru_id', $user->id);
                }
            })
            ->orderBy('user_id')
            ->orderBy('hari_tanggal', 'asc')
            ->get();

        abort_if($observasi->isEmpty(), 404, 'Belum ada observasi yang bisa dicetak.');

        $lembar = $observasi->map(fn ($obs) => $this->buildObservasiLembar($obs))->all();

        $pdf = Pdf::loadView('pdf.observasi', ['lembar' => $lembar])->setPaper('a4', 'portrait');
        $namaFile = 'Lembar_Observasi_PKL_Semua.pdf';
        return request()->boolean('unduh') ? $pdf->download($namaFile) : $pdf->stream($namaFile);
    }

    // ====== 4. NILAI (FK: user_id) ======
    /** Bangun paket data untuk 1 lembar nilai siswa (dipakai cetak satuan & cetak semua). */
    private function buildNilaiData(User $siswa, ?array $rekapBawaan = null): ?array
    {
        $nilai = Nilai::where('user_id', $siswa->id)->first();

        if (!$nilai) {
            return null;
        }

        // Rekap kehadiran yang dicetak.
        // Aturannya: angka yang diubah guru pada pop up "Beri Nilai" dipakai
        // lebih dulu, dan bila dikosongkan otomatis mengikuti rekap absen
        // bawaan dari tabel absensi (1 query beragregasi GROUP BY status,
        // bukan 4 query COUNT terpisah).
        $kehadiran = Nilai::kehadiranUntukCetak(
            $nilai,
            $rekapBawaan ?? Absensi::rekapSatuSiswa($siswa->id)
        );

        // Tanggal observasi terakhir (jika ada)
        $tanggalObservasi = optional(
            Observasi::where('user_id', $siswa->id)->orderBy('hari_tanggal', 'desc')->first()
        )->hari_tanggal;

        $pengaturan  = $this->getPengaturan();
        // Gunakan periode milik siswa itu sendiri (via relasi 'periode').
        // Ini memastikan siswa angkatan lama tetap mencetak tanggal/tahun
        // ajaran periode mereka sendiri, bukan periode baru yang aktif saat ini.
        $periodeSiswa = $siswa->periode ?? $this->periodeAktif();
        $tahunAjaran  = optional($periodeSiswa)->tahun_ajaran ?? '2025/2026';

        return [
            'nama_sekolah'      => $pengaturan['nama_sekolah'] ?? 'UPTD SMKN 1 MAJENE',
            'tahun_ajaran'      => $tahunAjaran,
            'nama_siswa'        => $siswa->name,
            'kelas'             => $siswa->kelas ?? 'Belum Diatur',
            'program_keahlian'  => $siswa->jurusan ?? 'Belum Diatur',
            'dunia_kerja'       => $siswa->perusahaan->nama_perusahaan ?? 'Belum Diatur',
            'tanggal_observasi' => $tanggalObservasi,
            'nama_instruktur'   => $siswa->instruktur->name ?? 'Belum Diatur',
            'nama_guru'         => $siswa->guru->name ?? 'Belum Diatur',
            'nip_guru'          => $siswa->guru->nip ?? '-',
            'tanggal_cetak'     => Carbon::now()->locale('id')->translatedFormat('d F Y'),
            'nilai'             => $nilai,
            'kehadiran'         => $kehadiran,
        ];
    }

    public function cetakNilai($siswa_id = null)
    {
        $siswa = $this->resolveSiswa($siswa_id);
        $data  = $this->buildNilaiData($siswa);

        if (!$data) {
            return redirect()->back()->with('error', 'Cetak gagal, nilai siswa belum diinput.');
        }

        // Cetak satuan = daftar berisi 1 siswa
        $pdf = Pdf::loadView('pdf.nilai', ['lembar' => [$data]])->setPaper('a4', 'portrait');
        return $pdf->stream('Daftar_Nilai_PKL_'.$siswa->name.'.pdf');
    }

    // ====== 4b. NILAI - CETAK SEMUA (template per-siswa, 1 siswa 1 halaman) ======
    public function cetakNilaiSemua()
    {
        $user = auth()->user();

        $query = User::siswa();

        if ($user->role === 'guru_pembimbing') {
            $query->where('guru_id', $user->id)->where('status_pkl', 'aktif');
        } elseif ($user->role !== 'admin') {
            abort(403, 'Akses ditolak.');
        }

        $siswas = $query->orderBy('name')->get();

        // Rekap absen bawaan seluruh siswa sekaligus (1 query untuk semua).
        $rekapSemua = Absensi::rekapBanyakSiswa($siswas->pluck('id'));

        $lembar = [];
        foreach ($siswas as $siswa) {
            $data = $this->buildNilaiData($siswa, $rekapSemua[$siswa->id] ?? null);

            // Sebuah lembar dianggap layak cetak bila SALAH SATU sumber nilai
            // sudah terisi:
            //   - nilai_akhir       -> rekap akhir yang dihitung sistem
            //   - rata_rata_akhir   -> rata-rata 6 komponen skor guru (accessor)
            //   - rata_rata         -> kolom lama instruktur (skala 1-5)
            // Sebelumnya hanya `rata_rata` yang diperiksa, sehingga penilaian
            // yang diinput lewat form baru (skor_* + nilai_akhir) dianggap
            // kosong dan tombol "Cetak Semua" selalu menghasilkan 404.
            $adaNilai = $data && (
                $data['nilai']->nilai_akhir !== null
                || $data['nilai']->rata_rata_akhir !== null
                || $data['nilai']->rata_rata !== null
            );

            if ($adaNilai) {
                $lembar[] = $data;
            }
        }

        abort_if(empty($lembar), 404, 'Belum ada nilai siswa yang bisa dicetak.');

        // Cetak semua = daftar berisi banyak siswa, tetap pakai template pdf.nilai
        $pdf = Pdf::loadView('pdf.nilai', ['lembar' => $lembar])->setPaper('a4', 'portrait');
        return $pdf->stream('Daftar_Nilai_PKL_Semua.pdf');
    }


    // ====== 5. ABSENSI (FK: siswa_id) ======
/** Hitung rekap kehadiran dari koleksi absensi. */
private function rekapAbsensi($absensis): array
{
    return [
        'hadir' => $absensis->where('status', 'Hadir')->count(),
        'izin'  => $absensis->where('status', 'Izin')->count(),
        'sakit' => $absensis->where('status', 'Sakit')->count(),
        'alpha' => $absensis->where('status', 'Alpha')->count(),
    ];
}

public function cetakAbsensi($siswa_id = null)
{
    $siswa = $this->resolveSiswa($siswa_id);
    $siswa->loadMissing(['perusahaan', 'guru']);

    $query = Absensi::where('siswa_id', $siswa->id);

    // Cetak SATU baris absensi (tombol PDF per baris)
    if (request()->filled('absensi_id')) {
        $query->where('id', request('absensi_id'));
    }
    // (opsional) semua absensi pada satu bulan (format YYYY-MM)
    elseif (request()->filled('bulan')) {
        $query->whereYear('tanggal', substr(request('bulan'), 0, 4))
              ->whereMonth('tanggal', substr(request('bulan'), 5, 2));
    }
    // Tanpa filter -> semua absensi siswa (tombol "Cetak Semua PDF")

    // Batasi sebelum DomPDF merender; jangan diam-diam memotong laporan.
    $absensis = $query->orderBy('tanggal', 'asc')->limit(RekapAbsensi::MAKS_BARIS_PDF + 1)->get();
    abort_if($absensis->count() > RekapAbsensi::MAKS_BARIS_PDF, 422,
        'Data terlalu banyak untuk satu PDF (maksimal '.RekapAbsensi::MAKS_BARIS_PDF.' baris). Pilih bulan atau cetak per bagian.');

    abort_if(
        (request()->filled('absensi_id') || request()->filled('bulan')) && $absensis->isEmpty(),
        404,
        'Absensi tidak ditemukan untuk dicetak.'
    );

    // Semua absensi dalam SATU lembar/tabel, bernomor urut.
    $lembar = $absensis->isEmpty() ? [] : [[
        'siswa'    => $siswa,
        'absensis' => $absensis,
        'rekap'    => $this->rekapAbsensi($absensis),
    ]];

    $pengaturan = $this->getPengaturan();

    $pdf = Pdf::loadView('pdf.absensi', compact('lembar', 'pengaturan'))
              ->setPaper('a4', 'portrait');

    $suffix = request('absensi_id')
        ? '_'.request('absensi_id')
        : (request('bulan') ? '_'.request('bulan') : '');

    return $pdf->stream('Absensi_PKL_'.$siswa->name.$suffix.'.pdf');
}

// ====== 5b. ABSENSI - CETAK SEMUA (semua siswa bimbingan, 1 siswa 1 halaman) ======
public function cetakAbsensiSemua()
{
    $user = auth()->user();

    if (!in_array($user->role, ['guru_pembimbing', 'admin'])) {
        abort(403, 'Akses ditolak.');
    }

    $filter = RekapAbsensi::filter(request());
    $bulan = $filter['bulan'] ?? null;
    $kelas = $filter['kelas'] ?? null;
    $status = $filter['status'] ?? null;

    // Satu query absensi dan eager loading menggantikan query per siswa (N+1).
    // Ambil satu baris lebih untuk mendeteksi kelebihan tanpa memotong hasil.
    $absensis = RekapAbsensi::query($filter, $user->role === 'guru_pembimbing' ? (int) $user->id : null)
        ->with(['siswa.perusahaan', 'siswa.guru'])
        ->orderBy('siswa_id')->orderBy('tanggal')->orderBy('id')
        ->limit(RekapAbsensi::MAKS_BARIS_PDF + 1)->get();

    abort_if($absensis->isEmpty(), 404, 'Tidak ada data absensi untuk dicetak.');
    abort_if($absensis->count() > RekapAbsensi::MAKS_BARIS_PDF, 422,
        'Data terlalu banyak untuk satu PDF (maksimal '.RekapAbsensi::MAKS_BARIS_PDF.' baris). Pilih siswa, bulan, kelas, atau status; admin juga dapat menggunakan ekspor Excel.');
    $perSiswa = $absensis->groupBy('siswa_id');
    abort_if($perSiswa->count() > RekapAbsensi::MAKS_SISWA_PDF, 422,
        'Terlalu banyak siswa untuk satu PDF (maksimal '.RekapAbsensi::MAKS_SISWA_PDF.' siswa). Pilih siswa, bulan, kelas, atau status; admin juga dapat menggunakan ekspor Excel.');

    $lembar = $perSiswa->map(function ($baris) {
        return [
            'siswa' => $baris->first()->siswa,
            'absensis' => $baris->values(),
            'rekap' => $this->rekapAbsensi($baris),
        ];
    })->sortBy(fn ($data) => $data['siswa']->name, SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

    $pengaturan = $this->getPengaturan();
    // Info filter untuk ditampilkan pada header PDF.
    $filterInfo = array_filter([
        'Bulan'  => $bulan,
        'Kelas'  => $kelas,
        'Status' => $status,
    ]);

    $pdf = Pdf::loadView('pdf.absensi', compact('lembar', 'pengaturan', 'filterInfo'))
              ->setPaper('a4', 'portrait');

    // Nama berkas hanya memakai karakter yang aman untuk header unduhan.
    $kelasFile = $kelas ? \Illuminate\Support\Str::slug($kelas) : '';
    $suffix = ($bulan ? '_'.$bulan : '').($kelasFile ? '_'.$kelasFile : '').($status ? '_'.$status : '');
    $namaFile = 'Absensi_PKL_Rekap'.$suffix.'.pdf';

    // Tombol Cetak tetap membuka PDF; tombol Download mengirim attachment.
    return request()->boolean('unduh')
        ? $pdf->download($namaFile)
        : $pdf->stream($namaFile);
}

   /**
     * FUNGSI BARU: Cetak Format Penilaian Khusus Guru Pembimbing
     */
    public function cetakNilaiGuruSatuan($siswaId = null)
    {
        // Pengecekan role dan data siswa dengan helper yang sudah ada
        $siswa = $this->resolveSiswa($siswaId);

        // Rekap absen BAWAAN (Hadir/Izin/Sakit/Alpha) dari tabel absensi.
        $rekapBawaan = Absensi::rekapSatuSiswa($siswa->id); 
        
        // Jumlah yang DICETAK: angka ubahan guru pada pop up "Beri Nilai"
        // dipakai lebih dulu; yang dikosongkan otomatis memakai rekap absen
        // bawaan di atas.
        $nilaiSiswa = Nilai::where('user_id', $siswa->id)->first();
        $kehadiran  = Nilai::kehadiranUntukCetak($nilaiSiswa, $rekapBawaan);

        $hadir = $kehadiran['hadir'];
        $sakit = $kehadiran['sakit'];
        $ijin  = $kehadiran['izin'];
        $alpa  = $kehadiran['alpha'];

        // Ambil periode milik siswa ini via relasi belongsTo (kolom periode_id).
        // Fallback ke periode aktif hanya jika siswa belum terdaftar ke periode manapun.
        $periodePkl = $siswa->periode ?? PeriodePkl::find($siswa->periode_id);
        $periode    = $periodePkl ?? $this->periodeAktif();
        
        $mulaiPkl = ($periode && $periode->tanggal_mulai)
            ? \Carbon\Carbon::parse($periode->tanggal_mulai)
            : \Carbon\Carbon::now();
            
        // Ambil tahun ajaran dari periode jika ada
        $tahunAjaran = $periode->tahun_ajaran ?? ($mulaiPkl->format('Y') . '/' . $mulaiPkl->copy()->addYear()->format('Y'));

        // Menentukan Nama Perusahaan / Tempat PKL
        // PERBAIKAN 2: Prioritaskan mengambil dari relasi $siswa->perusahaan (sama seperti fitur cetakNilai reguler)
        $namaPerusahaan = $siswa->perusahaan->nama_perusahaan ?? $periode->perusahaan->nama_perusahaan ?? $periode->perusahaan->nama ?? '-';
        
        // Memformat Tanggal Mulai dan Selesai PKL
        $tanggalMulaiFormat = ($periode && $periode->tanggal_mulai) 
            ? \Carbon\Carbon::parse($periode->tanggal_mulai)->translatedFormat('d F Y') 
            : '-';
            
        $tanggalSelesaiFormat = ($periode && $periode->tanggal_selesai) 
            ? \Carbon\Carbon::parse($periode->tanggal_selesai)->translatedFormat('d F Y') 
            : '-';
        // --------------------------------------------------

        // Menyiapkan data array untuk dilempar ke View PDF
        $data = [
            'siswa'                => $siswa,
            'nilai'                => $nilaiSiswa,
            'periodePkl'           => $periodePkl,
            'hadir'                => $hadir,
            'sakit'                => $sakit,
            'ijin'                 => $ijin,
            'alpa'                 => $alpa,
            'kehadiran'            => $kehadiran,
            
            // Variabel tambahan yang dikirim langsung ke Blade
            'tahunAjaran'          => $tahunAjaran,
            'namaPerusahaan'       => $namaPerusahaan,
            'tanggalMulaiFormat'   => $tanggalMulaiFormat,
            'tanggalSelesaiFormat' => $tanggalSelesaiFormat,
        ];

        // Memuat view PDF dengan data yang sudah lengkap
        $pdf = Pdf::loadView('pdf.nilai-guru', ['lembar' => [$data]])->setPaper('a4', 'portrait');
        
        return $pdf->stream('Nilai_PKL_Guru_'.$siswa->name.'.pdf');
    }

    // ====== 4b. NILAI GURU - CETAK SEMUA (format PDF Guru, 1 siswa = 1 halaman) ======
    public function cetakNilaiGuruSemua()
    {
        $user = auth()->user();

        $query = User::siswa();

        if ($user->role === 'guru_pembimbing') {
            $query->where('guru_id', $user->id);
        } elseif ($user->role !== 'admin') {
            abort(403, 'Akses ditolak.');
        }

        $siswas = $query->orderBy('name')->get();

        // Rekap absen bawaan seluruh siswa sekaligus (1 query untuk semua).
        $rekapSemua = Absensi::rekapBanyakSiswa($siswas->pluck('id'));

        $lembar = [];
        foreach ($siswas as $siswa) {
            $nilai = Nilai::where('user_id', $siswa->id)->first();

            // Hanya sertakan siswa dengan nilai LENGKAP (6 komponen skor terisi)
            $skorLengkap = $nilai
                && $nilai->skor_soft_skill !== null
                && $nilai->skor_hard_skill !== null
                && $nilai->skor_pengembangan !== null
                && $nilai->skor_kewirausahaan !== null
                && $nilai->skor_laporan !== null
                && $nilai->skor_presentasi !== null;

            if (! $skorLengkap) {
                continue;
            }

            // Jumlah yang DICETAK: angka ubahan guru dipakai lebih dulu, yang
            // dikosongkan otomatis mengikuti rekap absen bawaan.
            $kehadiran = Nilai::kehadiranUntukCetak($nilai, $rekapSemua[$siswa->id] ?? null);

            $hadir = $kehadiran['hadir'];
            $sakit = $kehadiran['sakit'];
            $ijin  = $kehadiran['izin'];
            $alpa  = $kehadiran['alpha'];

            // Ambil periode milik siswa ini (kolom periode_id), bukan periode aktif global.
            $periodePkl = $siswa->periode ?? PeriodePkl::find($siswa->periode_id);
            $periode    = $periodePkl ?? $this->periodeAktif();

            $mulaiPkl = ($periode && $periode->tanggal_mulai)
                ? \Carbon\Carbon::parse($periode->tanggal_mulai)
                : \Carbon\Carbon::now();

            $tahunAjaran = ($periode->tahun_ajaran ?? null) ?? ($mulaiPkl->format('Y') . '/' . $mulaiPkl->copy()->addYear()->format('Y'));
            $namaPerusahaan = $siswa->perusahaan->nama_perusahaan ?? optional(optional($periode)->perusahaan)->nama_perusahaan ?? optional(optional($periode)->perusahaan)->nama ?? '-';

            $tanggalMulaiFormat = ($periode && $periode->tanggal_mulai)
                ? \Carbon\Carbon::parse($periode->tanggal_mulai)->translatedFormat('d F Y')
                : '-';
            $tanggalSelesaiFormat = ($periode && $periode->tanggal_selesai)
                ? \Carbon\Carbon::parse($periode->tanggal_selesai)->translatedFormat('d F Y')
                : '-';

            $lembar[] = [
                'siswa'                => $siswa,
                'nilai'                => $nilai,
                'hadir'                => $hadir,
                'sakit'                => $sakit,
                'ijin'                 => $ijin,
                'alpa'                 => $alpa,
                'kehadiran'            => $kehadiran,
                'tahunAjaran'          => $tahunAjaran,
                'namaPerusahaan'       => $namaPerusahaan,
                'tanggalMulaiFormat'   => $tanggalMulaiFormat,
                'tanggalSelesaiFormat' => $tanggalSelesaiFormat,
            ];
        }

        abort_if(empty($lembar), 404, 'Belum ada nilai siswa lengkap yang bisa dicetak.');

        $pdf = Pdf::loadView('pdf.nilai-guru', ['lembar' => $lembar])->setPaper('a4', 'portrait');
        return $pdf->stream('Nilai_PKL_Guru_Semua.pdf');
    }

    // ====== 4c. NILAI - CETAK TEMPLATE KOSONG (untuk diisi instruktur saat observasi) ======
public function cetakTemplatePenilaianKosong($siswa_id = null)
{
    $siswa = $this->resolveSiswa($siswa_id);

    $pengaturan  = $this->getPengaturan();
    // Gunakan periode milik siswa itu sendiri (bukan periode yang sedang aktif).
    $periodeSiswa = $siswa->periode ?? $this->periodeAktif();
    $tahunAjaran  = optional($periodeSiswa)->tahun_ajaran ?? '2025/2026';

    $tanggalObservasi = optional(
        Observasi::where('user_id', $siswa->id)->orderBy('hari_tanggal', 'desc')->first()
    )->hari_tanggal;

    $data = [
        'nama_sekolah'      => $pengaturan['nama_sekolah'] ?? 'UPTD SMKN 1 MAJENE',
        'tahun_ajaran'      => $tahunAjaran,
        'nama_siswa'        => $siswa->name,
        'kelas'             => $siswa->kelas ?? 'Belum Diatur',
        'program_keahlian'  => $siswa->jurusan ?? 'Belum Diatur',
        'dunia_kerja'       => $siswa->perusahaan->nama_perusahaan ?? 'Belum Diatur',
        'tanggal_observasi' => $tanggalObservasi,
        'nama_instruktur'   => $siswa->instruktur->name ?? 'Belum Diatur',
        'nama_guru'         => $siswa->guru->name ?? 'Belum Diatur',
        'nip_guru'          => $siswa->guru->nip ?? '-',
        'tanggal_cetak'     => Carbon::now()->locale('id')->translatedFormat('d F Y'),
        'nilai'             => new Nilai(),  // objek kosong -> semua skor kosong
        // Skor sengaja dikosongkan (lembar untuk diisi instruktur), tetapi
        // jumlah kehadiran tetap memakai aturan yang sama: angka ubahan guru
        // bila diisi, kalau kosong ikut rekap absen bawaan.
        'kehadiran'         => Nilai::kehadiranUntukCetak(
            Nilai::where('user_id', $siswa->id)->first(),
            Absensi::rekapSatuSiswa($siswa->id)
        ),
        'isTemplate'        => true,         // tandai sebagai template kosong
    ];

    // Pakai ulang view pdf.nilai (tidak membuat file baru)
    $pdf = Pdf::loadView('pdf.nilai', ['lembar' => [$data]])->setPaper('a4', 'portrait');
    return $pdf->stream('Template_Penilaian_Kosong_'.$siswa->name.'.pdf');
}

}