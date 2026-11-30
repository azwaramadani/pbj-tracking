<?php

namespace App\Http\Controllers\Ppk;

use App\Http\Controllers\Wadir2\PermohonanController as PermohonanWadir2;
use App\Models\PengajuanSurat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PermohonanController extends PermohonanWadir2
{
    protected string $prefixRute = 'ppk';

    
public function keputusan(Request $request, int $id)
{
    $validated = $request->validate([
        'permohonan_id' => ['required', 'integer', Rule::in([$id])],
        'keputusan' => ['required', Rule::in(['setuju', 'revisi', 'tolak'])],
        'alasan_persetujuan' => ['nullable', 'string', 'max:2000'],
    ]);

    $catatan = trim((string) ($validated['alasan_persetujuan'] ?? ''));

    if (
        in_array($validated['keputusan'], ['revisi', 'tolak'], true)
        && $catatan === ''
    ) {
        return back()
            ->withErrors([
                'alasan_persetujuan' => 'Alasan revisi atau penolakan wajib diisi.',
            ])
            ->withInput();
    }

    DB::transaction(function () use ($id, $validated, $catatan) {
        $pengajuan = PengajuanSurat::where('Id_pengajuan', $id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($pengajuan->Status_surat !== 'Menunggu Persetujuan Awal') {
            abort(409, 'Permohonan ini tidak sedang menunggu persetujuan awal.');
        }

        $versi = (int) ($pengajuan->Versi_pengajuan ?? 1);

        // Periksa keputusan PPK hanya pada versi pengajuan aktif.
        $keputusanSebelumnya = DB::table('riwayat_approval')
            ->where('Id_pengajuan', $id)
            ->where('Versi_pengajuan', $versi)
            ->where('Tahapan_approval', 'PPK')
            ->exists();

        if ($keputusanSebelumnya) {
            abort(409, 'PPK sudah memberikan keputusan pada versi pengajuan ini.');
        }

        $statusApproval = match ($validated['keputusan']) {
            'setuju' => 'Disetujui',
            'revisi' => 'Revisi',
            'tolak' => 'Ditolak',
        };

        DB::table('riwayat_approval')->insert([
            'Id_pengadaan' => null,
            'Id_pengajuan' => $pengajuan->Id_pengajuan,
            'Versi_pengajuan' => $versi,
            'Versi_pengadaan' => null,
            'Id_user_approver' => Auth::id(),
            'Id_user_uploader' => $pengajuan->Id_user_pemohon,
            'Tahapan_approval' => 'PPK',
            'Tanggal_approval' => now()->toDateString(),
            'Catatan' => $catatan !== '' ? $catatan : null,
            'Status_approval' => $statusApproval,
        ]);
    
    $persetujuanLengkap = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
    ->where('Versi_pengajuan', $versi)
    ->whereIn('Tahapan_approval', ['Wadir 2', 'PPK'])
    ->where('Status_approval', 'Disetujui')
    ->distinct()
    ->count('Tahapan_approval');

    if ($persetujuanLengkap === 2) {
    DB::table('pengajuan_surat')
        ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
        ->where('Versi_pengajuan', $versi)
        ->update([
            'Status_surat' => 'Disetujui Wadir 2 & PPK',
        ]);
}

        if (in_array($statusApproval, ['Revisi', 'Ditolak'], true)) {
            $pengajuan->Status_surat = $statusApproval;
            $pengajuan->save();
        }
    });

    return redirect()
        ->route('ppk.dashboard')
        ->with('success', 'Keputusan PPK berhasil disimpan.');
}
}
