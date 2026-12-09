<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Models\PengajuanSurat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PermohonanMasukController extends Controller
{
    use PaginasiDaftar;

    /**
     * Daftar permohonan yang sudah siap diproses PPBJ.
     */
    public function index(Request $request)
    {
        $pengajuan = $this->queryPermohonanSiapPPBJ()
            ->with('pemohon')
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
     * Detail permohonan yang sudah memenuhi seluruh prasyarat PPBJ.
     */
    public function show(int $id)
    {
        $pengajuan = $this->queryPermohonanSiapPPBJ()
            ->with(['pemohon', 'dokumen'])
            ->where('pengajuan_surat.Id_pengajuan', $id)
            ->firstOrFail();

        $versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

        // Dokumen hanya ditampilkan dari versi pengajuan aktif.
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

        // Riwayat persetujuan hanya dari versi aktif.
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

        return view('ppbj.Permohonan.show', [
            'pengajuan' => $pengajuan,
            'versiAktif' => $versiAktif,
            'dokumen' => $dokumen,
            'riwayat' => $riwayat,
        ]);
    }

    /**
     * Query bersama untuk memastikan permohonan benar-benar siap diproses PPBJ.
     */
    private function queryPermohonanSiapPPBJ(): Builder
    {
        $query = PengajuanSurat::query()
            ->where(
                'pengajuan_surat.Status_surat',
                'Disetujui Wadir 2 & PPK'
            );

        // Harus memiliki alokasi MAK pada versi pengajuan aktif.
        $query->whereExists(function ($alokasi) {
            $alokasi
                ->selectRaw('1')
                ->from('alokasi_mak as am')
                ->whereColumn(
                    'am.Id_pengajuan',
                    'pengajuan_surat.Id_pengajuan'
                )
                ->whereColumn(
                    'am.Versi_pengajuan',
                    'pengajuan_surat.Versi_pengajuan'
                )
                ->whereNotNull('am.Id_MAK');
        });

        // Keputusan terakhir dari setiap tahapan harus Disetujui.
        $tahapanWajib = [
            'Wadir 2',
            'PPK',
            'Memo Wadir 2',
            'Memo PPK',
        ];

        foreach ($tahapanWajib as $tahapan) {
            $query->whereExists(function ($approval) use ($tahapan) {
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
                    ->where(
                        'ra.Tahapan_approval',
                        $tahapan
                    )
                    ->where(
                        'ra.Status_approval',
                        'Disetujui'
                    )
                    ->whereNotExists(function ($keputusanLebihBaru) use ($tahapan) {
                        $keputusanLebihBaru
                            ->selectRaw('1')
                            ->from('riwayat_approval as ra2')
                            ->whereColumn(
                                'ra2.Id_pengajuan',
                                'ra.Id_pengajuan'
                            )
                            ->whereColumn(
                                'ra2.Versi_pengajuan',
                                'ra.Versi_pengajuan'
                            )
                            ->where(
                                'ra2.Tahapan_approval',
                                $tahapan
                            )
                            ->whereColumn(
                                'ra2.Id_approval',
                                '>',
                                'ra.Id_approval'
                            );
                    });
            });
        }

        return $query;
    }
}
