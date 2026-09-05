<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Penilaian PKL Siswa - Guru</title>
    <style>
        @page {
            margin: 25px 30px 40px 30px;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 14px;
            margin: 0;
            padding: 0;
            line-height: 1.3;
        }
        /* 1 siswa = 1 halaman (berlaku untuk cetak satuan maupun cetak semua) */
        .page {
            page-break-after: always;
        }
        .page:last-child {
            page-break-after: auto;
        }
        /* Header (RATA TENGAH sesuai format acuan) */
        .header {
            text-align: center;
            margin-bottom: 20px;
        }
        .header h3 {
            margin: 0;
            font-size: 16px;
            font-weight: bold;
        }
        .header h4 {
            margin: 0;
            font-size: 15px;
            font-weight: bold;
        }
        /* Tabel Informasi Siswa (tanpa border) */
        .table-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .table-info td {
            padding: 3px 5px;
            vertical-align: top;
            border: none;
        }
        .table-info td:first-child {
            width: 180px;
        }
        .titik-dua {
            width: 15px;
            text-align: left;
        }
        /* Tabel Nilai (Border) */
        .table-score {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .table-score th, .table-score td {
            border: 2px solid black;
            padding: 8px;
            vertical-align: top;
        }
        .table-score th {
            text-align: center;
            font-weight: bold;
        }
        .col-skor {
            text-align: center;
            width: 50px;
        }
        .col-tujuan {
            width: 180px;
        }
        /* Catatan (DIBERI BORDER sesuai format acuan) */
        .catatan {
            border: 2px solid black;
            padding: 8px;
            margin-bottom: 20px;
            text-align: justify;
        }
        /* Absen / Ketidakhadiran (DIBERI BORDER sesuai format acuan) */
        .absen-container {
            margin-bottom: 30px;
        }
        .table-absen {
            border-collapse: collapse;
            width: 300px;
        }
        .table-absen td {
            border: 2px solid black;
            padding: 3px 8px;
            vertical-align: top;
        }
        /* Tanda Tangan */
        .ttd-container {
            width: 100%;
            margin-top: 20px;
        }
        /* Kotak gambar tanda tangan. Tingginya TETAP supaya baris nama di
           bawahnya selalu sejajar, baik tanda tangan sudah diunggah maupun
           belum. Ukuran gambarnya sendiri dihitung di PHP (lihat
           App\Support\TandaTangan::ukuranCetak) karena DomPDF tidak
           menangani max-width / max-height pada <img> dengan andal. */
        .kotak-ttd {
            width: 50%;
            height: 70px;
            text-align: left;
            vertical-align: bottom;
            border: none;
            padding: 4px 5px 2px 0;
        }
        .kotak-ttd img {
            display: block;
        }
        /* Footer per halaman (mengikuti tiap siswa) */
        .page-footer {
            margin-top: 25px;
            font-size: 11px;
            font-style: italic;
            font-weight: bold;
            border-top: 1px solid black;
            padding-top: 4px;
        }
        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }
        .footer-table td {
            border: none;
            padding: 0;
        }
    </style>
