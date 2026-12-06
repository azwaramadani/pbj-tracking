<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Models\PengajuanSurat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PermohonanMasukController extends Controller
{
    use PaginasiDaftar;

    /**
     * Menampilkan permohonan yang sudah mendapat
     * persetujuan awal Wadir 2 dan PPK.
     */
    public function index(Request $request)
    {
        $pengajuan = PengajuanSurat::query()
            ->with('pemohon')
            ->where(
                'pengajuan_surat.Status_surat',
                'Disetujui Wadir 2 & PPK'
            )
            ->whereExists(function ($approval) {
                $approval
                    ->selectRaw('1')
                    ->from('riwayat_approval as ra')
                    ->whereColumn(
                        'ra.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    )
                    ->whereColumn(
                        'ra.Versi_pengajuan',
                        'pengajuan_surat.Versi_pengajuan'
                    )
                    ->where('ra.Tahapan_approval', 'Wadir 2')
                    ->where('ra.Status_approval', 'Disetujui')
                    ->whereRaw(
                        '"ra"."Id_approval" = (
                            SELECT MAX(ra2."Id_approval")
                            FROM "riwayat_approval" AS ra2
                            WHERE ra2."Id_pengajuan" = "ra"."Id_pengajuan"
                              AND ra2."Versi_pengajuan" = "ra"."Versi_pengajuan"
                              AND ra2."Tahapan_approval" = ?
                        )',
                        ['Wadir 2']
                    );
            })
            ->whereExists(function ($approval) {
                $approval
                    ->selectRaw('1')
                    ->from('riwayat_approval as ra')
                    ->whereColumn(
                        'ra.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    )
                    ->whereColumn(
                        'ra.Versi_pengajuan',
                        'pengajuan_surat.Versi_pengajuan'
                    )
                    ->where('ra.Tahapan_approval', 'PPK')
                    ->where('ra.Status_approval', 'Disetujui')
                    ->whereRaw(
                        '"ra"."Id_approval" = (
                            SELECT MAX(ra2."Id_approval")
                            FROM "riwayat_approval" AS ra2
                            WHERE ra2."Id_pengajuan" = "ra"."Id_pengajuan"
                              AND ra2."Versi_pengajuan" = "ra"."Versi_pengajuan"
                              AND ra2."Tahapan_approval" = ?
                        )',
                        ['PPK']
                    );
            })
            ->orderByDesc('pengajuan_surat.Id_pengajuan')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->Id_pengajuan,
                    'no_surat' => $item->No_surat ?? '-',
                    'tanggal' => $item->Tanggal_surat
                        ? $item->Tanggal_surat->format('d/m/Y')
                        : '-',
                    'judul' => $item->Judul_surat ?? '-',
                    'pemohon' => $item->pemohon?->Nama_lengkap ?? '-',
                    'unit' => $item->pemohon?->Asal_unit
                        ?: $item->Asal_surat
                        ?: '-',
                    'nominal' => (float) $item->Nominal_pengadaan,
                    'status' => $item->Status_surat,
                ];
            });

        $hasil = $this->paginasiDaftar(
            $request,
            $pengajuan,
            []
        );

        return view('ppbj.Permohonan.index', $hasil);
    }

        /**
     * Menampilkan detail permohonan masuk untuk PPBJ.
     */
    public function show(int $id)
    {
        // 1. Ambil pengajuan yang memenuhi syarat antrean PPBJ.
        $pengajuan = PengajuanSurat::with(['pemohon', 'dokumen'])
            ->where('pengajuan_surat.Id_pengajuan', $id)
            ->where(
                'pengajuan_surat.Status_surat',
                'Disetujui Wadir 2 & PPK'
            )

            // Persetujuan terakhir Wadir 2 harus Disetujui.
            ->whereExists(function ($approval) {
                $approval
                    ->selectRaw('1')
                    ->from('riwayat_approval as ra')
                    ->whereColumn(
                        'ra.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    )
                    ->whereColumn(
                        'ra.Versi_pengajuan',
                        'pengajuan_surat.Versi_pengajuan'
                    )
                    ->where('ra.Tahapan_approval', 'Wadir 2')
                    ->where('ra.Status_approval', 'Disetujui')
                    ->whereRaw(
                        '"ra"."Id_approval" = (
                            SELECT MAX(ra2."Id_approval")
                            FROM "riwayat_approval" AS ra2
                            WHERE ra2."Id_pengajuan" = "ra"."Id_pengajuan"
                              AND ra2."Versi_pengajuan" = "ra"."Versi_pengajuan"
                              AND ra2."Tahapan_approval" = ?
                        )',
                        ['Wadir 2']
                    );
            })

            // Persetujuan terakhir PPK harus Disetujui.
            ->whereExists(function ($approval) {
                $approval
                    ->selectRaw('1')
                    ->from('riwayat_approval as ra')
                    ->whereColumn(
                        'ra.Id_pengajuan',
                        'pengajuan_surat.Id_pengajuan'
                    )
                    ->whereColumn(
                        'ra.Versi_pengajuan',
                        'pengajuan_surat.Versi_pengajuan'
                    )
                    ->where('ra.Tahapan_approval', 'PPK')
                    ->where('ra.Status_approval', 'Disetujui')
                    ->whereRaw(
                        '"ra"."Id_approval" = (
                            SELECT MAX(ra2."Id_approval")
                            FROM "riwayat_approval" AS ra2
                            WHERE ra2."Id_pengajuan" = "ra"."Id_pengajuan"
                              AND ra2."Versi_pengajuan" = "ra"."Versi_pengajuan"
                              AND ra2."Tahapan_approval" = ?
                        )',
                        ['PPK']
                    );
            })
            ->firstOrFail();

        // 2. Tentukan versi pengajuan yang sedang aktif.
        $versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

        // 3. Ambil dokumen hanya dari versi aktif.
        $dokumen = $pengajuan->dokumen
            ->where('Versi_pengajuan', $versiAktif)
            ->sortBy('Id_dokumen')
            ->map(function ($item) {
                $path = $item->File_path;

                $tersedia = $path
                    && Storage::disk('public')->exists($path);

                return [
                    'kategori' => $item->Kategori_dokumen ?? '-',
                    'nama_file' => $path
                        ? basename($path)
                        : '-',
                    'tersedia' => (bool) $tersedia,
                    'url' => $tersedia
                        ? Storage::disk('public')->url($path)
                        : null,
                ];
            })
            ->values();

        // 4. Ambil riwayat persetujuan versi aktif.
        $riwayat = DB::table('riwayat_approval')
            ->leftJoin(
                'users',
                'riwayat_approval.Id_user_approver',
                '=',
                'users.Id_user'
            )
            ->where(
                'riwayat_approval.Id_pengajuan',
                $pengajuan->Id_pengajuan
            )
            ->where(
                'riwayat_approval.Versi_pengajuan',
                $versiAktif
            )
            ->select(
                'riwayat_approval.Id_approval',
                'riwayat_approval.Tahapan_approval',
                'riwayat_approval.Tanggal_approval',
                'riwayat_approval.Status_approval',
                'riwayat_approval.Catatan',
                'users.Nama_lengkap'
            )
            ->orderBy('riwayat_approval.Tanggal_approval')
            ->orderBy('riwayat_approval.Id_approval')
            ->get();

        // 5. Kirim data ke halaman detail.
        return view('ppbj.Permohonan.show', [
            'pengajuan' => $pengajuan,
            'versiAktif' => $versiAktif,
            'dokumen' => $dokumen,
            'riwayat' => $riwayat,
        ]);
    }
}
