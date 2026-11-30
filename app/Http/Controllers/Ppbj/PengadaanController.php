<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pengadaan;
use App\Support\Ppk\DataTahap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PengadaanController extends Controller
{
    private const KATEGORI_DOKUMEN = 'Dokumen Resmi';

    private const OPSI_METODE = [
        'Pengadaan Langsung',
        'Inaproc',
        'SPSE',
        'Tender',
        'Non-Tender',
    ];

    private const OPSI_JENIS = [
        'Barang',
        'Jasa',
        'Konstruksi',
    ];

    /**
     * Menampilkan detail paket pengadaan.
     */
    public function show(int $id)
    {
        $pengadaan = Pengadaan::with([
            'pengajuan',
            'mak',
            'penugasanPPK',
            'dokumen',
        ])->findOrFail($id);

        $status = strtolower(trim((string) $pengadaan->Status_pengadaan));

        $dokumen = $pengadaan->dokumen
            ->where('Kategori_dokumen', self::KATEGORI_DOKUMEN)
            ->sortByDesc('Id_dokumen')
            ->first();

        $revisi = null;

        if ($status === 'revisi') {
            $revisi = [
                'diminta_oleh' => '-',
                'peninjau' => '-',
                'waktu' => '-',
                'penanggung_jawab' => '-',
                'catatan' => $pengadaan->Catatan_pengadaan ?: '-',
            ];
        }

        return view('ppbj.pengadaan.show', [
            'pengadaan' => [
                'id' => $pengadaan->Id_pengadaan,
                'status' => $status ?: 'diproses',
                'judul' => $pengadaan->pengajuan?->Judul_surat
                    ?? $pengadaan->pengajuan?->Tujuan_pengadaan
                    ?? '-',
                'kode' => $pengadaan->mak?->Kode_MAK ?? '-',
                'unit' => $pengadaan->pengajuan?->Asal_surat ?? '-',
                'nilai' => $pengadaan->Nominal_anggaran,
                'ppk' => $pengadaan->penugasanPPK?->Id_user_ppk ?? '-',
                'metode' => $pengadaan->Metode_pengadaan,
                'opsi_metode' => self::OPSI_METODE,
                'jenis' => $pengadaan->Jenis_pengadaan,
                'opsi_jenis' => self::OPSI_JENIS,
                'anggaran_akhir' => $pengadaan->Nominal_harga_akhir,
                'vendor' => $pengadaan->Vendor,
                'catatan' => $pengadaan->Catatan_pengadaan,
                'dokumen_resmi' => [
                    'judul' => $dokumen
                        ? 'Dokumen Resmi'
                        : 'Belum ada dokumen',
                    'keterangan' => $dokumen
                        ? basename($dokumen->File_path)
                        : 'Dokumen belum diunggah',
                ],
                'revisi' => $revisi,
            ],
        ]);
    }

    /**
     * Menyimpan perubahan data paket pengadaan.
     */
    public function update(Request $request, int $id)
    {
        $pengadaan = Pengadaan::with('dokumen')->findOrFail($id);

        $status = strtolower(trim((string) $pengadaan->Status_pengadaan));

        // Paket yang sedang dalam tahap tinjauan hanya dapat dibaca.
        abort_if($status === 'tinjauan', 403, 'Paket sedang dalam tahap tinjauan.');

        $dokumenLama = $pengadaan->dokumen
            ->where('Kategori_dokumen', self::KATEGORI_DOKUMEN)
            ->isNotEmpty();

        $aturanDokumen = [
            'nullable',
            'file',
            'mimes:pdf,xlsx,jpg,jpeg',
            'max:10240',
        ];

        // Dokumen wajib diunggah jika belum ada dan paket bukan revisi.
        if ($status !== 'revisi' && !$dokumenLama) {
            array_unshift($aturanDokumen, 'required');
        }

        $validated = $request->validate([
            'metode_pengadaan' => [
                'required',
                Rule::in(self::OPSI_METODE),
            ],
            'jenis_pengadaan' => [
                'required',
                Rule::in(self::OPSI_JENIS),
            ],
            'anggaran_akhir' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'vendor' => [
                'required',
                'string',
                'max:255',
            ],
            'catatan' => [
                'nullable',
                'string',
            ],
            'dokumen_resmi' => $aturanDokumen,
        ]);

        // Nilai akhir tidak boleh melebihi anggaran paket.
        if (
            isset($validated['anggaran_akhir']) &&
            (float) $validated['anggaran_akhir'] >
            (float) $pengadaan->Nominal_anggaran
        ) {
            throw ValidationException::withMessages([
                'anggaran_akhir' => 'Anggaran akhir tidak boleh melebihi nominal anggaran paket.',
            ]);
        }

        $pathDokumen = null;

        try {
            // Simpan file jika PPBJ mengunggah dokumen baru.
            if ($request->hasFile('dokumen_resmi')) {
                $pathDokumen = $request
                    ->file('dokumen_resmi')
                    ->store('dokumen/pengadaan', 'public');
            }

            DB::transaction(function () use (
                $id,
                $validated,
                $pathDokumen
            ) {
                $paket = Pengadaan::where('Id_pengadaan', $id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $paket->Metode_pengadaan = $validated['metode_pengadaan'];
                $paket->Jenis_pengadaan = $validated['jenis_pengadaan'];
                $paket->Nominal_harga_akhir =
                    $validated['anggaran_akhir'] ?? null;
                $paket->Vendor = $validated['vendor'];
                $paket->Catatan_pengadaan =
                    $validated['catatan'] ?? null;

                $paket->save();

                if ($pathDokumen !== null) {
                    DokumenFile::create([
                        'Id_pengadaan' => $paket->Id_pengadaan,
                        'Id_pengajuan' => $paket->Id_pengajuan,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $pathDokumen,
                        'Kategori_dokumen' => self::KATEGORI_DOKUMEN,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            // Hapus file baru jika penyimpanan database gagal.
            if ($pathDokumen !== null) {
                Storage::disk('public')->delete($pathDokumen);
            }

            throw $exception;
        }

        return redirect()
            ->route('ppbj.pengadaan.show', $id)
            ->with('success', 'Data paket pengadaan berhasil diperbarui.');
    }

    /**
     * Menampilkan riwayat permohonan paket.
     */
    public function permohonan(int $id)
    {
        Pengadaan::findOrFail($id);

        return view(
            'ppk.tracking.tahap.memo',
            DataTahap::memo() + [
                'tampilKeputusan' => true,
                'layoutRole' => 'ppbj',
                'menuAktif' => 'dashboard',
                'urlKembali' => route('ppbj.pengadaan.show', $id),
            ]
        );
    }
}
