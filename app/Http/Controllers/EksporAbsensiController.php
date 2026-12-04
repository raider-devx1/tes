<?php

namespace App\Http\Controllers;

use App\Exports\AbsensiExport;
use App\Services\RekapAbsensi;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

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

        return Excel::download(new AbsensiExport($filter), 'rekap-absensi-'.now()->format('Ymd-His').'.xlsx');
    }
}
