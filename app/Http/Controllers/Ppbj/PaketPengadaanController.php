<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Models\AlokasiMak;
use Illuminate\Support\Facades\DB;

class PaketPengadaanController extends Controller
{
    /**
     * Menampilkan alokasi MAK yang sudah memenuhi
     * persyaratan persetujuan awal dan siap diproses PPBJ.
     */
    public function index()
    {
        $alokasi = AlokasiMak::query()
            ->with([
                'mak',
                'pengajuan.pemohon',
                'pengadaan',
            ])
            ->whereNotNull('Id_MAK')
            ->whereHas('pengajuan', function ($query) {
                $query
                    ->whereNotIn('Status_surat', ['Draft', 'Revisi', 'Ditolak'])
                    ->whereExists(function ($approval) {
                        $approval->select(DB::raw(1))
                            ->from('riwayat_approval')
                            ->whereColumn(
                                'riwayat_approval.Id_pengajuan',
                                'pengajuan_surat.Id_pengajuan'
                            )
                            ->where('Tahapan_approval', 'Wadir 2')
                            ->where('Status_approval', 'Disetujui')
                            ->whereRaw('riwayat_approval."Id_approval" = (
                                SELECT MAX(r2."Id_approval")
                                FROM riwayat_approval r2
                                WHERE r2."Id_pengajuan" = riwayat_approval."Id_pengajuan"
                                  AND r2."Tahapan_approval" = ?
                            )', ['Wadir 2']);
                    })
                    ->whereExists(function ($approval) {
                        $approval->select(DB::raw(1))
                            ->from('riwayat_approval')
                            ->whereColumn(
                                'riwayat_approval.Id_pengajuan',
                                'pengajuan_surat.Id_pengajuan'
                            )
                            ->where('Tahapan_approval', 'PPK')
                            ->where('Status_approval', 'Disetujui')
                            ->whereRaw('riwayat_approval."Id_approval" = (
                                SELECT MAX(r2."Id_approval")
                                FROM riwayat_approval r2
                                WHERE r2."Id_pengajuan" = riwayat_approval."Id_pengajuan"
                                  AND r2."Tahapan_approval" = ?
                            )', ['PPK']);
                    });
            })
            ->orderBy('Id_pengajuan')
            ->orderBy('Urutan_alokasi')
            ->get()
            ->map(function ($item) {
                $totalPaket = (float) $item->pengadaan->sum('Nominal_anggaran');

                return [
                    'id' => $item->Id_alokasi,
                    'nomor_surat' => $item->pengajuan->No_surat,
                    'unit' => $item->pengajuan->pemohon?->Asal_unit
                        ?: $item->pengajuan->Asal_surat
                        ?: '-',
                    'mak' => $item->mak->Kode_MAK
                        . ' - '
                        . $item->mak->Nama_MAK,
                    'nominal_alokasi' => (float) $item->Nominal_alokasi,
                    'total_paket' => $totalPaket,
                    'sisa_anggaran' => (float) $item->Nominal_alokasi - $totalPaket,
                    'jumlah_paket' => $item->pengadaan->count(),
                ];
            });

        return view('ppbj.paket.index', [
            'alokasi' => $alokasi,
        ]);
    }
}
