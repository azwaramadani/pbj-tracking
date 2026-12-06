<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Models\Pengadaan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use PaginasiDaftar;

    /**
     * Dashboard PPBJ:
     * - Mengambil data pengadaan dari database
     * - Menghitung ringkasan berdasarkan status
     * - Menampilkan jenis pengadaan dan PIC
     * - Mendukung pencarian, filter status, dan paginasi
     */
    public function index(Request $request)
    {
       $pengadaans = Pengadaan::with([
    'pengajuan',
    'penugasanPP.petugas',
    'penugasanPPK.petugas',
])
            ->orderByDesc('Id_pengadaan')
            ->get();

        /*
         * Ubah data Eloquent menjadi Collection array
         * sesuai format yang dibutuhkan PaginasiDaftar.
         */
        $semuaBaris = $pengadaans->map(function ($pengadaan) {
            $pengajuan = $pengadaan->pengajuan;

            $status = strtolower(
                trim((string) $pengadaan->Status_pengadaan)
            );

            $tanggalSurat = $pengajuan?->Tanggal_surat;

            if ($tanggalSurat) {
                $tanggalSurat = \Illuminate\Support\Carbon::parse(
                    $tanggalSurat
                )->format('d/m/Y');
            } else {
                $tanggalSurat = '-';
            }

            return [
                'id' => $pengadaan->Id_pengadaan,

                'no_surat' => $pengajuan?->No_surat ?? '-',

                'tgl_surat' => $tanggalSurat,

                'jenis' => strtolower(
                    trim((string) $pengadaan->Jenis_pengadaan)
                ),

                'judul' => $pengajuan?->Judul_surat
                    ?? $pengajuan?->Tujuan_pengadaan
                    ?? '-',

                'status' => $status !== ''
                    ? $status
                    : 'diproses',

                'pp' => $pengadaan
    ->penugasanPP
    ?->petugas
    ?->Nama_lengkap ?? '-',

'ppk' => $pengadaan
    ->penugasanPPK
    ?->petugas
    ?->Nama_lengkap ?? '-',
            ];
        });

        /*
         * Ringkasan dashboard dihitung dari data database.
         */
        $jumlahStatus = $semuaBaris->countBy('status');

        $ringkasan = [
            [
                'jumlah' => $jumlahStatus->get('tinjauan', 0),
                'label' => "Menunggu\nTinjauan",
            ],
            [
                'jumlah' => $jumlahStatus->get('diproses', 0),
                'label' => "Kontrak\nAktif",
            ],
            [
                'jumlah' => $jumlahStatus->get('revisi', 0),
                'label' => "Perlu\nDirevisi",
            ],
            [
                'jumlah' => $jumlahStatus->get('selesai', 0),
                'label' => "Upload\nSelesai",
            ],
        ];

        /*
         * Pencarian, filter status, dan paginasi
         * tetap menggunakan trait yang sudah ada.
         */
        $daftar = $this->paginasiDaftar(
            $request,
            $semuaBaris,
            [
                'diproses',
                'revisi',
                'selesai',
                'tinjauan',
            ]
        );

        return view('ppbj.dashboard', [
            'ringkasan' => $ringkasan,
        ] + $daftar);
    }
}