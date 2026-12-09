<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Perencanaan\DataPerencanaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SplitMakController extends Controller
{
    /**
     * Menampilkan halaman pembagian MAK.
     */
    public function show(int $id)
    {
        $split = DataPerencanaan::split($id);

        abort_if($split === null, 404);

        return view('perencanaan.mak.split', [
            'split' => $split,
        ]);
    }

    /**
     * Menyimpan pembagian nominal dan MAK.
     */
    public function store(Request $request, int $id)
    {
        $data = $request->validate([
            'nominal' => [
                'required',
                'array',
                'min:1',
                'max:32767',
            ],
            'nominal.*' => [
                'required',
                'string',
                'regex:/^[0-9.,\s]+$/',
            ],

            // MAK wajib dipilih untuk setiap baris alokasi.
            'mak_alokasi' => [
                'required',
                'array',
                'min:1',
                'max:32767',
            ],
            'mak_alokasi.*' => [
                'required',
                'integer',
                'exists:mak,Id_MAK',
            ],
        ], [
            'mak_alokasi.required' =>
                'Pilih MAK untuk setiap pembagian anggaran.',

            'mak_alokasi.*.required' =>
                'Setiap baris pembagian wajib memiliki MAK.',

            'mak_alokasi.*.exists' =>
                'MAK yang dipilih tidak ditemukan dalam master data.',

            'nominal.*.required' =>
                'Nominal setiap pembagian wajib diisi.',
        ]);

        // Pastikan jumlah baris nominal dan MAK sama.
        if (
            count($data['nominal']) !==
            count($data['mak_alokasi'])
        ) {
            throw ValidationException::withMessages([
                'mak_alokasi' =>
                    'Jumlah pilihan MAK harus sama dengan jumlah baris nominal.',
            ]);
        }

        $barisSimpan = [];
        $jumlahAlokasi = 0;

        foreach ($data['nominal'] as $index => $nominalInput) {
            if (!array_key_exists($index, $data['mak_alokasi'])) {
                throw ValidationException::withMessages([
                    'mak_alokasi' =>
                        'Setiap nominal harus memiliki pilihan MAK.',
                ]);
            }

            $nominal = (int) preg_replace(
                '/\D/',
                '',
                $nominalInput
            );

            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal' =>
                        'Setiap nominal alokasi harus lebih dari nol.',
                ]);
            }

            $idMak = (int) $data['mak_alokasi'][$index];

            $jumlahAlokasi += $nominal;

            $barisSimpan[] = [
                'Id_pengajuan' => $id,
                'Id_MAK' => $idMak,
                'Urutan_alokasi' => $index + 1,
                'Nominal_alokasi' => $nominal,
            ];
        }

        DB::transaction(function () use (
            $id,
            $barisSimpan,
            $jumlahAlokasi
        ) {
            $pengajuan = PengajuanSurat::where(
                'Id_pengajuan',
                $id
            )
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $pengajuan->Status_surat !==
                'Disetujui Wadir 2 & PPK'
            ) {
                throw ValidationException::withMessages([
                    'nominal' =>
                        'Pengajuan belum memenuhi tahap persetujuan awal.',
                ]);
            }

            $versiAktif = (int) (
                $pengajuan->Versi_pengajuan ?? 1
            );

            $totalAsli = is_numeric(
                $pengajuan->Nominal_pengadaan
            )
                ? (int) $pengajuan->Nominal_pengadaan
                : 0;

            if ($totalAsli <= 0) {
                throw ValidationException::withMessages([
                    'nominal' =>
                        'Nominal asli permohonan tidak valid.',
                ]);
            }

            if ($jumlahAlokasi !== $totalAsli) {
                throw ValidationException::withMessages([
                    'nominal' =>
                        'Total pembagian harus sama dengan nominal asli permohonan.',
                ]);
            }

            // Pastikan persetujuan awal versi aktif lengkap.
            foreach (['Wadir 2', 'PPK'] as $tahapan) {
                $approvalTerakhir = DB::table('riwayat_approval')
                    ->where('Id_pengajuan', $id)
                    ->where('Versi_pengajuan', $versiAktif)
                    ->where('Tahapan_approval', $tahapan)
                    ->orderByDesc('Id_approval')
                    ->lockForUpdate()
                    ->first();

                if (
                    !$approvalTerakhir ||
                    $approvalTerakhir->Status_approval !== 'Disetujui'
                ) {
                    throw ValidationException::withMessages([
                        'nominal' =>
                            "Pengajuan belum mendapatkan persetujuan dari {$tahapan} pada versi aktif.",
                    ]);
                }
            }

            // Ambil alokasi dari versi aktif saja.
            $alokasiLama = DB::table('alokasi_mak')
                ->where('Id_pengajuan', $id)
                ->where('Versi_pengajuan', $versiAktif)
                ->lockForUpdate()
                ->pluck('Id_alokasi');

            // Jangan ubah alokasi yang sudah digunakan paket.
            $sudahDipakai = DB::table('pengadaan')
                ->whereIn('Id_alokasi', $alokasiLama)
                ->exists();

            if ($sudahDipakai) {
                throw ValidationException::withMessages([
                    'nominal' =>
                        'Alokasi MAK sudah digunakan oleh paket pengadaan sehingga tidak dapat dibagi ulang.',
                ]);
            }

            // Hapus alokasi lama hanya pada versi aktif.
            DB::table('alokasi_mak')
                ->where('Id_pengajuan', $id)
                ->where('Versi_pengajuan', $versiAktif)
                ->delete();

            // Simpan alokasi baru pada versi aktif.
            $barisSimpanVersi = array_map(
                fn ($baris) => array_merge($baris, [
                    'Versi_pengajuan' => $versiAktif,
                ]),
                $barisSimpan
            );

            DB::table('alokasi_mak')->insert(
                $barisSimpanVersi
            );
        });

        return redirect()
            ->route('perencanaan.split-mak.show', $id)
            ->with(
                'success',
                'Pembagian anggaran dan MAK berhasil disimpan.'
            );
    }
}
