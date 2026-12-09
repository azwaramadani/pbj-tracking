<?php

namespace App\Support\Wadir2;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;

class DataPembayaran
{
    /**
     * Daftar paket pembayaran.
     * Satu baris mewakili satu Id_pengadaan.
     */
    public static function semua(string $prefixRute = 'wadir2'): Collection
    {
        $query = DB::table('pengadaan as p')
            ->join('pengajuan_surat as ps', 'ps.Id_pengajuan', '=', 'p.Id_pengajuan')
            ->leftJoin('users as u', 'u.Id_user', '=', 'p.Id_PPK_assigned')
            ->whereExists(function ($subquery) {
                $subquery->select(DB::raw(1))
                    ->from('pembayaran as pb')
                    ->whereColumn('pb.Id_pengadaan', 'p.Id_pengadaan');
            });

        // PPK hanya melihat paket yang ditugaskan kepadanya.
        if ($prefixRute === 'ppk') {
            $query->where('p.Id_PPK_assigned', Auth::id());
        }

        $paket = $query->select([
                'p.Id_pengadaan',
                'p.Jenis_pengadaan',
                'p.Nominal_anggaran',
                'p.Vendor',
                'p.Nomor_dokumen',
                'p.Id_PPK_assigned',
                'ps.No_surat',
                'ps.Tanggal_surat',
                'ps.Judul_surat',
                'ps.Asal_surat',
                'u.Nama_lengkap as nama_ppk',
            ])
            ->orderByDesc('p.Id_pengadaan')
            ->get();

        $idPengadaan = $paket->pluck('Id_pengadaan');

        $pembayaran = DB::table('pembayaran')
            ->whereIn('Id_pengadaan', $idPengadaan)
            ->orderBy('Termin_ke')
            ->get()
            ->groupBy('Id_pengadaan');

        return $paket->map(function ($item) use ($pembayaran) {
            $daftarPembayaran = $pembayaran->get($item->Id_pengadaan, collect());

            $status = self::statusPaket($daftarPembayaran);

            return [
                'id' => (int) $item->Id_pengadaan,
                'no_surat' => $item->No_surat,
                'tanggal_surat' => $item->Tanggal_surat
                    ? Carbon::parse($item->Tanggal_surat)->translatedFormat('d M Y')
                    : '-',
                'jenis' => strtolower($item->Jenis_pengadaan ?? ''),
                'judul' => $item->Judul_surat,
                'nilai' => 'Rp ' . number_format(
                    (float) $item->Nominal_anggaran,
                    0,
                    ',',
                    '.'
                ),
                'status' => $status,
            ];
        });
    }

