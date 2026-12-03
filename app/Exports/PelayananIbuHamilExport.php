<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Carbon\Carbon;

class PelayananIbuHamilExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $data;
    protected $no = 0;
    protected $diagnosisMode;

    public function __construct($data, string $diagnosisMode = 'real')
    {
        $this->data = $data;
        $this->diagnosisMode = $diagnosisMode;
    }

    public function collection()
    {
        return $this->data;
    }

    public function headings(): array
    {
        return [
            'NO',
            'NAMA PASIEN ( Ny. )',
            'NIK IBU HAMIL',
            'NAMA SUAMI ( Tn. )',
            'ALAMAT sesuai KTP dan Domisili',
            'UMUR IBU ( Th )',
            'HPHT',
            'USIA KEHAMILAN ( minggu )',
            'Kecil Masa Kehamilan (cm)',
            'Besar Masa Kehamilan',
            $this->diagnosisMode === 'custom' ? 'ASESMEN CUSTOM (pemeriksaan_ralan.penilaian)' : 'DIAGNOSA REAL (penilaian_medis_ralan_kandungan.diagnosis)',
            'Lingkar Lengan Atas (LiLA, ....cm)',
        ];
    }

    public function map($row): array
    {
        $this->no++;

        $namaPasien = trim($row->nm_pasien ?? '');
        if ($namaPasien !== '' && !preg_match('/^(ny\.|ny\s)/i', $namaPasien)) {
            $namaPasien = 'NY. ' . strtoupper($namaPasien);
        } else {
            $namaPasien = strtoupper($namaPasien);
        }

        $nik = $row->no_ktp ?: '-';

        $namaSuami = '-';
        if (!empty($row->keluarga) && strtoupper(trim($row->keluarga)) === 'SUAMI' && !empty($row->namakeluarga)) {
            $namaSuami = trim($row->namakeluarga);
        } else if (!empty($row->hubunganpj) && strtoupper(trim($row->hubunganpj)) === 'SUAMI' && !empty($row->p_jawab)) {
            $namaSuami = trim($row->p_jawab);
        }

        if ($namaSuami !== '-') {
            $namaSuami = strtoupper($namaSuami);
            if (!str_starts_with($namaSuami, 'TN.') && !str_starts_with($namaSuami, 'TN ')) {
                $namaSuami = 'TN. ' . $namaSuami;
            }
        }

        // 4. Alamat Lengkap
        $alamatParts = array_filter([
            $row->alamat,
            $row->nm_kel ? 'Kel. ' . $row->nm_kel : null,
            $row->nm_kec ? 'Kec. ' . $row->nm_kec : null,
            $row->nm_kab ? $row->nm_kab : null,
        ]);
        $alamatLengkap = !empty($alamatParts) ? implode(', ', $alamatParts) : ($row->alamat ?: '-');

        // 5. Umur Ibu
        $umur = '-';
        if (!empty($row->umurdaftar)) {
            $umur = $row->umurdaftar . ' TH';
        } elseif (!empty($row->tgl_lahir)) {
            $umur = Carbon::parse($row->tgl_lahir)->age . ' TH';
        }

        // 6. HPHT
        $hpht = '-';
        if (!empty($row->hpht) && $row->hpht !== '0000-00-00') {
            $hpht = Carbon::parse($row->hpht)->format('m/d/Y');
        }

        // 7. Usia Kehamilan
        $uk = '-';
        if (!empty($row->usia_kehamilan)) {
            $uk = trim($row->usia_kehamilan);
            if (!preg_match('/mgg|minggu/i', $uk)) {
                $uk .= ' MGG';
            }
        } elseif (!empty($row->hpht) && $row->hpht !== '0000-00-00') {
            $tglDaftar = Carbon::parse($row->tgl_registrasi);
            $tglHpht = Carbon::parse($row->hpht);
            $diffWeeks = floor($tglHpht->diffInDays($tglDaftar) / 7);
            if ($diffWeeks > 0 && $diffWeeks <= 45) {
                $uk = $diffWeeks . ' MGG';
            }
        }

        // 8. TFU (Kecil Masa Kehamilan & Besar Masa Kehamilan)
        $tfuRaw = $row->tfu_kebidanan ?: ($row->tfu_dokter ?: null);
        $kmk = '-';
        $bmk = '-';
        if ($tfuRaw) {
            $cleanTfu = preg_replace('/[^0-9.]/', '', $tfuRaw);
            if ($cleanTfu !== '') {
                $tfuValue = $cleanTfu . ' CM';
                preg_match('/(\d+)/', $uk, $matchesUk);
                $numericUk = !empty($matchesUk[1]) ? floatval($matchesUk[1]) : null;
                $numericTfu = floatval($cleanTfu);

                if ($numericUk && $numericTfu < ($numericUk - 3)) {
                    $kmk = $tfuValue;
                } else {
                    $bmk = $tfuValue;
                }
            } else {
                $bmk = $tfuRaw;
            }
        }

        // 9. Diagnosis source selected by the user
        $diagnosa = $this->diagnosisMode === 'custom'
            ? ($row->diagnosa_asesmen ?: '-')
            : ($row->diagnosa_dokter ?: '-');

        // 10. LiLA
        $lila = '-';
        if (!empty($row->lila)) {
            $cleanLila = preg_replace('/[^0-9.]/', '', $row->lila);
            $lila = $cleanLila ? ($cleanLila . ' CM') : $row->lila;
        }

        return [
            $this->no,
            $namaPasien,
            $nik,
            $namaSuami,
            $alamatLengkap,
            $umur,
            $hpht,
            $uk,
            $kmk,
            $bmk,
            $diagnosa,
            $lila,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:L1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '007C3C']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
        ]);

        $sheet->getStyle('I1:J1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFFF00']],
        ]);

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return [];
    }
}
