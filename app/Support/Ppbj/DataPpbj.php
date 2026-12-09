<?php

namespace App\Support\Ppbj;

use App\Support\Ppk\DataTahap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

/**
 * Sumber data contoh (dummy) untuk role PPBJ: Dashboard (pengadaan), Kontrak & SPK, dan Pembayaran.
 *
 * Id pengadaan 901-934, kontrak 951-984, pembayaran 1001-1034. Lima baris pertama tiap daftar persis seperti mockup;
 * sisanya dibangkitkan agar paginasi dapat dicoba.
 *   Pengadaan  : diproses | revisi | selesai | tinjauan
 *   Kontrak    : tinjauan (perlu unggah) | diproses | selesai
 *   Pembayaran : tinjauan (perlu unggah) | persetujuan | diproses (siap terbit perintah) | pembayaran (menunggu Keuangan) | selesai
 * Saat model Eloquent tersedia, ganti isi method di sini dengan query beserta relasinya.
 */
class DataPpbj
{
    private const SPK = ['SPK/PBJ-PLK/2026/02/001', 'SPK/PBJ-PLK/2026/01/018'];

    /** Daftar pengadaan untuk Dashboard PPBJ (34 data) */
    public static function pengadaan(): Collection
    {
        static $cache = null;

        return $cache ??= collect(range(0, 33))->map(function (int $i) {
            $mockup = [
                ['jasa', 'diproses', 'Andi Wijaya, S.E.'], ['jasa', 'revisi', 'Budi Setiawan, M.T.'],
                ['barang', 'selesai', 'Andi Wijaya, S.E.'], ['jasa', 'tinjauan', 'Budi Setiawan, M.T.'],
                ['barang', 'selesai', 'Andi Wijaya, S.E.'],
            ];
            [$jenis, $status, $pic] = $mockup[$i] ?? [
                $i % 2 ? 'barang' : 'jasa', ['diproses', 'revisi', 'selesai', 'tinjauan'][$i % 4], $i % 3 ? 'Andi Wijaya, S.E.' : 'Budi Setiawan, M.T.',
            ];

            return [
                'id' => 901 + $i, 'no_surat' => '021/SPK/PHB-JBT/X/2026', 'tgl_surat' => '10 Okt 2026',
                'jenis' => $jenis, 'judul' => 'Pengadaan Komputer Lab', 'status' => $status, 'pic' => $pic,
            ];
        });
    }

    /** Daftar kontrak untuk Dashboard Kontrak & SPK (34 data) */
    public static function kontrak(): Collection
    {
        static $cache = null;

        return $cache ??= self::daftarSpk(951, ['tinjauan', 'tinjauan', 'diproses', 'selesai', 'selesai'], ['tinjauan', 'diproses', 'selesai']);
    }

    /** Daftar pembayaran untuk Dashboard Pembayaran (34 data) */
    /** Daftar pembayaran berdasarkan termin pengadaan */
public static function pembayaran(): Collection
{
    return DB::table('termin_pengadaan as t')
        ->join('pengadaan as p', 'p.Id_pengadaan', '=', 't.Id_pengadaan')
        ->join('pengajuan_surat as ps', 'ps.Id_pengajuan', '=', 'p.Id_pengajuan')
        ->leftJoin('pembayaran as pb', function ($join) {
            $join->on('pb.Id_pengadaan', '=', 't.Id_pengadaan')
                ->on('pb.Termin_ke', '=', 't.Termin_ke');
        })
        ->select([
            't.Id_termin_pengadaan',
            't.Termin_ke',
            't.Nominal_termin',
            'p.Id_pengadaan',
            'p.Nomor_dokumen',
            'p.Vendor',
            'ps.No_surat',
            'ps.Tanggal_surat',
            'ps.Judul_surat',
            'pb.Id_pembayaran',
            'pb.Status_bayar',
        ])
        ->orderBy('p.Id_pengadaan')
        ->orderBy('t.Termin_ke')
        ->get()
        ->map(function ($item) {
            return [
                'id' => (int) $item->Id_termin_pengadaan,
                'pembayaran_id' => $item->Id_pembayaran,
                'id_pengadaan' => (int) $item->Id_pengadaan,
                'termin_ke' => (int) $item->Termin_ke,
                'nominal_termin' => (float) $item->Nominal_termin,
                'no_surat' => $item->No_surat,
                'tgl_surat' => $item->Tanggal_surat
                    ? Carbon::parse($item->Tanggal_surat)->translatedFormat('d M Y')
                    : '-',
                'nomor_spk' => $item->Nomor_dokumen ?: '-',
                'judul' => $item->Judul_surat,
                'vendor' => $item->Vendor ?: '-',
                'status' => $item->Id_pembayaran
                    ? ($item->Status_bayar ?: 'tinjauan')
                    : 'tinjauan',
                'tanggal' => $item->Tanggal_surat
                    ? Carbon::parse($item->Tanggal_surat)->translatedFormat('d M Y')
                    : '-',
            ];
        });
}

