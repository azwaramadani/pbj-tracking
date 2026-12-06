<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Models\DokumenFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MemoController extends Controller
{
    public function store(Request $request, $id)
    {
        // Validasi file memo
        $request->validate([
            'memo_persetujuan' => [
                'required',
                'file',
                'mimes:pdf,xlsx,jpg,jpeg',
                'max:10240',
            ],
        ], [
            'memo_persetujuan.required' => 'File memo wajib diunggah.',
            'memo_persetujuan.mimes' => 'Format file harus PDF, XLSX, JPG, atau JPEG.',
            'memo_persetujuan.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        // Ambil data pengajuan
        $pengajuan = PengajuanSurat::findOrFail($id);

        // Pastikan pengajuan sudah melewati persetujuan awal
        abort_unless(
            $pengajuan->Status_surat === 'Disetujui Wadir 2 & PPK',
            403,
            'Pengajuan belum memasuki tahap unggah memo.'
        );

        // Ambil versi pengajuan yang sedang aktif
        $versi = (int) ($pengajuan->Versi_pengajuan ?? 1);

        $sudahMemutuskan = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
    ->where('Versi_pengajuan', $versi)
    ->where('Tahapan_approval', 'Memo Wadir 2')
    ->exists();

abort_if(
    $sudahMemutuskan,
    422,
    'Memo Wadir 2 tidak dapat diubah karena keputusan sudah diberikan.'
);

        // Simpan file ke storage
        $path = $request->file('memo_persetujuan')
            ->store('memo/wadir2', 'public');

        try {
            DB::transaction(function () use ($pengajuan, $versi, $path) {
                DokumenFile::create([
                    'Id_pengadaan' => null,
                    'Id_pengajuan' => $pengajuan->Id_pengajuan,
                    'Versi_pengajuan' => $versi,
                    'Tanggal_dokumen' => now()->toDateString(),
                    'File_path' => $path,
                    'Kategori_dokumen' => 'Memo Wadir 2',
                ]);
            });
        } catch (Throwable $e) {
            // Hapus file jika penyimpanan database gagal
            Storage::disk('public')->delete($path);

            throw $e;
        }

        return back()->with(
            'success',
            'Memo Wadir 2 berhasil diunggah.'
        );
    }
        public function keputusan(Request $request, $id)
    {
        // 1. Validasi keputusan dari form.
        $request->validate([
            'keputusan' => ['required', 'in:setuju,revisi,tolak'],
            'catatan' => [
                'nullable',
                'string',
                'max:2000',
                'required_if:keputusan,revisi,tolak',
            ],
        ], [
            'keputusan.required' => 'Silakan pilih keputusan.',
            'keputusan.in' => 'Keputusan tidak valid.',
            'catatan.required_if' => 'Catatan wajib diisi jika revisi atau ditolak.',
            'catatan.max' => 'Catatan maksimal 2.000 karakter.',
        ]);

        DB::transaction(function () use ($request, $id) {
            // 2. Kunci data pengajuan agar tidak diproses bersamaan.
            $pengajuan = PengajuanSurat::where(
                'Id_pengajuan',
                $id
            )->lockForUpdate()->firstOrFail();

            abort_unless(
                $pengajuan->Status_surat === 'Disetujui Wadir 2 & PPK',
                403,
                'Pengajuan tidak sedang berada pada tahap persetujuan memo.'
            );

            $versi = (int) ($pengajuan->Versi_pengajuan ?? 1);

            $sudahMemutuskan = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
    ->where('Versi_pengajuan', $versi)
    ->where('Tahapan_approval', 'Memo Wadir 2')
    ->exists();

abort_if(
    $sudahMemutuskan,
    422,
    'Memo Wadir 2 tidak dapat diubah karena keputusan sudah diberikan.'
);

            // 3. Pastikan memo Wadir 2 sudah diunggah pada versi aktif.
            $memoAda = DokumenFile::where(
                'Id_pengajuan',
                $pengajuan->Id_pengajuan
            )
                ->where('Versi_pengajuan', $versi)
                ->where('Kategori_dokumen', 'Memo Wadir 2')
                ->exists();

            abort_unless(
                $memoAda,
                422,
                'Unggah memo Wadir 2 terlebih dahulu sebelum memberikan keputusan.'
            );

            // 4. Cegah keputusan ganda pada versi yang sama.
            $sudahMemutuskan = DB::table('riwayat_approval')
                ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
                ->where('Versi_pengajuan', $versi)
                ->where('Tahapan_approval', 'Memo Wadir 2')
                ->exists();

            abort_if(
                $sudahMemutuskan,
                422,
                'Keputusan Memo Wadir 2 untuk versi ini sudah diberikan.'
            );

            // 5. Ubah nilai keputusan form menjadi status database.
            $statusApproval = match ($request->keputusan) {
                'setuju' => 'Disetujui',
                'revisi' => 'Revisi',
                'tolak' => 'Ditolak',
            };

            $catatan = trim((string) $request->catatan);

            // 6. Simpan riwayat keputusan memo Wadir 2.
            DB::table('riwayat_approval')->insert([
                'Id_pengadaan' => null,
                'Id_pengajuan' => $pengajuan->Id_pengajuan,
                'Versi_pengajuan' => $versi,
                'Versi_pengadaan' => null,
                'Id_user_approver' => auth()->id(),
                'Id_user_uploader' => $pengajuan->Id_user_pemohon,
                'Tahapan_approval' => 'Memo Wadir 2',
                'Tanggal_approval' => now()->toDateString(),
                'Catatan' => $catatan !== '' ? $catatan : null,
                'Status_approval' => $statusApproval,
            ]);

        });

        return redirect()
            ->route('wadir2.mak.show', $id)
            ->with('success', 'Keputusan Memo Wadir 2 berhasil disimpan.');
    }
}
