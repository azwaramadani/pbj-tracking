<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Support\Keuangan\DataPenerimaan;
use App\Support\Ppbj\DataPpbj;
use Illuminate\Http\Request;
use App\Models\DokumenFile;
use App\Models\Pembayaran;
use App\Models\TerminPengadaan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PembayaranController extends Controller
{
    use PaginasiDaftar;

    /**
     * Dashboard Pembayaran: 5 kartu ringkasan + tabel Daftar Penerimaan (layout sama dengan Dashboard PPBJ, data dan kolom berbeda).
     * TODO Backend: ganti DataPpbj::pembayaran() dengan query pembayaran yang ditugaskan kepada PPBJ.
     */
    
public function index(Request $request)
{
    $semuaPembayaran = DataPpbj::pembayaran();

    $daftar = $this->paginasiDaftar(
        $request,
        $semuaPembayaran,
        ['tinjauan', 'persetujuan', 'diproses', 'pembayaran', 'selesai']
    );

    $ringkasan = [
        [
            'jumlah' => $semuaPembayaran->where('status', 'tinjauan')->count(),
            'label' => "Perlu\nUnggah",
        ],
        [
            'jumlah' => $semuaPembayaran->where('status', 'persetujuan')->count(),
            'label' => "Menunggu\nPersetujuan",
        ],
        [
            'jumlah' => $semuaPembayaran->where('status', 'diproses')->count(),
            'label' => "Terbitkan\nPembayaran",
        ],
        [
            'jumlah' => $semuaPembayaran->where('status', 'pembayaran')->count(),
            'label' => "Menunggu\nPembayaran",
        ],
        [
            'jumlah' => $semuaPembayaran->where('status', 'selesai')->count(),
            'label' => "Pengadaan\nSelesai",
        ],
    ];

    return view('ppbj.pembayaran.index', [
        'ringkasan' => $ringkasan,
    ] + $daftar);
}


    /**
     * Satu alamat, tiga tampilan menurut status pembayaran:
     *   tinjauan / persetujuan   -> Unggah Dokumen Pembayaran (tinjauan: bisa unggah + kirim; persetujuan: hanya-baca, tombol kirim nonaktif)
     *   diproses / pembayaran    -> Persetujuan Paket Pembayaran (diproses: "Terbitkan Perintah" aktif; pembayaran: sudah terbit, nonaktif)
     *   selesai                  -> Pembayaran Selesai (view Keuangan yang sama, memakai layout PPBJ)
     */
    public function show(int $id)
    {
        $pembayaran = DataPpbj::detailPembayaran($id);

        abort_if($pembayaran === null, 404);

        return match ($pembayaran['status']) {
            'tinjauan', 'persetujuan' => view('ppbj.pembayaran.unggah', ['pembayaran' => $pembayaran]),
            'diproses', 'pembayaran'  => view('ppbj.pembayaran.persetujuan', ['pembayaran' => $pembayaran]),
            default                   => view('keuangan.pembayaran.show', [
                'pembayaran' => DataPenerimaan::cari(503),
                'layoutRole' => 'ppbj',
                'menuAktif'  => 'pembayaran',
                'urlKembali' => route('ppbj.pembayaran.index'),
            ]),
        };
    }

    public function unggah(Request $request, int $id)
{
    $request->validate([
        'dokumen_pembayaran' => [
            'required',
            'file',
            'mimes:pdf,xlsx,jpg,jpeg',
            'max:10240',
        ],
    ], [
        'dokumen_pembayaran.required' => 'Dokumen pembayaran wajib diunggah.',
        'dokumen_pembayaran.mimes' => 'Format dokumen harus PDF, XLSX, atau JPG.',
        'dokumen_pembayaran.max' => 'Ukuran dokumen maksimal 10 MB.',
    ]);

    $file = $request->file('dokumen_pembayaran');
    $path = null;

    try {
        DB::transaction(function () use ($id, $file, &$path) {
            $termin = TerminPengadaan::query()
                ->where('Id_termin_pengadaan', $id)
                ->lockForUpdate()
                ->firstOrFail();

            $pengadaan = DB::table('pengadaan')
                ->where('Id_pengadaan', $termin->Id_pengadaan)
                ->first();

            abort_if(!$pengadaan, 404);

            $pengajuan = DB::table('pengajuan_surat')
                ->where('Id_pengajuan', $pengadaan->Id_pengajuan)
                ->first();

            abort_if(!$pengajuan, 404);

            $sudahAda = Pembayaran::query()
                ->where('Id_pengadaan', $termin->Id_pengadaan)
                ->where('Termin_ke', $termin->Termin_ke)
                ->exists();

            if ($sudahAda) {
                throw new \RuntimeException(
                    'Pembayaran untuk termin ini sudah dibuat.'
                );
            }

            $path = $file->store('dokumen/pembayaran', 'public');

            if (!$path) {
                throw new \RuntimeException('Gagal menyimpan dokumen.');
            }

            $pembayaran = Pembayaran::create([
                'Id_pengadaan' => $termin->Id_pengadaan,
                'Id_user_keuangan' => null,
                'Tanggal_bayar' => null,
                'Status_bayar' => 'persetujuan',
                'Nominal_dibayar' => $termin->Nominal_termin,
                'Termin_ke' => $termin->Termin_ke,
            ]);

            DokumenFile::create([
                'Id_pengadaan' => $termin->Id_pengadaan,
                'Id_pengajuan' => $pengajuan->Id_pengajuan,
                'Id_pembayaran' => $pembayaran->Id_pembayaran,
                'Versi_pengajuan' => $pengajuan->Versi_pengajuan,
                'Tanggal_dokumen' => now()->toDateString(),
                'File_path' => $path,
                'Kategori_dokumen' => 'Dokumen Pembayaran',
            ]);
        });

        return redirect()
            ->route('ppbj.pembayaran.show', $id)
            ->with('success', 'Dokumen pembayaran berhasil diunggah dan dikirim untuk persetujuan.');
    } catch (\Throwable $e) {
        if ($path) {
            Storage::disk('public')->delete($path);
        }

        if ($e instanceof \RuntimeException) {
            return back()->withInput()->withErrors([
                'dokumen_pembayaran' => $e->getMessage(),
            ]);
        }

        report($e);

        return back()->withInput()->withErrors([
            'dokumen_pembayaran' => 'Terjadi kesalahan saat menyimpan dokumen pembayaran.',
        ]);
    }
}
}