    private static function daftarSpk(int $idAwal, array $mockup, array $siklus): Collection
    {
        return collect(range(0, 33))->map(fn (int $i) => [
            'id'        => $idAwal + $i,
            'no_surat'  => '021/SPK/PHB-JBT/X/2026',
            'tgl_surat' => '10 Okt 2026',
            'nomor_spk' => self::SPK[($i === 0 || $i === 3 ? 0 : ($i < 5 ? 1 : $i % 2))],
            'judul'     => 'Pengadaan Komputer Lab',
            'status'    => $mockup[$i] ?? $siklus[$i % count($siklus)],
            'tanggal'   => '14 Feb 2026',
        ]);
    }

    // ----- Detail -----

    /** Pencatatan Metode Pengadaan untuk satu pengadaan; null jika tidak ditemukan */
    public static function detailPengadaan(int $id): ?array
    {
        $dasar = self::pengadaan()->firstWhere('id', $id);

        if ($dasar === null) {
            return null;
        }

        return [
            'id'     => $dasar['id'],
            'status' => $dasar['status'],
            ...self::ringkasanPengadaan(),
            'metode'         => 'Inaproc',
            'opsi_metode'    => ['Pengadaan Langsung', 'Inaproc', 'SPSE', 'Tender', 'Non-Tender'],
            'jenis'          => 'Barang',
            'opsi_jenis'     => ['Barang', 'Jasa'],
            'anggaran_akhir' => 'Rp. 350.000.000,00',
            'vendor'         => 'Omi Pnj',
            'catatan'        => 'Pemesanan 30 unit PC dicatat melalui Inaproc. Hasil negosiasi dan dokumen pemesanan akan diunggah setelah proses eksternal selesai.',
            // Dokumen resmi yang sudah diunggah (ditampilkan hanya-baca pada status tinjauan)
            'dokumen_resmi'  => ['judul' => 'Surat Pesanan', 'keterangan' => 'Surat_Pesanan_AI_0145.pdf · PDF · 1,2 MB · 14 Okt 2026'],
            // Permintaan perbaikan dari PPK; hanya ada pada status revisi
            'revisi'         => $dasar['status'] === 'revisi' ? [
                'diminta_oleh'     => 'Budi Setiawan',
                'peninjau'         => 'PPK — Budi Setiawan',
                'waktu'            => '14 Oktober 2026 09:30 WIB',
                'penanggung_jawab' => 'PPBJ — Mahfudh Al Rafif',
                'catatan'          => 'Lengkapi klausul garansi minimum 3 tahun dan rincian layanan purna jual pada spesifikasi teknis.',
            ] : null,
        ];
    }

    /** Detail Kontrak untuk satu kontrak (bentuk data sama dengan tahap 7 Tracking PPK); null jika tidak ditemukan */
    public static function detailKontrak(int $id): ?array
    {
        $dasar = self::kontrak()->firstWhere('id', $id);

        return $dasar === null ? null : array_merge(DataTahap::kontrak(), [
            'id' => $dasar['id'], 'status' => $dasar['status'], 'pengadaan_id' => 901,
        ]);
    }

    /** Opsi untuk form Unggah / Edit Kontrak & SPK */
    public static function formKontrak(): array
    {
        return [
            'nomor_dokumen'    => 'KTR/PBJ/2026/0145',
            'nomor_pengadaan'  => 'PBJ-2026-0145',
            'opsi_pengadaan'   => ['PBJ-2026-0145', 'PBJ-2026-0146', 'PBJ-2026-0147'],
            'nilai'            => 'Rp450.000.000',
            'status'           => 'Kontrak Terbit',
            'opsi_status'      => ['Kontrak Terbit', 'Menunggu Pengiriman', 'Barang Diterima', 'Selesai'],
            'tanggal_terbit'   => '2026-10-16',
            'tanggal_mulai'    => '2026-10-16',
            'target_pengiriman' => '2026-10-27',
            'tanggal_pengingat' => '2026-10-27',
        ];
    }

