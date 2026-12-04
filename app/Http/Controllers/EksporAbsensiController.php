<?php

namespace App\Http\Controllers;

use App\Exports\AbsensiExport;
use App\Services\RekapAbsensi;
use Illuminate\Http\Request;

class EksporAbsensiController extends Controller
{
    public function excel(Request $request)
    {
        // Rute juga dilindungi auth, verified dan role:admin.
        $filter = RekapAbsensi::filter($request);
        $jumlah = RekapAbsensi::query($filter)->count();
        abort_if($jumlah === 0, 404, 'Tidak ada absensi siswa aktif yang cocok dengan filter.');
        abort_if($jumlah > RekapAbsensi::MAKS_BARIS_EXCEL, 422,
            'Data terlalu banyak untuk satu file Excel (maksimal '.RekapAbsensi::MAKS_BARIS_EXCEL.' baris). Pilih siswa, bulan, kelas, atau status; ekspor setiap bagian secara terpisah.');

        $file = (new AbsensiExport($filter))->buatFile();

        // Hapus file sementara setelah respons selesai dikirim.
        return response()->download($file, 'rekap-absensi-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
