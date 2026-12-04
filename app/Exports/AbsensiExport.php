<?php

namespace App\Exports;

use App\Services\RekapAbsensi;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/** Satu baris Excel untuk satu absensi; semua nilai berupa teks agar NISN aman. */
class AbsensiExport extends StringValueBinder implements FromQuery, WithHeadings, WithMapping, WithCustomValueBinder
{
    public function __construct(private array $filter) {}

    public function query(): Builder
    {
        return RekapAbsensi::query($this->filter)
            ->with(['siswa.perusahaan', 'siswa.guru'])
            ->orderBy('siswa_id')->orderBy('tanggal')->orderBy('id');
    }

    public function headings(): array
    {
        return ['Nama Siswa', 'NISN', 'Kelas', 'Jurusan', 'Tempat PKL', 'Guru Pembimbing',
            'Tanggal', 'Status Kehadiran', 'Jam Masuk', 'Jam Pulang', 'Keterangan Instruktur', 'Status Validasi'];
    }

    public function map($absensi): array
    {
        $siswa = $absensi->siswa;

        return [
            $siswa->name ?? '', $siswa->nisn ?? '', $siswa->kelas ?? '', $siswa->jurusan ?? '',
            $siswa->perusahaan->nama_perusahaan ?? '', $siswa->guru->name ?? '',
            $absensi->tanggal?->format('Y-m-d') ?? '', $absensi->status ?? '',
            $absensi->jam_masuk ?? '', $absensi->jam_pulang ?? '',
            $absensi->catatan_instruktur ?? '', $absensi->status_validasi ?? '',
        ];
    }
}
