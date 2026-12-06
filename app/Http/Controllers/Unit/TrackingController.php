<?php

namespace App\Http\Controllers\Unit;

use App\Http\Controllers\Controller;
use App\Support\Unit\DataPermohonan;
use Illuminate\Support\Facades\DB;

class TrackingController extends Controller
{
    public function show(?int $id = null)
    {
        $userId = auth()->user()->Id_user;

        // Jika halaman tracking dibuka tanpa ID,
        // ambil permohonan terbaru milik user login.
        if ($id === null) {
            $id = DB::table('pengajuan_surat')
                ->where('Id_user_pemohon', $userId)
                ->orderByDesc('Id_pengajuan')
                ->value('Id_pengajuan');
        }

        abort_if(
            $id === null,
            404,
            'Belum ada permohonan yang dapat dilacak.'
        );

        $tracking = DataPermohonan::tracking((int) $id);

        // Method tracking sudah membatasi data berdasarkan user login.
        abort_if(
            $tracking === null,
            404,
            'Permohonan tidak ditemukan.'
        );

        return view('unit.tracking.show', $tracking);
    }
}