    /**
     * Detail satu paket pembayaran berdasarkan Id_pengadaan.
     */
    public static function cari(
        int $id,
        string $prefixRute = 'wadir2'
    ): ?array {
        $query = DB::table('pengadaan as p')
            ->join('pengajuan_surat as ps', 'ps.Id_pengajuan', '=', 'p.Id_pengajuan')
            ->leftJoin('users as u', 'u.Id_user', '=', 'p.Id_PPK_assigned')
            ->where('p.Id_pengadaan', $id);

        if ($prefixRute === 'ppk') {
            $query->where('p.Id_PPK_assigned', Auth::id());
        }

        $dasar = $query->select([
                'p.Id_pengadaan',
                'p.Id_PPK_assigned',
                'p.Nominal_anggaran',
                'p.Vendor',
                'p.Nomor_dokumen',
                'ps.Id_pengajuan',
                'ps.No_surat',
                'ps.Tanggal_surat',
                'ps.Judul_surat',
                'ps.Asal_surat',
                'u.Nama_lengkap as nama_ppk',
            ])
            ->first();

        if (!$dasar) {
            return null;
        }

        $pembayaran = DB::table('pembayaran')
            ->where('Id_pengadaan', $id)
            ->orderBy('Termin_ke')
            ->get();

        if ($pembayaran->isEmpty()) {
            return null;
        }

        $status = self::statusPaket($pembayaran);

        $idPembayaran = $pembayaran->pluck('Id_pembayaran');

        $dokumen = DB::table('dokumen_file')
            ->whereIn('Id_pembayaran', $idPembayaran)
            ->orderBy('Id_dokumen')
            ->get()
            ->map(function ($item) {
                $namaFile = basename($item->File_path);
                $ekstensi = strtoupper(pathinfo($namaFile, PATHINFO_EXTENSION));

                return [
                    'judul' => $item->Kategori_dokumen,
                    'berkas' => $namaFile,
                    'tipe' => $ekstensi ?: '-',
                    'ukuran' => '-',
                    'tanggal' => $item->Tanggal_dokumen
                        ? Carbon::parse($item->Tanggal_dokumen)->translatedFormat('d M Y')
                        : '-',
                ];
            })
            ->values()
            ->all();

        $riwayat = DB::table('riwayat_approval as ra')
            ->leftJoin('users as u', 'u.Id_user', '=', 'ra.Id_user_approver')
            ->where('ra.Id_pengadaan', $id)
            ->orderByDesc('ra.Id_approval')
            ->get()
            ->groupBy('Tahapan_approval');

        $ppk = $riwayat->get('PPK', collect())->first();
        $wadir = $riwayat->get('Wadir 2', collect())->first();

        $kartuPpk = self::kartuApproval(
            'PPK',
            'Pejabat Pembuat Komitmen',
            $ppk,
            $dasar->nama_ppk ?: 'PPK yang ditugaskan'
        );

        $kartuWadir = self::kartuApproval(
            'Wadir 2',
            'Wakil Direktur 2',
            $wadir,
            'Wakil Direktur 2'
        );

        $tahapanSaya = $prefixRute === 'ppk' ? $ppk : $wadir;

        $statusSaya = $tahapanSaya
            ? strtolower($tahapanSaya->Status_approval)
            : 'menunggu';

        $bisaMemutuskan = $status === 'persetujuan'
            && $statusSaya === 'menunggu';

        $totalPembayaran = (float) $pembayaran->sum('Nominal_dibayar');

        return [
            'id' => (int) $dasar->Id_pengadaan,
            'judul' => $dasar->Judul_surat,
            'kode' => $dasar->Nomor_dokumen ?: $dasar->No_surat,
            'unit' => $dasar->Asal_surat ?: '-',
            'nilai' => 'Rp' . number_format(
                (float) $dasar->Nominal_anggaran,
                0,
                ',',
                '.'
            ),
            'vendor' => $dasar->Vendor ?: '-',
            'ppk' => $dasar->nama_ppk ?: '-',
            'catatan' => 'Persetujuan PPK dan Wadir 2 dilakukan satu kali untuk seluruh pengadaan.',

            'informasi' => [
                ['ID Pengadaan', (string) $dasar->Id_pengadaan],
                ['Nomor Surat', $dasar->No_surat],
                ['Jumlah Termin', (string) $pembayaran->count()],
                ['Total Pembayaran', 'Rp' . number_format($totalPembayaran, 0, ',', '.')],
                ['Persetujuan PPK', $kartuPpk['status'] === 'disetujui' ? $kartuPpk['waktu'] : 'Menunggu'],
                ['Status Anda', ucfirst($statusSaya)],
            ],

            'wadir2' => $kartuWadir,
            'kartu_ppk' => $kartuPpk,

            'bisa_memutuskan' => $bisaMemutuskan,

            'dokumen' => $dokumen,
        ];
    }

    /**
     * Menentukan status paket dari status seluruh termin.
     */
    private static function statusPaket(Collection $pembayaran): string
    {
        $status = $pembayaran
            ->pluck('Status_bayar')
            ->filter()
            ->unique()
            ->values();

        if ($status->isEmpty()) {
            return 'tinjauan';
        }

        if ($status->every(fn ($value) => $value === 'selesai')) {
            return 'selesai';
        }

        if ($status->contains('persetujuan')) {
            return 'persetujuan';
        }

        return strtolower((string) $status->first());
    }

    /**
     * Membentuk data kartu persetujuan.
     */
    private static function kartuApproval(
        string $judul,
        string $subjudul,
        $riwayat,
        string $penanggungJawab
    ): array {
        if (!$riwayat) {
            return [
                'judul' => $judul,
                'subjudul' => $subjudul,
                'status' => 'menunggu',
                'penanggung_jawab' => $penanggungJawab,
                'waktu' => 'Belum disetujui',
            ];
        }

        $status = strtolower($riwayat->Status_approval);

        $status = match ($status) {
            'disetujui' => 'disetujui',
            'revisi' => 'revisi',
            'ditolak' => 'ditolak',
            default => 'menunggu',
        };

        return [
            'judul' => $judul,
            'subjudul' => $subjudul,
            'status' => $status,
            'penanggung_jawab' => $riwayat->Nama_lengkap ?: $penanggungJawab,
            'waktu' => $riwayat->Tanggal_approval
                ? Carbon::parse($riwayat->Tanggal_approval)->translatedFormat('d M Y')
                : 'Belum disetujui',
        ];
    }
}
