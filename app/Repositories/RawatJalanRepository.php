<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class RawatJalanRepository
{
    public function getPoliklinik()
    {
        return DB::table('poliklinik')
            ->select('kd_poli', 'nm_poli')
            ->orderBy('nm_poli', 'asc')
            ->get();
    }

    public function getAlamatDanKontak($startDate, $endDate, $kd_poli = null)
    {
        $query = DB::table('reg_periksa')
            ->join('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->join('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->where('reg_periksa.status_lanjut', 'Ralan')
            ->whereBetween('reg_periksa.tgl_registrasi', [$startDate, $endDate]);

        if ($kd_poli) {
            $query->where('reg_periksa.kd_poli', $kd_poli);
        }

        return $query->select([
                'reg_periksa.no_rkm_medis',
                'pasien.nm_pasien',
                'poliklinik.nm_poli',
                'pasien.alamat',
                'pasien.no_tlp'
            ])
            ->distinct()
            ->orderBy('pasien.nm_pasien', 'asc');
    }

    public function getPelayananIbuHamil($startDate, $endDate, $kd_poli = null)
    {
        $query = DB::table('reg_periksa')
            ->join('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->leftJoin('kelurahan', 'pasien.kd_kel', '=', 'kelurahan.kd_kel')
            ->leftJoin('kecamatan', 'pasien.kd_kec', '=', 'kecamatan.kd_kec')
            ->leftJoin('kabupaten', 'pasien.kd_kab', '=', 'kabupaten.kd_kab')
            ->leftJoin('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->leftJoin('penilaian_awal_keperawatan_kebidanan', 'reg_periksa.no_rawat', '=', 'penilaian_awal_keperawatan_kebidanan.no_rawat')
            ->leftJoin('penilaian_medis_ralan_kandungan', 'reg_periksa.no_rawat', '=', 'penilaian_medis_ralan_kandungan.no_rawat')
            ->where('reg_periksa.status_lanjut', 'Ralan')
            ->whereBetween('reg_periksa.tgl_registrasi', [$startDate, $endDate])
            ->where('pasien.jk', 'P');

        $query->where(function ($q) {
            $q->where(function ($sq) {
                $sq->where('reg_periksa.sttsumur', 'Th')
                    ->where('reg_periksa.umurdaftar', '>=', 10);
            })->orWhereRaw('TIMESTAMPDIFF(YEAR, pasien.tgl_lahir, reg_periksa.tgl_registrasi) >= 10');
        });

        $this->applyAncVisitQualification($query, 'reg_periksa');

        if ($kd_poli) {
            $query->where('reg_periksa.kd_poli', $kd_poli);
        }

        $query->whereNotExists(function ($newerVisit) use ($startDate, $endDate, $kd_poli) {
            $newerVisit->select(DB::raw(1))
                ->from('reg_periksa as newer_reg')
                ->join('pasien as newer_pasien', 'newer_reg.no_rkm_medis', '=', 'newer_pasien.no_rkm_medis')
                ->whereColumn('newer_reg.no_rkm_medis', 'reg_periksa.no_rkm_medis')
                ->where('newer_reg.status_lanjut', 'Ralan')
                ->whereBetween('newer_reg.tgl_registrasi', [$startDate, $endDate])
                ->where('newer_pasien.jk', 'P')
                ->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('newer_reg.sttsumur', 'Th')
                            ->where('newer_reg.umurdaftar', '>=', 10);
                    })->orWhereRaw('TIMESTAMPDIFF(YEAR, newer_pasien.tgl_lahir, newer_reg.tgl_registrasi) >= 10');
                })
                ->where(function ($q) {
                    $q->whereColumn('newer_reg.tgl_registrasi', '>', 'reg_periksa.tgl_registrasi')
                        ->orWhere(function ($sameDate) {
                            $sameDate->whereColumn('newer_reg.tgl_registrasi', 'reg_periksa.tgl_registrasi')
                                ->whereColumn('newer_reg.jam_reg', '>', 'reg_periksa.jam_reg');
                        })
                        ->orWhere(function ($sameTime) {
                            $sameTime->whereColumn('newer_reg.tgl_registrasi', 'reg_periksa.tgl_registrasi')
                                ->whereColumn('newer_reg.jam_reg', 'reg_periksa.jam_reg')
                                ->whereColumn('newer_reg.no_rawat', '>', 'reg_periksa.no_rawat');
                        });
                });

            if ($kd_poli) {
                $newerVisit->where('newer_reg.kd_poli', $kd_poli);
            }

            $this->applyAncVisitQualification($newerVisit, 'newer_reg');
        });

        return $query->select([
                'reg_periksa.no_rawat',
                'reg_periksa.no_rkm_medis',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'pasien.nm_pasien',
                'pasien.no_ktp',
                'pasien.namakeluarga',
                'pasien.keluarga',
                'reg_periksa.p_jawab',
                'reg_periksa.hubunganpj',
                'pasien.alamat',
                'kelurahan.nm_kel',
                'kecamatan.nm_kec',
                'kabupaten.nm_kab',
                'reg_periksa.umurdaftar',
                'reg_periksa.sttsumur',
                'pasien.tgl_lahir',
                'penilaian_awal_keperawatan_kebidanan.hpht',
                'penilaian_awal_keperawatan_kebidanan.usia_kehamilan',
                'penilaian_awal_keperawatan_kebidanan.tfu as tfu_kebidanan',
                'penilaian_medis_ralan_kandungan.tfu as tfu_dokter',
                'penilaian_awal_keperawatan_kebidanan.lila',
            ])
            ->selectSub(
                DB::table('pemeriksaan_ralan as ralan_assessment')
                    ->join('reg_periksa as ralan_reg', 'ralan_assessment.no_rawat', '=', 'ralan_reg.no_rawat')
                    ->select('ralan_assessment.penilaian')
                    ->whereColumn('ralan_reg.no_rawat', 'reg_periksa.no_rawat')
                    ->where('ralan_reg.status_lanjut', 'Ralan')
                    ->whereNotNull('ralan_assessment.penilaian')
                    ->where('ralan_assessment.penilaian', '!=', '')
                    ->orderByDesc('ralan_assessment.tgl_perawatan')
                    ->orderByDesc('ralan_assessment.jam_rawat')
                    ->orderByDesc('ralan_assessment.no_rawat')
                    ->limit(1),
                'diagnosa_asesmen'
            )
            ->addSelect([
                'penilaian_medis_ralan_kandungan.diagnosis as diagnosa_dokter',
                'poliklinik.nm_poli'
            ])
            ->orderBy('reg_periksa.tgl_registrasi', 'asc')
            ->orderBy('reg_periksa.jam_reg', 'asc');
    }

    private function applyAncVisitQualification($query, string $registrationTable): void
    {
        $query->whereExists(function ($assessment) use ($registrationTable) {
            $assessment->select(DB::raw(1))
                ->from('pemeriksaan_ralan as anc_ralan')
                ->join('reg_periksa as anc_reg', 'anc_ralan.no_rawat', '=', 'anc_reg.no_rawat')
                ->join('poliklinik as anc_poli', 'anc_reg.kd_poli', '=', 'anc_poli.kd_poli')
                ->whereColumn('anc_reg.no_rawat', "{$registrationTable}.no_rawat")
                ->where('anc_reg.status_lanjut', 'Ralan')
                ->whereNotNull('anc_ralan.penilaian')
                ->where('anc_ralan.penilaian', '!=', '')
                ->whereRaw("UPPER(anc_ralan.penilaian) REGEXP ?", ['(^|[^[:alnum:]])UK[[:space:]]*[0-9]+'])
                ->where('anc_poli.nm_poli', 'LIKE', '%Obstetri%')
                ->where('anc_poli.nm_poli', 'LIKE', '%Ginekologi%');
        });
    }
}