</head>
<body>
    @foreach ($lembar as $row)
        @php extract($row); @endphp
        <div class="page">
            <div class="header">
                <h3>UPTD SMKN 1 MAJENE</h3>
                <h4>Tahun Ajaran {{ $tahunAjaran ?? '' }}</h4>
            </div>

            <table class="table-info">
                <tr>
                    <td>Nama Peserta Didik</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->name ?? '' }}</td>
                </tr>
                <tr>
                    {{-- Label mengikuti pilihan guru pada modal Beri Nilai: NISN (bawaan) atau NIS --}}
                    <td>{{ optional($nilai ?? null)->label_identitas === 'nis' ? 'NIS' : 'NISN' }}</td>
                    <td class="titik-dua">:</td>
                    {{-- Nomor mengikuti isian guru; bila kosong dipakai NISN dari data siswa --}}
                    <td>{{ trim((string) (optional($nilai ?? null)->nomor_identitas ?? '')) !== ''
                            ? trim((string) $nilai->nomor_identitas)
                            : (optional($nilai ?? null)->label_identitas === 'nis' ? '-' : ($siswa->nisn ?? '-')) }}</td>
                </tr>
                <tr>
                    <td>Kelas</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->kelas ?? '-' }}</td>
                </tr>
                <tr>
                    <td>Program Keahlian</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->program_keahlian ?? 'Teknik Jaringan Komputer dan Telekomunikasi' }}</td>
                </tr>
                <tr>
                    <td>Konsentrasi Keahlian</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->konsentrasi_keahlian ?? 'Teknik Komputer dan Jaringan' }}</td>
                </tr>
                <tr>
                    <td>Tempat PKL</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $namaPerusahaan ?? '' }}</td>
                </tr>
                <tr>
                    <td>Tanggal PKL</td>
                    <td class="titik-dua">:</td>
                    <td>
                        Mulai: {{ $tanggalMulaiFormat ?? '' }}
                        &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                        Selesai: {{ $tanggalSelesaiFormat ?? '' }}
                    </td>
                </tr>
                <tr>
                    <td>Nama Instruktur</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->instruktur->name ?? 'MULFIANTI' }}</td>
                </tr>
                <tr>
                    <td>Nama Pembimbing</td>
                    <td class="titik-dua">:</td>
                    <td>{{ $siswa->guru->name ?? 'M. ASRI, Amd.Kom' }}</td>
                </tr>
            </table>

            <table class="table-score">
                <thead>
                    <tr>
                        <th class="col-tujuan">Tujuan Pembelajaran</th>
                        <th class="col-skor">Skor</th>
                        <th>Deskripsi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Internalisasi dan penerapan soft skill</td>
                        <td class="col-skor">{{ optional($nilai)->skor_soft_skill ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_soft_skill ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Penerapan hard skill</td>
                        <td class="col-skor">{{ optional($nilai)->skor_hard_skill ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_hard_skill ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Peningkatan dan pengembangan hard skill</td>
                        <td class="col-skor">{{ optional($nilai)->skor_pengembangan ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_pengembangan ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Penyiapan dan kemandirian kewirausahaan</td>
                        <td class="col-skor">{{ optional($nilai)->skor_kewirausahaan ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_kewirausahaan ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Penulisan laporan</td>
                        <td class="col-skor">{{ optional($nilai)->skor_laporan ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_laporan ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Pemaparan presentasi</td>
                        <td class="col-skor">{{ optional($nilai)->skor_presentasi ?? '-' }}</td>
                        <td>{{ optional($nilai)->deskripsi_presentasi ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="catatan">
                <span style="font-weight: bold;">Catatan:</span> {{ optional($nilai)->catatan_guru ?? '-' }}
            </div>

            {{-- Susunan tabel ini SENGAJA dibiarkan sama seperti sebelumnya
                 (Sakit / Ijin / Tanpa Keterangan). Yang berubah hanya sumber
                 angkanya: bila guru mengisi kolom pengubah pada pop up "Beri
                 Nilai", angka itulah yang dipakai; bila dikosongkan, otomatis
                 memakai rekap absen bawaan. Perhitungannya ada di
                 CetakPdfController + Nilai::kehadiranCetak(). --}}
            <div class="absen-container">
                <table class="table-absen">
                    <tr>
                        <td colspan="2"><span style="font-weight: bold;">Ketidakhadiran</span></td>
                    </tr>
                    <tr>
                        <td>Sakit</td>
                        <td>: {{ $sakit ?? 0 }} hari</td>
                    </tr>
                    <tr>
                        <td>Ijin</td>
                        <td>: {{ $ijin ?? 0 }} hari</td>
                    </tr>
                    <tr>
                        <td>Tanpa Keterangan</td>
                        <td>: {{ $alpa ?? 0 }} hari</td>
                    </tr>
                </table>
            </div>

            <table class="ttd-container" style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                {{-- BARIS 1: HANYA UNTUK TANGGAL DI SEBELAH KANAN --}}
                <tr>
                    <td style="width: 50%; text-align: left; vertical-align: top;">
                        <p style="margin: 0;">&nbsp;</p>
                    </td>
                    <td style="width: 50%; text-align: left; vertical-align: top;">
                        <p style="margin: 0;">Majene, {{ \Carbon\Carbon::now()->translatedFormat('d F Y') }}</p>
                    </td>
                </tr>
                {{-- BARIS 2: JABATAN PENANDATANGAN (SEJAJAR HORIZONTAL) --}}
                <tr>
                    <td style="width: 50%; text-align: left; vertical-align: top; padding-top: 5px;">
                        <p style="margin: 0;">Guru Pembimbing</p>
                    </td>
                    <td style="width: 50%; text-align: left; vertical-align: top; padding-top: 5px;">
                        <p style="margin: 0;">Pembimbing Dunia Kerja,</p>
                    </td>
                </tr>
                {{-- BARIS 3: GAMBAR TANDA TANGAN (menggantikan ruang kosong <br>) --}}
                @php
                    // Kiri = Guru Pembimbing, kanan = Pembimbing Dunia Kerja,
                    // mengikuti urutan jabatan pada BARIS 2 di atas.
                    $ttdPembimbing = optional($nilai ?? null)->ttdCetakPembimbing();
                    $ttdInstruktur = optional($nilai ?? null)->ttdCetakInstruktur();
                @endphp
                <tr>
                    <td class="kotak-ttd">
                        @if($ttdPembimbing)
                            <img src="{{ $ttdPembimbing['src'] }}" width="{{ $ttdPembimbing['lebar'] }}" height="{{ $ttdPembimbing['tinggi'] }}" alt="Tanda tangan guru pembimbing">
                        @endif
                    </td>
                    <td class="kotak-ttd">
                        @if($ttdInstruktur)
                            <img src="{{ $ttdInstruktur['src'] }}" width="{{ $ttdInstruktur['lebar'] }}" height="{{ $ttdInstruktur['tinggi'] }}" alt="Tanda tangan pembimbing dunia kerja">
                        @endif
                    </td>
                </tr>
                {{-- BARIS 4: NAMA DAN NIP --}}
                <tr>
                    <td style="width: 50%; text-align: left; vertical-align: top;">
                        <p style="margin: 0;">
                            <span style="font-weight: bold; text-decoration: underline;">{{ $siswa->guru->name ?? 'M. ASRI, Amd.Kom' }}</span><br>
                            NIP. {{ $siswa->guru->nip ?? '197609102005021007' }}
                        </p>
                    </td>
                    <td style="width: 50%; text-align: left; vertical-align: top;">
                        <p style="margin: 0;">
                            <span style="font-weight: bold; text-decoration: underline;">{{ $siswa->instruktur->name ?? 'MULFIANTI' }}</span><br>
                            NIP. {{ $siswa->instruktur->nip ?? '-' }}
                        </p>
                    </td>
                </tr>
            </table>

            <div class="page-footer">
                <table class="footer-table">
                    <tr>
                        <td style="text-align:left; width:33%;">{{ $siswa->name ?? '' }} - {{ $siswa->kelas ?? 'TKJ' }}</td>
                        <td style="text-align:center; width:34%;">1</td>
                        <td style="text-align:right; width:33%;">Dicetak dari e-Rapor SMK v.8.0.3</td>
                    </tr>
                </table>
            </div>
        </div>
    @endforeach
</body>
</html>
