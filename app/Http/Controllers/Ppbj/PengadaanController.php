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
        'terminPengadaan',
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

    $termin = $pengadaan->terminPengadaan->keyBy('Termin_ke');

    $jumlahTermin = $pengadaan->Jumlah_termin
        ?? max(1, $pengadaan->terminPengadaan->count());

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

            // Data termin
            'jumlah_termin' => $jumlahTermin,
            'nominal_termin_1' => $termin->get(1)?->Nominal_termin,
            'nominal_termin_2' => $termin->get(2)?->Nominal_termin,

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
        'jumlah_termin' => [
            'required',
            'integer',
            Rule::in([1, 2]),
        ],
        'nominal_termin' => [
            'required',
            'array',
        ],
        'nominal_termin.1' => [
            'required',
            'numeric',
            'gt:0',
        ],
        'nominal_termin.2' => [
            'nullable',
            'required_if:jumlah_termin,2',
            'numeric',
            'gt:0',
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

    // Total nominal termin harus sama dengan anggaran akhir.
$totalNominalTermin = (float) $validated['nominal_termin'][1];

if ((int) $validated['jumlah_termin'] === 2) {
    $totalNominalTermin += (float) $validated['nominal_termin'][2];
}

if (
    $validated['anggaran_akhir'] === null ||
    abs($totalNominalTermin - (float) $validated['anggaran_akhir']) > 0.01
) {
    throw ValidationException::withMessages([
        'nominal_termin' => 'Total nominal termin harus sama dengan anggaran akhir pengadaan.',
    ]);
}

    $pathDokumen = null;

    try {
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

            $paket->Jumlah_termin = (int) $validated['jumlah_termin'];

            $paket->save();

            // Cegah penghapusan termin yang sudah memiliki pembayaran.
if ((int) $validated['jumlah_termin'] === 1) {
    $adaPembayaranTerminKedua = DB::table('pembayaran')
        ->where('Id_pengadaan', $id)
        ->where('Termin_ke', 2)
        ->exists();

    if ($adaPembayaranTerminKedua) {
        throw ValidationException::withMessages([
            'jumlah_termin' => 'Jumlah termin tidak dapat dikurangi karena termin kedua sudah memiliki data pembayaran.',
        ]);
    }
}

// Hapus termin yang tidak lagi digunakan.
$paket->terminPengadaan()
    ->where('Termin_ke', '>', $validated['jumlah_termin'])
    ->delete();

            // Simpan nominal termin pertama.
            $paket->terminPengadaan()->updateOrCreate(
                ['Termin_ke' => 1],
                [
                    'Nominal_termin' => $validated['nominal_termin'][1],
                ]
            );

            // Simpan termin kedua jika dipilih.
            if ((int) $validated['jumlah_termin'] === 2) {
                $paket->terminPengadaan()->updateOrCreate(
                    ['Termin_ke' => 2],
                    [
                        'Nominal_termin' => $validated['nominal_termin'][2],
                    ]
                );
            }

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
    /**
 * Menampilkan detail permohonan paket.
 */
public function permohonan(int $id)
{
    $pengadaan = Pengadaan::with('pengajuan')
        ->findOrFail($id);

    abort_if(
        !$pengadaan->Id_pengajuan,
        404,
        'Pengajuan untuk paket ini tidak ditemukan.'
    );

    $permohonan = \App\Support\Wadir2\DataMak::cari(
        (int) $pengadaan->Id_pengajuan
    );

    abort_if(
        !$permohonan,
        404,
        'Data permohonan tidak ditemukan atau belum memiliki alokasi MAK.'
    );

    return view('ppk.tracking.tahap.memo', [
        'permohonan' => $permohonan,
        'memo' => [
            [
                'label' => 'Memo Persetujuan Wadir 2',
                'nama' => 'memo_wadir2',
                'isi' => $permohonan['wadir']['status'] ?? '-',
            ],
            [
                'label' => 'Memo Persetujuan PPK',
                'nama' => 'memo_ppk',
                'isi' => $permohonan['ppk']['status'] ?? '-',
            ],
        ],
        'tampilKeputusan' => true,
        'layoutRole' => 'ppbj',
        'menuAktif' => 'dashboard',
        'urlKembali' => route('ppbj.pengadaan.show', $id),
    ]);
}
}
