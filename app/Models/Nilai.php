<?php

namespace App\Models;

use App\Models\Concerns\MilikPeriodePkl;
use App\Support\TandaTangan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Nilai extends Model
{
    use HasFactory, MilikPeriodePkl;

    /**
     * Kolom yang menyimpan ID siswa pemilik data.
     * Dipakai trait MilikPeriodePkl untuk mengisi periode_id otomatis.
     */
    protected string $kolomPemilikPeriode = 'user_id';

    protected $fillable = [
        'user_id',
        'periode_id',   // periode PKL tempat data ini dibuat (diisi otomatis)
        'guru_id',

        // Identitas siswa yang dipakai pada hasil CETAK penilaian guru
        'label_identitas',   // 'nisn' (bawaan) atau 'nis'
        'nomor_identitas',   // nomor yang diketik bebas oleh guru

        // Kolom lama instruktur (skala 1-5) — dibiarkan untuk kompatibilitas data lama
        'soft_skill',
        'hard_skill',
        'pengembangan_hard_skill',
        'kewirausahaan',
        'rata_rata',
        'catatan_rekomendasi',

        // --- Komponen Penilaian Guru (skala 0-100) ---
        'skor_soft_skill', 'deskripsi_soft_skill',
        'skor_hard_skill', 'deskripsi_hard_skill',
        'skor_pengembangan', 'deskripsi_pengembangan',
        'skor_kewirausahaan', 'deskripsi_kewirausahaan',
        'skor_laporan', 'deskripsi_laporan',
        'skor_presentasi', 'deskripsi_presentasi',
        'catatan_guru',

        // --- Jumlah kehadiran yang DIPAKAI HASIL CETAK ---
        // Diisi guru pada pop up "Beri Nilai". Bila dikosongkan (null),
        // cetakan otomatis memakai rekap absen bawaan dari tabel absensi.
        'jml_hadir',
        'jml_izin',
        'jml_sakit',
        'jml_alpha',

        // Foto lembar penilaian instruktur (diunggah guru)
        'foto_lembar_instruktur',

        // Tanda tangan yang ditempel otomatis pada hasil cetak PDF
        'ttd_instruktur',
        'ttd_instruktur_nama',
        'ttd_instruktur_at',
        'ttd_pembimbing',
        'ttd_pembimbing_nama',
        'ttd_pembimbing_at',

        'nilai_guru',
        'nilai_laporan',
        'nilai_akhir',
    ];

    protected function casts(): array
    {
        return [
            'ttd_instruktur_at' => 'datetime',
            'ttd_pembimbing_at' => 'datetime',

            // Tetap null bila guru tidak mengisinya (null tidak ikut di-cast).
            'jml_hadir'         => 'integer',
            'jml_izin'          => 'integer',
            'jml_sakit'         => 'integer',
            'jml_alpha'         => 'integer',
        ];
    }

    // Relasi ke Siswa
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    // Instruktur industri kini data (nama pembimbing pada Perusahaan siswa), bukan akun.
    public function getInstrukturAttribute(): object
    {
        $namaPembimbing = $this->user?->perusahaan?->pembimbing_industri;

        return (object) [
            'name' => $namaPembimbing ?: 'Belum Diatur',
            'nip'  => '-',
        ];
    }

    // Relasi ke Guru Pembimbing
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id')->withTrashed();
    }

    /* ============ IDENTITAS UNTUK HASIL CETAK ============ */

    public const LABEL_NISN = 'nisn';
    public const LABEL_NIS  = 'nis';

    /**
     * Kata yang dicetak pada baris identitas: "NISN" atau "NIS".
     * Bawaan tetap "NISN" agar cetakan lama tidak berubah.
     */
    public function getLabelIdentitasCetakAttribute(): string
    {
        return $this->label_identitas === self::LABEL_NIS ? 'NIS' : 'NISN';
    }

    /**
     * Nomor yang dicetak pada baris identitas.
     * Bila guru tidak mengisi nomor, dipakai NISN bawaan milik siswa.
     */
    public function getNomorIdentitasCetakAttribute(): string
    {
        $nomor = trim((string) ($this->nomor_identitas ?? ''));

        if ($nomor !== '') {
            return $nomor;
        }

        // Nomor kosong: hanya masuk akal sebagai fallback untuk NISN siswa.
        return trim((string) ($this->user->nisn ?? '')) ?: '-';
    }

    /** Daftar 6 komponen skor penilaian guru. */
    public function getDaftarSkorAttribute(): array
    {
        return [
            $this->skor_soft_skill,
            $this->skor_hard_skill,
            $this->skor_pengembangan,
            $this->skor_kewirausahaan,
            $this->skor_laporan,
            $this->skor_presentasi,
        ];
    }

    /** True bila 6 komponen sudah terisi semua. */
    public function getSemuaNilaiTerisiAttribute(): bool
    {
        return ! in_array(null, $this->daftar_skor, true);
    }

    /** Rata-rata akhir (0-100). Null bila belum lengkap. */
    public function getRataRataAkhirAttribute(): ?float
    {
        if (! $this->semua_nilai_terisi) {
            return null;
        }

        return round(array_sum($this->daftar_skor) / count($this->daftar_skor), 2);
    }

    /* ============ JUMLAH KEHADIRAN UNTUK HASIL CETAK ============ */

    /** Pasangan kunci rekap -> kolom penyimpanan hasil ubahan guru. */
    public const KOLOM_KEHADIRAN = [
        'hadir' => 'jml_hadir',
        'izin'  => 'jml_izin',
        'sakit' => 'jml_sakit',
        'alpha' => 'jml_alpha',
    ];

    /** Pastikan 4 kunci rekap selalu ada dan berupa angka bulat. */
    public static function rapikanRekap(?array $rekap): array
    {
        $rekap = $rekap ?? [];
        $rapi  = [];

        foreach (array_keys(self::KOLOM_KEHADIRAN) as $kunci) {
            $rapi[$kunci] = max(0, (int) ($rekap[$kunci] ?? 0));
        }

        return $rapi;
    }

    /**
     * Angka kehadiran yang DIISI GURU pada pop up "Beri Nilai".
     * Nilai null berarti dibiarkan kosong -> pakai rekap absen bawaan.
     *
     * @return array{hadir:?int,izin:?int,sakit:?int,alpha:?int}
     */
    public function kehadiranManual(): array
    {
        $manual = [];

        foreach (self::KOLOM_KEHADIRAN as $kunci => $kolom) {
            $angka = $this->{$kolom};

            $manual[$kunci] = ($angka === null || $angka === '') ? null : max(0, (int) $angka);
        }

        return $manual;
    }

    /** True bila minimal satu angka kehadiran diubah manual oleh guru. */
    public function getAdaKehadiranManualAttribute(): bool
    {
        foreach ($this->kehadiranManual() as $angka) {
            if ($angka !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Angka kehadiran yang DIPAKAI HASIL CETAK.
     *
     * Aturannya sederhana: pakai angka ubahan guru bila diisi, dan bila
     * dikosongkan otomatis mengikuti rekap absen bawaan.
     *
     * @param  array|null  $bawaan  Rekap absen bawaan. Bila null, dihitung
     *                              sendiri dari tabel absensi.
     * @return array{hadir:int,izin:int,sakit:int,alpha:int}
     */
    public function kehadiranCetak(?array $bawaan = null): array
    {
        $bawaan = static::rapikanRekap($bawaan ?? Absensi::rekapSatuSiswa($this->user_id));
        $manual = $this->kehadiranManual();

        $hasil = [];
        foreach (array_keys(self::KOLOM_KEHADIRAN) as $kunci) {
            $hasil[$kunci] = $manual[$kunci] ?? $bawaan[$kunci];
        }

        return $hasil;
    }

    /**
     * Versi statis: aman dipakai walau siswa belum punya baris penilaian
     * (mis. lembar template kosong).
     *
     * @return array{hadir:int,izin:int,sakit:int,alpha:int}
     */
    public static function kehadiranUntukCetak(?self $nilai, ?array $bawaan = null, $siswaId = null): array
    {
        if ($bawaan === null && $siswaId !== null) {
            $bawaan = Absensi::rekapSatuSiswa($siswaId);
        }

        if ($nilai) {
            return $nilai->kehadiranCetak($bawaan);
        }

        return static::rapikanRekap($bawaan);
    }

    /* ============ TANDA TANGAN UNTUK HASIL CETAK ============ */

    /**
     * Gambar tanda tangan Pembimbing Dunia Kerja (instruktur industri),
     * sudah diskalakan agar pas di kotak tanda tangan PDF.
     *
     * @return array{src:string,lebar:int,tinggi:int}|null
     */
    public function ttdCetakInstruktur(
        float $maksLebar = TandaTangan::CETAK_LEBAR,
        float $maksTinggi = TandaTangan::CETAK_TINGGI
    ): ?array {
        return TandaTangan::ukuranCetak($this->ttd_instruktur, $maksLebar, $maksTinggi);
    }

    /**
     * Gambar tanda tangan Guru Pembimbing, sudah diskalakan untuk PDF.
     *
     * @return array{src:string,lebar:int,tinggi:int}|null
     */
    public function ttdCetakPembimbing(
        float $maksLebar = TandaTangan::CETAK_LEBAR,
        float $maksTinggi = TandaTangan::CETAK_TINGGI
    ): ?array {
        return TandaTangan::ukuranCetak($this->ttd_pembimbing, $maksLebar, $maksTinggi);
    }

    /** True bila salah satu tanda tangan sudah diunggah. */
    public function getAdaTtdCetakAttribute(): bool
    {
        return (bool) ($this->ttd_instruktur || $this->ttd_pembimbing);
    }
}
