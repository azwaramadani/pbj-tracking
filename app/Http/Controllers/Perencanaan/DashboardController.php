<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Perencanaan\DataPerencanaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private const FILTER_STATUS = ['diproses', 'selesai', 'tinjauan'];

    private const PER_HALAMAN = 6;

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $status = in_array($status, self::FILTER_STATUS, true) ? $status : '';

        $hasil = DataPerencanaan::daftar()
            ->when(
                $q !== '',
                fn ($c) => $c->filter(
                    fn (array $p) =>
                        stripos((string) $p['no_surat'], $q) !== false
                        || stripos((string) $p['judul'], $q) !== false
                )
            )
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->values();

        $total = $hasil->count();
        $totalHalaman = max(1, (int) ceil($total / self::PER_HALAMAN));
        $halaman = min(
            max(1, (int) $request->query('page', 1)),
            $totalHalaman
        );

        $baris = $hasil->forPage($halaman, self::PER_HALAMAN)->values();

        // Permohonan yang sudah disetujui Wadir 2 dan PPK.
        $statusDisetujui = 'Disetujui Wadir 2 & PPK';

        // Sudah disetujui, tetapi belum memiliki alokasi MAK.
        $menungguMak = PengajuanSurat::query()
            ->where('Status_surat', $statusDisetujui)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('alokasi_mak')
                    ->whereColumn(
                        'alokasi_mak.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    );
            })
            ->count();

        // Sudah memiliki setidaknya satu alokasi MAK.
        $makSelesai = PengajuanSurat::query()
            ->where('Status_surat', $statusDisetujui)
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('alokasi_mak')
                    ->whereColumn(
                        'alokasi_mak.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    );
            })
            ->count();

        // Jumlah permohonan berdasarkan status yang tersimpan di database.
        $perluDirevisi = PengajuanSurat::where('Status_surat', 'Revisi')->count();
        $permohonanDitolak = PengajuanSurat::where('Status_surat', 'Ditolak')->count();

        return view('perencanaan.dashboard', [
            'ringkasan' => [
                ['jumlah' => $menungguMak, 'label' => "Menunggu\nMAK"],
                ['jumlah' => $makSelesai, 'label' => "MAK\nSelesai"],
                ['jumlah' => $perluDirevisi, 'label' => "Perlu\nDirevisi"],
                ['jumlah' => $permohonanDitolak, 'label' => "Permohonan\nDitolak"],
            ],
            'permohonan' => $baris,
            'totalPermohonan' => $total,
            'paginasi' => [
                'halaman' => $halaman,
                'total_halaman' => $totalHalaman,
                'dari' => $total === 0
                    ? 0
                    : ($halaman - 1) * self::PER_HALAMAN + 1,
                'sampai' => ($halaman - 1) * self::PER_HALAMAN + $baris->count(),
                'total' => $total,
            ],
            'filter' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }
}
