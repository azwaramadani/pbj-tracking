<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pengadaan;
use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class KontrakController extends Controller
{
    use PaginasiDaftar;

    private const KATEGORI_DOKUMEN = 'Dokumen Kontrak/SPK';

    /**
     * Daftar paket pengadaan yang membutuhkan dokumen kontrak/SPK.
     */
    public function index(Request $request)
    {
        $semua = Pengadaan::with([
            'pengajuan',
            'mak',
            'penugasanPPK.petugas',
            'dokumen',
        ])->get()
            ->filter(fn (Pengadaan $p) => $this->wajibKontrak($p))
            ->map(function (Pengadaan $p) {
                $dokumen = $this->dokumenKontrak($p);
                $status = $this->statusKontrak($p, $dokumen);

                return [
    'id'         => $p->Id_pengadaan,
    'no_surat'   => $p->pengajuan?->No_surat ?? '-',
    'tgl_surat'  => $p->pengajuan?->Tanggal_surat?->format('d M Y') ?? '-',
    'nomor_spk'  => $p->Nomor_dokumen ?? '-',
    'judul'      => $p->pengajuan?->Judul_surat
        ?? $p->pengajuan?->Tujuan_pengadaan
        ?? '-',
    'status'     => $status,
    'tanggal'    => $dokumen?->Tanggal_dokumen?->format('d/m/Y')
        ?? $p->Target_pengiriman?->format('d/m/Y')
        ?? '-',
];
            })
            ->values();

        $daftar = $this->paginasiDaftar(
            $request,
            $semua,
            ['tinjauan', 'diproses', 'selesai']
        );

        return view('ppbj.kontrak.index', [
            'ringkasan' => [
                [
                    'jumlah' => $semua->where('status', 'tinjauan')->count(),
                    'label'  => "Perlu\nUnggah",
                ],
                [
                    'jumlah' => $semua->where('status', 'diproses')->count(),
                    'label'  => "Kontrak\nAktif",
                ],
                [
                    'jumlah' => $semua->where('status', 'selesai')->count(),
                    'label'  => "Kontrak\nSelesai",
                ],
            ],
        ] + $daftar);
    }

    /**
     * Detail kontrak berdasarkan ID pengadaan.
     */
    public function show(int $id)
    {
        $pengadaan = $this->ambilPengadaan($id);

        $dokumen = $this->dokumenKontrak($pengadaan);
        $reminder = Reminder::where('Id_pengadaan', $pengadaan->Id_pengadaan)
            ->whereNull('Termin_ke')
            ->first();

        $status = $this->statusKontrak($pengadaan, $dokumen);

        $nilai = $pengadaan->Nominal_harga_akhir
            ?? $pengadaan->Nominal_anggaran
            ?? 0;

        $tanggalTerbit = $dokumen?->Tanggal_dokumen;

        $kontrak = [
            'id'           => $pengadaan->Id_pengadaan,
            'pengadaan_id' => $pengadaan->Id_pengadaan,
            'status'       => $status,
            'judul'        => $pengadaan->pengajuan?->Judul_surat
                ?? $pengadaan->pengajuan?->Tujuan_pengadaan
                ?? 'Pengadaan tanpa judul',
            'kode'         => $pengadaan->pengajuan?->No_surat
                ?? $pengadaan->mak?->Kode_MAK
                ?? '-',
            'unit'         => $pengadaan->pengajuan?->Asal_surat ?? '-',
            'nilai'        => $this->formatRupiah($nilai),
            'ppk'          => $pengadaan->penugasanPPK?->petugas?->Nama_lengkap ?? '-',

            'informasi' => [
                ['Nomor Dokumen', $pengadaan->Nomor_dokumen ?? '-'],
                ['Jenis Dokumen', $pengadaan->Jenis_dokumen ?? '-'],
                ['Nomor Pengadaan', $pengadaan->pengajuan?->No_surat ?? '-'],
                ['Vendor', $pengadaan->Vendor ?? '-'],
                ['Nilai', $this->formatRupiah($nilai)],
                ['Tanggal Terbit', $tanggalTerbit?->format('d/m/Y') ?? '-'],
                ['Tanggal Mulai', $pengadaan->Tanggal_mulai?->format('d/m/Y') ?? '-'],
                ['Target Pengiriman', $pengadaan->Target_pengiriman?->format('d/m/Y') ?? '-'],
                ['Termin Pembayaran', ($pengadaan->Jumlah_termin ?? 1) . ' termin'],
                ['Status Pengadaan', $pengadaan->Status_pengadaan ?? '-'],
            ],

            'pengingat' => [
                ['Target', $pengadaan->Target_pengiriman?->format('d/m/Y') ?? '-'],
                ['Tanggal Pengingat', $reminder?->Tanggal_alarm_H2?->format('d/m/Y')
                    ?? $pengadaan->Tanggal_pengingat?->format('d/m/Y')
                    ?? '-'],
                ['Status Pengingat', $reminder?->Status_reminder ?? 'Belum diatur'],
            ],

            'status_barang' => 'Status penerimaan barang mengikuti proses dokumentasi penerimaan.',
            'dokumen' => $dokumen ? [[
                'judul'       => $pengadaan->Jenis_dokumen ?? 'Dokumen Kontrak/SPK',
                'keterangan'  => basename($dokumen->File_path),
                'url'         => Storage::disk('public')->url($dokumen->File_path),
            ]] : [],
        ];

        return view('ppk.tracking.tahap.kontrak', [
            'kontrak'    => $kontrak,
            'layoutRole' => 'ppbj',
            'menuAktif'  => 'kontrak',
            'urlKembali' => route('ppbj.kontrak.index'),
        ]);
    }

    /**
     * Form unggah atau penggantian dokumen kontrak.
     */
    public function edit(int $id)
    {
        $pengadaan = $this->ambilPengadaan($id);
        $dokumen = $this->dokumenKontrak($pengadaan);

        $nilai = $pengadaan->Nominal_harga_akhir
            ?? $pengadaan->Nominal_anggaran
            ?? 0;

        $kontrak = [
            'id'           => $pengadaan->Id_pengadaan,
            'pengadaan_id' => $pengadaan->Id_pengadaan,
            'judul'        => $pengadaan->pengajuan?->Judul_surat
                ?? $pengadaan->pengajuan?->Tujuan_pengadaan
                ?? '-',
            'kode'         => $pengadaan->pengajuan?->No_surat
                ?? $pengadaan->mak?->Kode_MAK
                ?? '-',
            'unit'         => $pengadaan->pengajuan?->Asal_surat ?? '-',
            'nilai'        => $this->formatRupiah($nilai),
            'ppk'          => $pengadaan->penugasanPPK?->petugas?->Nama_lengkap ?? '-',
        ];

        $form = [
            'nomor_dokumen' => old('nomor_dokumen', $pengadaan->Nomor_dokumen),
            'jenis_dokumen' => old('jenis_dokumen', $pengadaan->Jenis_dokumen),
            'tanggal_terbit' => old(
                'tanggal_terbit',
                $dokumen?->Tanggal_dokumen?->format('Y-m-d')
            ),
            'tanggal_mulai' => old(
                'tanggal_mulai',
                $pengadaan->Tanggal_mulai?->format('Y-m-d')
            ),
            'target_pengiriman' => old(
                'target_pengiriman',
                $pengadaan->Target_pengiriman?->format('Y-m-d')
            ),
            'tanggal_pengingat' => old(
                'tanggal_pengingat',
                $pengadaan->Tanggal_pengingat?->format('Y-m-d')
            ),
            'dokumen_lama' => $dokumen
                ? basename($dokumen->File_path)
                : null,
        ];

        return view('ppbj.kontrak.edit', compact('kontrak', 'form'));
    }

    /**
     * Simpan dokumen utama dan pengingat pengiriman.
     */
    public function store(Request $request, int $id)
    {
        $pengadaan = $this->ambilPengadaan($id);
        $dokumenLama = $this->dokumenKontrak($pengadaan);

        $aturan = [
            'nomor_dokumen' => ['required', 'string', 'max:100'],
            'jenis_dokumen' => [
                'required',
                'in:Surat Kontrak,SPK,Surat Pesanan',
            ],
            'tanggal_terbit' => ['required', 'date'],
            'tanggal_mulai' => ['required', 'date'],
            'target_pengiriman' => [
                'required',
                'date',
                'after_or_equal:tanggal_mulai',
            ],
            'tanggal_pengingat' => [
                'required',
                'date',
                'after_or_equal:tanggal_mulai',
                'before_or_equal:target_pengiriman',
            ],
            'dokumen_resmi' => [
                $dokumenLama ? 'nullable' : 'required',
                'file',
                'mimes:pdf,xlsx,jpg,jpeg',
                'max:10240',
            ],
        ];

        $data = $request->validate($aturan, [
            'dokumen_resmi.required' => 'Dokumen kontrak wajib diunggah.',
            'dokumen_resmi.mimes' => 'Format dokumen harus PDF, XLSX, JPG, atau JPEG.',
            'dokumen_resmi.max' => 'Ukuran dokumen maksimal 10 MB.',
            'target_pengiriman.after_or_equal' =>
                'Target pengiriman tidak boleh sebelum tanggal mulai.',
            'tanggal_pengingat.before_or_equal' =>
                'Tanggal pengingat tidak boleh melewati target pengiriman.',
        ]);

        $fileBaru = null;
        $pathLama = $dokumenLama?->File_path;

        if ($request->hasFile('dokumen_resmi')) {
            $fileBaru = $request->file('dokumen_resmi')
                ->store('dokumen-kontrak', 'public');
        }

        try {
            DB::transaction(function () use (
                $pengadaan,
                $data,
                $dokumenLama,
                $fileBaru
            ) {
                $pengadaan->update([
                    'Nomor_dokumen' => $data['nomor_dokumen'],
                    'Jenis_dokumen' => $data['jenis_dokumen'],
                    'Tanggal_mulai' => $data['tanggal_mulai'],
                    'Target_pengiriman' => $data['target_pengiriman'],
                    'Tanggal_pengingat' => $data['tanggal_pengingat'],
                ]);

                if ($fileBaru !== null || $dokumenLama !== null) {
                    $dokumen = $dokumenLama ?? new DokumenFile();

                    $dokumen->fill([
                        'Id_pengadaan' => $pengadaan->Id_pengadaan,
                        'Id_pengajuan' => $pengadaan->Id_pengajuan,
                        'Tanggal_dokumen' => $data['tanggal_terbit'],
                        'File_path' => $fileBaru ?? $dokumenLama->File_path,
                        'Kategori_dokumen' => self::KATEGORI_DOKUMEN,
                    ]);

                    $dokumen->save();
                }

                $reminder = Reminder::where(
                    'Id_pengadaan',
                    $pengadaan->Id_pengadaan
                )->whereNull('Termin_ke')->first();

                if (!$reminder) {
                    $reminder = new Reminder();
                }

                $reminder->fill([
                    'Id_pengadaan' => $pengadaan->Id_pengadaan,
                    'Jenis_termin' => 'Pengiriman',
                    'Status_reminder' => 'Aktif',
                    'Tanggal_pengiriman' => $data['target_pengiriman'],
                    'Tanggal_alarm_H2' => $data['tanggal_pengingat'],
                    'Termin_ke' => null,
                ]);

                $reminder->save();
            });
        } catch (Throwable $e) {
            if ($fileBaru !== null) {
                Storage::disk('public')->delete($fileBaru);
            }

            throw $e;
        }

        if (
            $fileBaru !== null
            && $pathLama !== null
            && $pathLama !== $fileBaru
        ) {
            Storage::disk('public')->delete($pathLama);
        }

        return redirect()
            ->route('ppbj.kontrak.show', $id)
            ->with('success', 'Dokumen kontrak dan pengingat berhasil disimpan.');
    }

    /**
     * Halaman penerimaan masih menggunakan alur dokumentasi yang sudah ada.
     */
    public function penerimaan(int $id)
    {
        $pengadaan = $this->ambilPengadaan($id);

        return redirect()->route('ppbj.kontrak.show', $pengadaan->Id_pengadaan)
            ->with(
                'info',
                'Integrasi halaman dokumentasi penerimaan belum diubah dalam tahap ini.'
            );
    }

    private function ambilPengadaan(int $id): Pengadaan
    {
        $pengadaan = Pengadaan::with([
            'pengajuan',
            'mak',
            'penugasanPPK.petugas',
            'dokumen',
        ])->findOrFail($id);

        abort_if(!$this->wajibKontrak($pengadaan), 404);

        return $pengadaan;
    }

    private function dokumenKontrak(Pengadaan $pengadaan): ?DokumenFile
    {
        return $pengadaan->dokumen
            ->firstWhere('Kategori_dokumen', self::KATEGORI_DOKUMEN);
    }

    /**
     * Pengadaan langsung di bawah Rp50 juta tidak membutuhkan kontrak.
     */
    private function wajibKontrak(Pengadaan $pengadaan): bool
    {
        $metode = mb_strtolower((string) $pengadaan->Metode_pengadaan);
        $nilai = (float) ($pengadaan->Nominal_anggaran ?? 0);

        return !(
            str_contains($metode, 'langsung')
            && $nilai < 50000000
        );
    }

    /**
     * Status dashboard kontrak tidak mengubah Status_pengadaan.
     */
    private function statusKontrak(
        Pengadaan $pengadaan,
        ?DokumenFile $dokumen
    ): string {
        if ($dokumen === null) {
            return 'tinjauan';
        }

        $status = mb_strtolower(trim((string) $pengadaan->Status_pengadaan));

        if (str_contains($status, 'selesai')) {
            return 'selesai';
        }

        return 'diproses';
    }

    private function formatRupiah(mixed $nilai): string
    {
        return 'Rp' . number_format((float) $nilai, 0, ',', '.');
    }
}