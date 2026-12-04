<?php

namespace App\Exports;

use App\Services\RekapAbsensi;
use RuntimeException;
use XMLWriter;
use ZipArchive;

/** XLSX teks: tulis XML baris demi baris ke berkas, bukan menumpuk sel di RAM. */
class AbsensiExport
{
    private const CHUNK = 500;
    private const MAX_PANJANG_SEL = 32767; // Batas Excel, dalam unit UTF-16.

    public function __construct(private array $filter) {}

    /** Menghasilkan file sementara. Pemanggil wajib menghapusnya setelah dikirim. */
    public function buatFile(): string
    {
        abort_unless(class_exists(ZipArchive::class) && class_exists(XMLWriter::class), 500,
            'Ekspor Excel membutuhkan ekstensi PHP zip dan xmlwriter.');

        $xmlPath = tempnam(sys_get_temp_dir(), 'pkl_abs_xml_');
        $xlsxPath = tempnam(sys_get_temp_dir(), 'pkl_abs_xlsx_');
        if ($xmlPath === false || $xlsxPath === false) {
            if ($xmlPath !== false) @unlink($xmlPath);
            if ($xlsxPath !== false) @unlink($xlsxPath);
            throw new RuntimeException('Tidak dapat membuat file sementara ekspor.');
        }

        $selesai = false;
        try {
            $this->tulisLembar($xmlPath);
            $this->kemasXlsx($xmlPath, $xlsxPath);
            $selesai = true;
            return $xlsxPath;
        } finally {
            @unlink($xmlPath);
            if (!$selesai) @unlink($xlsxPath);
        }
    }

