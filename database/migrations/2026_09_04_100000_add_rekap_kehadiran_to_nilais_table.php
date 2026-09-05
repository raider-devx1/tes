<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * JUMLAH KEHADIRAN UNTUK HASIL CETAK PENILAIAN.
 *
 * Guru pembimbing bisa mengubah jumlah Hadir/Izin/Sakit/Alpha pada pop up
 * "Beri Nilai" ketika rekap absen bawaan dianggap belum sesuai kenyataan
 * (mis. siswa izin resmi tapi lupa mengisi absensi).
 *
 * Aturan pemakaiannya:
 *  - kolom TERISI  -> angka inilah yang dipakai seluruh hasil cetak penilaian
 *  - kolom KOSONG (null) -> hasil cetak otomatis mengikuti rekap absen bawaan
 *    yang dihitung dari tabel 'absensis'
 *
 * Tabel 'absensis' SENGAJA tidak disentuh: baris absensi harian tetap menjadi
 * catatan aslinya, sedangkan kolom di sini hanya angka yang tercetak pada
 * lembar penilaian.
 */
return new class extends Migration
{
    /** Kolom baru beserta urutannya (dipakai up() maupun down()). */
    private array $kolom = [
        'jml_hadir',
        'jml_izin',
        'jml_sakit',
        'jml_alpha',
    ];

    public function up(): void
    {
        Schema::table('nilais', function (Blueprint $table) {
            // Ditaruh setelah catatan_guru supaya berkumpul dengan data lain
            // yang ikut tercetak pada lembar penilaian.
            $sebelumnya = 'catatan_guru';

            foreach ($this->kolom as $nama) {
                if (! Schema::hasColumn('nilais', $nama)) {
                    $table->unsignedSmallInteger($nama)->nullable()->after($sebelumnya);
                }

                $sebelumnya = $nama;
            }
        });
    }

    public function down(): void
    {
        Schema::table('nilais', function (Blueprint $table) {
            foreach (array_reverse($this->kolom) as $nama) {
                if (Schema::hasColumn('nilais', $nama)) {
                    $table->dropColumn($nama);
                }
            }
        });
    }
};
