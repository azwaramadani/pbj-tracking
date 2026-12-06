<?php

namespace App\Http\Controllers\Ppk;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Models\DokumenFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MemoController extends Controller
{
    /**
     * Upload Memo PPK.
     */
    public function store(Request $request, $id)
    {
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

        $pengajuan = PengajuanSurat::findOrFail($id);

        abort_unless(
            $pengajuan->Status_surat === 'Disetujui Wadir 2 & PPK',
            403,
            'Pengajuan belum memasuki tahap unggah memo.'
        );

        $versi = (int) ($pengajuan->Versi_pengajuan ?? 1);

        $sudahMemutuskan = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
    ->where('Versi_pengajuan', $versi)
    ->where('Tahapan_approval', 'Memo PPK')
    ->exists();

abort_if(
    $sudahMemutuskan,
    422,
    'Memo PPK tidak dapat diubah karena keputusan sudah diberikan.'
);

        // Simpan file ke folder khusus Memo PPK.
        $path = $request->file('memo_persetujuan')
            ->store('memo/ppk', 'public');

        try {
            DB::transaction(function () use ($pengajuan, $versi, $path) {
                DokumenFile::create([
                    'Id_pengadaan' => null,
                    'Id_pengajuan' => $pengajuan->Id_pengajuan,
                    'Versi_pengajuan' => $versi,
                    'Tanggal_dokumen' => now()->toDateString(),
                    'File_path' => $path,
                    'Kategori_dokumen' => 'Memo PPK',
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        return back()->with(
            'success',
            'Memo PPK berhasil diunggah.'
        );
    }

    /**
     * Menyimpan keputusan Memo PPK.
     */
    public function keputusan(Request $request, $id)
    {
        $request->validate([
            'keputusan' => [
                'required',
                'in:setuju,revisi,tolak',
            ],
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
    ->where('Tahapan_approval', 'Memo PPK')
    ->exists();

abort_if(
    $sudahMemutuskan,
    422,
    'Memo Wadir 2 tidak dapat diubah karena keputusan sudah diberikan.'
);

            // Pastikan Memo PPK sudah diunggah pada versi aktif.
            $memoAda = DokumenFile::where(
                'Id_pengajuan',
                $pengajuan->Id_pengajuan
            )
                ->where('Versi_pengajuan', $versi)
                ->where('Kategori_dokumen', 'Memo PPK')
                ->exists();

            abort_unless(
                $memoAda,
                422,
                'Unggah Memo PPK terlebih dahulu sebelum memberikan keputusan.'
            );

            // Cegah PPK memberikan keputusan dua kali pada versi yang sama.
            $sudahMemutuskan = DB::table('riwayat_approval')
                ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
                ->where('Versi_pengajuan', $versi)
                ->where('Tahapan_approval', 'Memo PPK')
                ->exists();

            abort_if(
                $sudahMemutuskan,
                422,
                'Keputusan Memo PPK untuk versi ini sudah diberikan.'
            );

            $statusApproval = match ($request->keputusan) {
                'setuju' => 'Disetujui',
                'revisi' => 'Revisi',
                'tolak' => 'Ditolak',
            };

            $catatan = trim((string) $request->catatan);

            // Simpan keputusan PPK ke riwayat approval.
            DB::table('riwayat_approval')->insert([
                'Id_pengadaan' => null,
                'Id_pengajuan' => $pengajuan->Id_pengajuan,
                'Versi_pengajuan' => $versi,
                'Versi_pengadaan' => null,
                'Id_user_approver' => auth()->id(),
                'Id_user_uploader' => $pengajuan->Id_user_pemohon,
                'Tahapan_approval' => 'Memo PPK',
                'Tanggal_approval' => now()->toDateString(),
                'Catatan' => $catatan !== '' ? $catatan : null,
                'Status_approval' => $statusApproval,
            ]);

            // Status_surat sengaja tidak diubah.
            // Status tersebut tetap menjadi penanda bahwa pengajuan
            // berada pada tahap persetujuan memo.
            // Hasil gabungan Wadir 2 dan PPK dibaca dari riwayat approval.
        });

        return redirect()
            ->route('ppk.mak.show', $id)
            ->with('success', 'Keputusan Memo PPK berhasil disimpan.');
    }
}
