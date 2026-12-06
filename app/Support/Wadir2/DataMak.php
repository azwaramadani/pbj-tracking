<?php

namespace App\Support\Wadir2;

use App\Models\PengajuanSurat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DataMak
{
    /**
     * Menggabungkan keputusan Memo Wadir 2 dan Memo PPK.
     *
     * Prioritas:
     * Ditolak > Revisi > Disetujui > Menunggu.
     */
    private static function statusGabungan(
        ?string $statusWadir,
        ?string $statusPpk
    ): string {
        if (
            $statusWadir === 'Ditolak' ||
            $statusPpk === 'Ditolak'
        ) {
            return 'ditolak';
        }

        if (
            $statusWadir === 'Revisi' ||
            $statusPpk === 'Revisi'
        ) {
            return 'revisi';
        }

        if (
            $statusWadir === 'Disetujui' &&
            $statusPpk === 'Disetujui'
        ) {
            return 'selesai';
        }

        if (
            $statusWadir === 'Disetujui' ||
            $statusPpk === 'Disetujui'
        ) {
            return 'menunggu_approve';
        }

        return 'tinjau';
    }

    /**
     * Mengambil keputusan memo pada versi pengajuan aktif.
     */
    private static function keputusanMemo(
        int $idPengajuan,
        int $versi
    ): Collection {
        return DB::table('riwayat_approval')
            ->where('Id_pengajuan', $idPengajuan)
            ->where('Versi_pengajuan', $versi)
            ->whereIn('Tahapan_approval', [
                'Memo Wadir 2',
                'Memo PPK',
            ])
            ->orderByDesc('Id_approval')
            ->get();
    }

    /**
     * Daftar pengajuan yang sudah disetujui pada tahap awal
     * dan sudah memiliki alokasi MAK dari Perencanaan.
     */
    public static function daftar(): Collection
    {
        $pengajuan = PengajuanSurat::query()
            ->with([
                'pemohon.unit',
                'alokasiMak.mak',
            ])
            ->where(
            'Status_surat',
            'Disetujui Wadir 2 & PPK'
            )

            ->whereHas('alokasiMak')
            ->orderByDesc('Tanggal_surat')
            ->get();

        if ($pengajuan->isEmpty()) {
            return collect();
        }

        $approval = DB::table('riwayat_approval')
            ->whereIn(
                'Id_pengajuan',
                $pengajuan->pluck('Id_pengajuan')
            )
            ->whereIn('Tahapan_approval', [
                'Memo Wadir 2',
                'Memo PPK',
            ])
            ->orderByDesc('Id_approval')
            ->get();

        return $pengajuan->map(function ($item) use ($approval) {
            $versi = (int) ($item->Versi_pengajuan ?? 1);

            $keputusanWadir = $approval->first(function ($row) use ($item, $versi) {
                return (int) $row->Id_pengajuan === (int) $item->Id_pengajuan
                    && (int) ($row->Versi_pengajuan ?? 1) === $versi
                    && $row->Tahapan_approval === 'Memo Wadir 2';
            });

            $keputusanPpk = $approval->first(function ($row) use ($item, $versi) {
                return (int) $row->Id_pengajuan === (int) $item->Id_pengajuan
                    && (int) ($row->Versi_pengajuan ?? 1) === $versi
                    && $row->Tahapan_approval === 'Memo PPK';
            });

            $status = self::statusGabungan(
                $keputusanWadir->Status_approval ?? null,
                $keputusanPpk->Status_approval ?? null
            );

            return [
                'id' => $item->Id_pengajuan,
                'no_surat' => $item->No_surat ?? '-',
                'tgl_surat' => $item->Tanggal_surat
                    ? $item->Tanggal_surat->format('d M Y')
                    : '-',
                'unit' => $item->pemohon?->unit?->Nama_unit
                    ?? $item->pemohon?->Asal_unit
                    ?? '-',
                'judul' => $item->Judul_surat ?? '-',
                'status' => $status,
                'tgl_kirim' => $item->Tanggal_surat
                    ? $item->Tanggal_surat->format('d M Y')
                    : '-',
            ];
        });
    }

    /**
     * Detail pengajuan MAK.
     */
    public static function cari(int $id): ?array
    {
        $item = PengajuanSurat::query()
            ->with([
                'pemohon.unit',
                'alokasiMak.mak',
                'dokumen',
            ])
            ->where(
             'Status_surat',
             'Disetujui Wadir 2 & PPK'
            )
            ->whereHas('alokasiMak')
            ->find($id);

        if (!$item) {
            return null;
        }

        $versi = (int) ($item->Versi_pengajuan ?? 1);

        $approval = self::keputusanMemo($id, $versi);

        $approvalWadir = $approval->firstWhere(
            'Tahapan_approval',
            'Memo Wadir 2'
        );

        $approvalPpk = $approval->firstWhere(
            'Tahapan_approval',
            'Memo PPK'
        );

        $status = self::statusGabungan(
            $approvalWadir->Status_approval ?? null,
            $approvalPpk->Status_approval ?? null
        );

        // Hanya dokumen dari versi pengajuan aktif yang ditampilkan.
// Dokumen terbaru diprioritaskan.
$dokumenAktif = $item->dokumen
    ->filter(fn ($dokumen) =>
        (int) ($dokumen->Versi_pengajuan ?? 1) === $versi
    )
    ->sortByDesc('Id_dokumen')
    ->values();

$dokumenWadir = $dokumenAktif->firstWhere(
    'Kategori_dokumen',
    'Memo Wadir 2'
);

$dokumenPpk = $dokumenAktif->firstWhere(
    'Kategori_dokumen',
    'Memo PPK'
);

        // Lampiran pengajuan selain dokumen memo.
        $lampiran = $dokumenAktif
            ->reject(fn ($dokumen) => in_array(
                $dokumen->Kategori_dokumen,
                ['Memo Wadir 2', 'Memo PPK']
            ))
            ->map(fn ($dokumen) => [
                'id' => $dokumen->Id_dokumen,
                'nama' => basename($dokumen->File_path),
                'ukuran' => self::ukuranFile($dokumen->File_path),
                'kategori' => $dokumen->Kategori_dokumen,
                'path' => $dokumen->File_path,
            ])
            ->values()
            ->all();

        $alokasi = $item->alokasiMak;

        $daftarMak = $alokasi->map(function ($baris) {
    return [
        'kode' => $baris->mak?->Kode_MAK ?? '-',
        'nama' => $baris->mak?->Nama_MAK ?? 'MAK tidak ditemukan',
        'nominal' => (float) $baris->Nominal_alokasi,
        'nominal_format' => number_format(
            (float) $baris->Nominal_alokasi,
            0,
            ',',
            '.'
        ),
    ];
});

        $totalAlokasi = $alokasi->sum('Nominal_alokasi');

        return [
            'id' => $item->Id_pengajuan,
            'versi' => $versi,
            'status' => $status,
            'nomor_surat' => $item->No_surat ?? '-',
            'unit_pengaju' => $item->pemohon?->unit?->Nama_unit
                ?? $item->pemohon?->Asal_unit
                ?? '-',
            'judul' => $item->Judul_surat ?? '-',
            'tujuan' => $item->Tujuan_pengadaan ?? '-',
            'total_anggaran' => self::formatRupiah(
    filled($item->Nominal_pengadaan)
        ? $item->Nominal_pengadaan
        : $totalAlokasi
),
            'lampiran' => $lampiran,
            'pengaju' => [
                'nama' => $item->pemohon?->Nama_lengkap ?? '-',
                'nip' => $item->pemohon?->NIP ?? '-',
                'inisial' => self::inisial(
                    $item->pemohon?->Nama_lengkap
                ),
            ],
            'anggaran' => [
            'daftar' => $daftarMak->values()->all(),
            'jumlah_alokasi' => number_format(
            (float) $totalAlokasi,
            0,
            ',',
            '.'
        ),
],
            'memo' => $dokumenWadir ? [
                'nama' => basename($dokumenWadir->File_path),
                'ukuran' => self::ukuranFile($dokumenWadir->File_path),
                'path' => $dokumenWadir->File_path,
            ] : null,
            'memo_ppk' => $dokumenPpk ? [
                'nama' => basename($dokumenPpk->File_path),
                'ukuran' => self::ukuranFile($dokumenPpk->File_path),
                'path' => $dokumenPpk->File_path,
            ] : null,
            'wadir' => [
                'judul' => 'Wadir 2',
                'subjudul' => 'Persetujuan Memo',
                'status' => self::statusKeputusan(
                    $approvalWadir->Status_approval ?? null
                ),

                'penanggung_jawab' => '-',
                'waktu' => $approvalWadir?->Tanggal_approval
                    ? date(
                        'd F Y',
                        strtotime($approvalWadir->Tanggal_approval)
                 )
                : 'Belum memberikan keputusan',
            ],
            'ppk' => [
                'judul' => 'PPK',
                'subjudul' => 'Persetujuan Memo',
                'status' => self::statusKeputusan(
                    $approvalPpk->Status_approval ?? null
                ),
                'penanggung_jawab' => '-',
                'waktu' => $approvalPpk?->Tanggal_approval
                    ? date(
                        'd F Y',
                        strtotime($approvalPpk->Tanggal_approval)
                    )
                    : 'Belum memberikan keputusan',
            ],
        ];
    }

    private static function statusKeputusan(?string $status): string
    {
        return match ($status) {
            'Disetujui' => 'disetujui',
            'Revisi' => 'revisi',
            'Ditolak' => 'ditolak',
            default => 'menunggu',
        };
    }

    private static function formatRupiah($nominal): string
    {
        $angka = (float) preg_replace(
            '/\D/',
            '',
            (string) $nominal
        );

        return 'Rp ' . number_format($angka, 0, ',', '.') . ',00';
    }

    private static function ukuranFile(?string $path): string
    {
        if (!$path || !Storage::disk('public')->exists($path)) {
            return '-';
        }

        $bytes = Storage::disk('public')->size($path);

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }

        return number_format($bytes / 1024, 0) . ' KB';
    }

    private static function inisial(?string $nama): string
    {
        if (!$nama) {
            return '-';
        }

        return collect(explode(' ', $nama))
            ->filter()
            ->take(2)
            ->map(fn ($kata) => strtoupper(substr($kata, 0, 1)))
            ->implode('');
    }
}