    /** Detail pembayaran untuk satu pembayaran; null jika tidak ditemukan */
    /** Detail pembayaran berdasarkan ID termin */
public static function detailPembayaran(int $id): ?array
{
    $dasar = DB::table('termin_pengadaan as t')
        ->join('pengadaan as p', 'p.Id_pengadaan', '=', 't.Id_pengadaan')
        ->join('pengajuan_surat as ps', 'ps.Id_pengajuan', '=', 'p.Id_pengajuan')
->leftJoin('penugasan_ppk as tp', 'tp.Id_pengadaan', '=', 'p.Id_pengadaan')
->leftJoin('users as u', 'u.Id_user', '=', 'tp.Id_user_ppk')
->leftJoin('pembayaran as pb', function ($join) {
            $join->on('pb.Id_pengadaan', '=', 't.Id_pengadaan')
                ->on('pb.Termin_ke', '=', 't.Termin_ke');
        })
        ->where('t.Id_termin_pengadaan', $id)
        ->select([
            't.Id_termin_pengadaan',
            't.Id_pengadaan',
            't.Termin_ke',
            'u.Nama_lengkap as ppk',
            't.Nominal_termin',
            'p.Nomor_dokumen',
            'p.Vendor',
            'ps.Id_pengajuan',
            'ps.No_surat',
            'ps.Tanggal_surat',
            'ps.Judul_surat',
            'ps.Asal_surat',
            'pb.Id_pembayaran',
            'pb.Status_bayar',
        ])
        ->first();

    if (!$dasar) {
        return null;
    }

    $status = $dasar->Id_pembayaran
        ? ($dasar->Status_bayar ?: 'tinjauan')
        : 'tinjauan';

    $dokumen = $dasar->Id_pembayaran
        ? DB::table('dokumen_file')
            ->where('Id_pembayaran', $dasar->Id_pembayaran)
            ->orderBy('Id_dokumen')
            ->get()
            ->map(function ($item) {
                $namaFile = basename($item->File_path);

                return [
                    'judul' => $item->Kategori_dokumen,
                    'keterangan' => $namaFile . ' · ' .
                        ($item->Tanggal_dokumen
                            ? Carbon::parse($item->Tanggal_dokumen)->translatedFormat('d M Y')
                            : '-'),
                ];
            })
            ->values()
            ->all()
        : [];

    $nominal = (float) $dasar->Nominal_termin;
    $nominalFormat = 'Rp' . number_format($nominal, 0, ',', '.');

    return [
        'id' => (int) $dasar->Id_termin_pengadaan,
        'pembayaran_id' => $dasar->Id_pembayaran,
        'id_pengadaan' => (int) $dasar->Id_pengadaan,
        'id_pengajuan' => (int) $dasar->Id_pengajuan,
        'termin_ke' => (int) $dasar->Termin_ke,
        'nominal_termin' => $nominal,
        'status' => $status,

        'judul' => $dasar->Judul_surat,
        'kode' => $dasar->No_surat,
        'unit' => $dasar->Asal_surat ?: '-',
        'nilai' => $nominalFormat,
        'vendor' => $dasar->Vendor ?: '-',
        'ppk' => $dasar->ppk ?: '-',
        'kontrak_id' => null,
        'kontrak' => $dasar->Nomor_dokumen ?: '-',

        'penerimaan' => '-',
        'catatan_terima' => '-',
        'catatan_paket' => 'Persetujuan PPK dan Wadir 2 dilakukan satu kali untuk seluruh pengadaan.',

        'dokumen_unggah' => $dokumen,
        'dokumen_paket' => $dokumen,

        'penerbit' => '-',
        'tujuan' => 'Bagian Keuangan',
        'total' => $nominalFormat,
        'id_paket' => '-',
        'nomor_perintah' => '-',

        'perintah' => [
            ['Termin', 'Termin ke-' . $dasar->Termin_ke],
            ['Nomor Surat', $dasar->No_surat],
            ['Nomor Pengadaan', (string) $dasar->Id_pengadaan],
            ['Jumlah', $nominalFormat],
            ['Tujuan', 'Bagian Keuangan'],
        ],

        'berkas_perintah' => [
            'judul' => 'Perintah Pembayaran',
            'keterangan' => '-',
        ],

        'bisa_terbit' => $status === 'diproses',
    ];
}

    /** Ringkasan pengadaan yang sama pada semua halaman detail */
    private static function ringkasanPengadaan(): array
    {
        return [
            'judul' => 'Pengadaan Lab Komputer AI Dasar',
            'kode'  => 'PBJ-2026-0145 · 920/UN25.3.1/PBJ/2026',
            'unit'  => 'Fakultas Teknik',
            'nilai' => 'Rp450.000.000',
            'ppk'   => 'Budi Setiawan',
        ];
    }
}
