<?php

namespace App\Exports;

use App\Services\RekapAbsensi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/** Satu baris untuk setiap absensi. Gambar disematkan, bukan hanya tautan. */
class AbsensiExport extends StringValueBinder implements FromQuery, WithHeadings, WithMapping, WithCustomValueBinder, WithDrawings, WithColumnWidths, WithStyles
{
    // Batas ukuran gabungan gambar sebelum penulisan XLSX, untuk mengurangi
    // risiko memori habis pada hosting. Jika terlampaui ekspor ditolak utuh.
    private const MAKS_BYTE_GAMBAR = 30 * 1024 * 1024;

    private int $nomorBaris = 1; // Baris 1 dipakai sebagai heading.
    private int $totalByteGambar = 0;
    private array $gambar = [];
    private array $barisBergambar = [];
    private array $fileSementara = [];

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
            'Tanggal', 'Status Kehadiran', 'Jam Masuk', 'Jam Pulang', 'Keterangan Instruktur',
            'Status Validasi', 'Paraf Guru', 'Nama Penanda Tangan', 'Waktu Tanda Tangan'];
    }

    public function map($absensi): array
    {
        $baris = ++$this->nomorBaris;
        $siswa = $absensi->siswa;
        $statusParaf = $this->siapkanParaf($absensi->ttd_guru, $baris);

        return [
            $siswa->name ?? '', $siswa->nisn ?? '', $siswa->kelas ?? '', $siswa->jurusan ?? '',
            $siswa->perusahaan->nama_perusahaan ?? '', $siswa->guru->name ?? '',
            $absensi->tanggal?->format('Y-m-d') ?? '', $absensi->status ?? '',
            $absensi->jam_masuk ?? '', $absensi->jam_pulang ?? '',
            $absensi->catatan_instruktur ?? '', $absensi->status_validasi ?? '',
            $statusParaf, $absensi->ttd_guru_nama ?? '',
            $absensi->ttd_guru_signed_at?->format('Y-m-d H:i:s') ?? '',
        ];
    }

    /**
     * Disk public pada proyek ini adalah disk lokal. Hanya mengambil gambar
     * paraf yang disimpan aplikasi di ttd/absensi/guru, tidak dari URL luar.
     */
    private function siapkanParaf(?string $path, int $baris): string
    {
        if (!$path) {
            return 'Belum ditandatangani';
        }

        // Tolak path di luar folder paraf, termasuk traversal dan symlink.
        if (!str_starts_with($path, 'ttd/absensi/guru/') || str_contains($path, '..') || str_contains($path, "\0")) {
            return 'Berkas paraf tidak tersedia';
        }

        try {
            $disk = Storage::disk('public');
            $folder = realpath($disk->path('ttd/absensi/guru'));
            $file = realpath($disk->path($path));
            if ($folder === false || $file === false || !str_starts_with($file, $folder.DIRECTORY_SEPARATOR)
                || !is_file($file) || !is_readable($file)) {
                return 'Berkas paraf tidak tersedia';
            }
            $info = @getimagesize($file);
            $bytes = @filesize($file);
            if ($info === false || $bytes === false || !in_array($info['mime'] ?? '', ['image/png', 'image/jpeg'], true)) {
                return 'Berkas paraf tidak tersedia';
            }
        } catch (Throwable $e) {
            return 'Berkas paraf tidak tersedia';
        }

        $this->totalByteGambar += $bytes;
        abort_if($this->totalByteGambar > self::MAKS_BYTE_GAMBAR, 422,
            'Ukuran gambar paraf terlalu besar untuk satu Excel (maksimal 30 MB). Pilih siswa atau bulan yang lebih sempit, lalu ekspor per bagian.');

        // Berkas lama dapat berisi JPEG tetapi berekstensi .png (ketika GD
        // tidak aktif). XLSX mensyaratkan ekstensi konsisten dengan MIME.
        // Salinan sementara hanya dibuat untuk kasus ekstensi yang keliru.
        $ekstensi = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $yangBenar = $info['mime'] === 'image/jpeg' ? ['jpg', 'jpeg'] : ['png'];
        if (!in_array($ekstensi, $yangBenar, true)) {
            $base = tempnam(sys_get_temp_dir(), 'pklttd_');
            if ($base === false) {
                return 'Berkas paraf tidak tersedia';
            }
            $tmp = $base.'.'.$yangBenar[0];
            if (!@rename($base, $tmp)) {
                @unlink($base);
                return 'Berkas paraf tidak tersedia';
            }
            $this->fileSementara[] = $tmp;
            if (!@copy($file, $tmp)) {
                return 'Berkas paraf tidak tersedia';
            }
            $file = $tmp;
        }

        $gambar = new Drawing();
        $gambar->setName('Paraf guru');
        $gambar->setDescription('Tanda tangan guru pada absensi');
        $gambar->setPath($file);
        $gambar->setCoordinates('M'.$baris);
        $gambar->setOffsetX(3);
        $gambar->setOffsetY(2);
        $gambar->setHeight(40);
        if ($gambar->getWidth() > 110) {
            $gambar->setWidth(110);
        }
        $this->gambar[] = $gambar;
        $this->barisBergambar[] = $baris;

        return ''; // Gambar menempati sel ini.
    }

    public function drawings(): array
    {
        return $this->gambar;
    }

    public function __destruct()
    {
        foreach ($this->fileSementara as $file) {
            @unlink($file);
        }
    }

    public function columnWidths(): array
    {
        return ['A' => 25, 'B' => 16, 'C' => 16, 'D' => 25, 'E' => 25, 'F' => 25,
            'G' => 14, 'H' => 18, 'I' => 13, 'J' => 13, 'K' => 30, 'L' => 18,
            'M' => 22, 'N' => 25, 'O' => 23];
    }

    public function styles(Worksheet $sheet): array
    {
        foreach ($this->barisBergambar as $baris) {
            $sheet->getRowDimension($baris)->setRowHeight(36);
        }

        return [1 => ['font' => ['bold' => true]]];
    }
}
