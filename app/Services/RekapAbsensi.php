<?php

namespace App\Services;

use App\Models\Absensi;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Filter bersama untuk ekspor rekap PDF dan Excel. */
class RekapAbsensi
{
    public const MAKS_BARIS_PDF = 150;
    public const MAKS_SISWA_PDF = 15;
    public const MAKS_BARIS_EXCEL = 50000; // Pengaman waktu dan ruang disk, bukan batas Excel.

    public static function filter(Request $request): array
    {
        return $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'kelas' => ['nullable', 'string', 'max:100'],
            'siswa_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['Hadir', 'Izin', 'Sakit', 'Alpha'])],
        ]);
    }

    /** Siswa aktif dan tidak diarsipkan; guru dibatasi siswa bimbingannya. */
    public static function query(array $filter, ?int $guruId = null): Builder
    {
        $query = Absensi::query()->whereHas('siswa', function (Builder $siswa) use ($filter, $guruId) {
            $siswa->withoutTrashed()->siswa()->where('status_pkl', 'aktif')
                ->when(!empty($filter['kelas']), fn (Builder $q) => $q->where('kelas', $filter['kelas']))
                ->when(!empty($filter['siswa_id']), fn (Builder $q) => $q->where('users.id', $filter['siswa_id']))
                ->when($guruId !== null, fn (Builder $q) => $q->where('guru_id', $guruId));
        });

        if (!empty($filter['bulan'])) {
            $awal = Carbon::createFromFormat('!Y-m', $filter['bulan'])->startOfMonth();
            $query->where('tanggal', '>=', $awal->toDateString())
                ->where('tanggal', '<', $awal->copy()->addMonth()->toDateString());
        }
        if (!empty($filter['status'])) {
            $query->where('status', $filter['status']);
        }

        return $query;
    }
}