    private function tulisLembar(string $path): void
    {
        $xml = new XMLWriter();
        if (!$xml->openUri($path)) {
            throw new RuntimeException('Tidak dapat menulis file sementara ekspor.');
        }
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane');
        foreach (['ySplit' => '1', 'topLeftCell' => 'A2', 'activePane' => 'bottomLeft', 'state' => 'frozen'] as $k => $v) {
            $xml->writeAttribute($k, $v);
        }
        $xml->endElement(); // pane
        $xml->endElement(); // sheetView
        $xml->endElement(); // sheetViews
        $xml->startElement('cols');
        foreach ([25, 16, 16, 25, 25, 25, 14, 18, 13, 13, 30, 18, 20, 25, 23] as $i => $lebar) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) ($i + 1));
            $xml->writeAttribute('max', (string) ($i + 1));
            $xml->writeAttribute('width', (string) $lebar);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement(); // cols
        $xml->startElement('sheetData');
        $this->tulisBaris($xml, 1, [
            'Nama Siswa', 'NISN', 'Kelas', 'Jurusan', 'Tempat PKL', 'Guru Pembimbing',
            'Tanggal', 'Status Kehadiran', 'Jam Masuk', 'Jam Pulang', 'Keterangan Instruktur',
            'Status Validasi', 'Status Paraf', 'Nama Penanda Tangan', 'Waktu Tanda Tangan',
        ], true);

        $baris = 1;
        // Dibaca per bagian tanpa menumpuk semua baris di memori.
        foreach ($this->dataTerurut() as $absensi) {
            ++$baris;
            abort_if($baris - 1 > RekapAbsensi::MAKS_BARIS_EXCEL, 422,
                'Data bertambah dan melebihi batas Excel. Pilih filter lalu ekspor kembali.');
            $siswa = $absensi->siswa;
            $this->tulisBaris($xml, $baris, [
                $siswa->name ?? '', $siswa->nisn ?? '', $siswa->kelas ?? '', $siswa->jurusan ?? '',
                $siswa->perusahaan->nama_perusahaan ?? '', $siswa->guru->name ?? '',
                $absensi->tanggal?->format('Y-m-d') ?? '', $absensi->status ?? '',
                $absensi->jam_masuk ?? '', $absensi->jam_pulang ?? '',
                $absensi->catatan_instruktur ?? '', $absensi->status_validasi ?? '',
                $absensi->ttd_guru ? 'Paraf tercatat' : 'Belum ditandatangani',
                $absensi->ttd_guru_nama ?? '', $absensi->ttd_guru_signed_at?->format('Y-m-d H:i:s') ?? '',
            ]);
            if (($baris % self::CHUNK) === 0 && $xml->flush() < 0) {
                throw new RuntimeException('Gagal menulis XML; periksa ruang disk sementara.');
            }
        }
        $xml->endElement(); // sheetData
        $xml->endElement(); // worksheet
        if (!$xml->endDocument() || $xml->flush() < 0) {
            throw new RuntimeException('Gagal menyelesaikan XML; periksa ruang disk sementara.');
        }
    }

    /**
     * Nama A-Z, lalu siswa (ID membedakan nama yang sama), tanggal, dan ID
     * absensi. Keyset menghindari OFFSET dan menjaga batas 500 baris per query.
     * Urutan nama mengikuti collation database, seperti daftar siswa aplikasi.
     */
    private function dataTerurut(): \Generator
    {
        $dasar = RekapAbsensi::query($this->filter)
            ->join('users as siswa_urut', 'siswa_urut.id', '=', 'absensis.siswa_id')
            ->select('absensis.*', 'siswa_urut.name as nama_urut')
            ->with(['siswa.perusahaan', 'siswa.guru'])
            ->orderBy('siswa_urut.name')
            ->orderBy('absensis.siswa_id')
            ->orderBy('absensis.tanggal')
            ->orderBy('absensis.id');

        $akhir = null;
        do {
            $query = clone $dasar;
            if ($akhir !== null) {
                $query->where(function ($q) use ($akhir) {
                    $q->where('siswa_urut.name', '>', $akhir['nama'])
                        ->orWhere(function ($q) use ($akhir) {
                            $q->where('siswa_urut.name', '=', $akhir['nama'])
                                ->where(function ($q) use ($akhir) {
                                    $q->where('absensis.siswa_id', '>', $akhir['siswa'])
                                        ->orWhere(function ($q) use ($akhir) {
                                            $q->where('absensis.siswa_id', '=', $akhir['siswa'])
                                                ->where(function ($q) use ($akhir) {
                                                    $q->where('absensis.tanggal', '>', $akhir['tanggal'])
                                                        ->orWhere(function ($q) use ($akhir) {
                                                            $q->where('absensis.tanggal', '=', $akhir['tanggal'])
                                                                ->where('absensis.id', '>', $akhir['id']);
                                                        });
                                                });
                                        });
                                });
                        });
                });
            }

            $kelompok = $query->limit(self::CHUNK)->get();
            foreach ($kelompok as $absensi) {
                yield $absensi;
            }
            if ($kelompok->isNotEmpty()) {
                $terakhir = $kelompok->last();
                $akhir = [
                    'nama' => $terakhir->nama_urut,
                    'siswa' => $terakhir->siswa_id,
                    'tanggal' => $terakhir->getRawOriginal('tanggal'),
                    'id' => $terakhir->id,
                ];
            }
        } while ($kelompok->count() === self::CHUNK);
    }

    private function tulisBaris(XMLWriter $xml, int $baris, array $nilai, bool $judul = false): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $baris);
        foreach ($nilai as $i => $isi) {
            $teks = mb_convert_encoding((string) $isi, 'UTF-8', 'UTF-8');
            // Karakter kontrol ilegal dalam XML tidak boleh merusak seluruh XLSX.
            $teks = preg_replace('/[^\\x{9}\\x{A}\\x{D}\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]/u', ' ', $teks);
            if (strlen(mb_convert_encoding($teks, 'UTF-16LE', 'UTF-8')) / 2 > self::MAX_PANJANG_SEL) {
                abort(422, 'Ada teks absensi yang melebihi batas satu sel Excel (32.767 karakter UTF-16). Periksa data atau pilih filter lain.');
            }
            $xml->startElement('c');
            $xml->writeAttribute('r', chr(65 + $i).$baris); // 15 kolom: A sampai O.
            $xml->writeAttribute('t', 'inlineStr'); // Bukan rumus; NISN dan nol depan aman.
            if ($judul) $xml->writeAttribute('s', '1');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text($teks);
            $xml->endElement(); // t
            $xml->endElement(); // is
            $xml->endElement(); // c
        }
        $xml->endElement(); // row
    }

    private function kemasXlsx(string $xmlPath, string $xlsxPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat arsip XLSX.');
        }
        try {
            $bagian = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Absensi" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            ];
            foreach ($bagian as $nama => $isi) {
                if (!$zip->addFromString($nama, $isi)) throw new RuntimeException('Gagal membuat bagian XLSX.');
            }
            if (!$zip->addFile($xmlPath, 'xl/worksheets/sheet1.xml')) throw new RuntimeException('Gagal menambahkan lembar XLSX.');
            if (!$zip->close()) throw new RuntimeException('Gagal menyelesaikan file XLSX; periksa ruang disk.');
        } catch (\Throwable $e) {
            $zip->close();
            throw $e;
        }
    }
}
