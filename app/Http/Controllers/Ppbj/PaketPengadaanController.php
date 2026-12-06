<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Models\AlokasiMak;
use App\Models\Pengadaan;
use App\Models\PenugasanPPK;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaketPengadaanController extends Controller
{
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
     * Menampilkan alokasi MAK yang sudah memenuhi persyaratan PPBJ.
     */
    public function index()
    {
        $alokasi = AlokasiMak::query()
            ->with([
                'mak',
                'pengajuan.pemohon',
                'pengadaan',
            ])
            ->whereNotNull('alokasi_mak.Id_MAK')
            ->whereHas('pengajuan', function ($query) {
                $query
                    ->whereNotIn('pengajuan_surat.Status_surat', [
                        'Draft',
                        'Revisi',
                        'Ditolak',
                    ])
                    ->whereColumn(
                        'alokasi_mak.Versi_pengajuan',
                        'pengajuan_surat.Versi_pengajuan'
                    );

                foreach ([
                    'Wadir 2',
                    'PPK',
                    'Memo Wadir 2',
                    'Memo PPK',
                ] as $tahapan) {
                    $query->whereExists(function ($approval) use ($tahapan) {
                        $approval
                            ->selectRaw('1')
                            ->from('riwayat_approval as ra')
                            ->whereColumn(
                                'ra.Id_pengajuan',
                                'pengajuan_surat.Id_pengajuan'
                            )
                            ->whereColumn(
                                'ra.Versi_pengajuan',
                                'pengajuan_surat.Versi_pengajuan'
                            )
                            ->where('ra.Tahapan_approval', $tahapan)
                            ->where('ra.Status_approval', 'Disetujui')
                            ->whereRaw(
                                '"ra"."Id_approval" = (
                                    SELECT MAX(ra2."Id_approval")
                                    FROM "riwayat_approval" AS ra2
                                    WHERE ra2."Id_pengajuan" = "ra"."Id_pengajuan"
                                      AND ra2."Versi_pengajuan" = "ra"."Versi_pengajuan"
                                      AND ra2."Tahapan_approval" = ?
                                )',
                                [$tahapan]
                            );
                    });
                }
            })
            ->orderBy('Id_pengajuan')
            ->orderBy('Urutan_alokasi')
            ->get()
            ->map(function ($item) {
                $totalPaket = (float) $item->pengadaan
                    ->sum('Nominal_anggaran');

                return [
                    'id' => $item->Id_alokasi,
                    'nomor_surat' => $item->pengajuan->No_surat,
                    'unit' => $item->pengajuan->pemohon?->Asal_unit
                        ?: $item->pengajuan->Asal_surat
                        ?: '-',
                    'mak' => $item->mak?->Kode_MAK
                        . ' - '
                        . $item->mak?->Nama_MAK,
                    'nominal_alokasi' => (float) $item->Nominal_alokasi,
                    'total_paket' => $totalPaket,
                    'sisa_anggaran' => (float) $item->Nominal_alokasi
                        - $totalPaket,
                    'jumlah_paket' => $item->pengadaan->count(),
                ];
            });

        // Role PPK pada pemetaan role proyek adalah Id_role = 6.
        $daftarPpk = User::query()
            ->where('Id_role', 6)
            ->orderBy('Nama_lengkap')
            ->get([
                'Id_user',
                'Nama_lengkap',
            ]);

        return view('ppbj.paket.index', [
            'alokasi' => $alokasi,
            'daftarPpk' => $daftarPpk,
            'opsiJenis' => self::OPSI_JENIS,
            'opsiMetode' => self::OPSI_METODE,
        ]);
    }

    /**
     * Membuat satu paket pengadaan dari satu alokasi MAK.
     */
    public function store(Request $request, int $id)
    {
        $validated = $request->validate([
            'jenis_pengadaan' => [
                'required',
                Rule::in(self::OPSI_JENIS),
            ],
            'metode_pengadaan' => [
                'required',
                Rule::in(self::OPSI_METODE),
            ],
            'nominal_anggaran' => [
                'required',
                'numeric',
                'gt:0',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],
            'id_user_ppk' => [
                'required',
                'integer',
                Rule::exists('users', 'Id_user')
                    ->where('Id_role', 6),
            ],
        ]);

        DB::transaction(function () use ($id, $validated) {
            // Kunci alokasi agar dua proses penyimpanan tidak
            // menggunakan sisa anggaran yang sama secara bersamaan.
            $alokasi = AlokasiMak::query()
                ->where('Id_alokasi', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($alokasi->Id_MAK === null) {
                throw ValidationException::withMessages([
                    'alokasi' => 'Alokasi ini belum memiliki MAK.',
                ]);
            }

            if (!$this->alokasiMemenuhiSyarat($alokasi)) {
                throw ValidationException::withMessages([
                    'alokasi' => 'Alokasi tidak lagi memenuhi persyaratan persetujuan PPBJ.',
                ]);
            }

            // Hitung seluruh paket yang sudah menggunakan alokasi ini.
            $paketLama = DB::table('pengadaan')
                ->where('Id_alokasi', $id)
                ->pluck('Nominal_anggaran');

            $totalTerpakai = 0;

            foreach ($paketLama as $nominalLama) {
                $totalTerpakai += $this->rupiahKeSen($nominalLama);
            }

            $nominalAlokasi = $this->rupiahKeSen(
                $alokasi->Nominal_alokasi
            );

            $nominalPaket = $this->rupiahKeSen(
                $validated['nominal_anggaran']
            );

            $sisaAnggaran = $nominalAlokasi - $totalTerpakai;

            if ($nominalPaket > $sisaAnggaran) {
                throw ValidationException::withMessages([
                    'nominal_anggaran' =>
                        'Nominal paket melebihi sisa anggaran alokasi. Sisa anggaran saat ini Rp'
                        . number_format($sisaAnggaran / 100, 2, ',', '.'),
                ]);
            }

            // Buat paket pengadaan.
            $paket = new Pengadaan();

            $paket->Id_pengajuan = $alokasi->Id_pengajuan;
            $paket->Id_MAK = $alokasi->Id_MAK;
            $paket->Id_alokasi = $alokasi->Id_alokasi;

            // Kolom lama masih ada di tabel dan nullable.
            $paket->Id_PPK_assigned = $validated['id_user_ppk'];

            $paket->Jenis_pengadaan = $validated['jenis_pengadaan'];
            $paket->Metode_pengadaan = $validated['metode_pengadaan'];
            $paket->Nominal_anggaran = number_format(
                $nominalPaket / 100,
                2,
                '.',
                ''
            );
            $paket->Status_pengadaan = 'diproses';

            $paket->save();

            // Simpan penugasan PPK pada tabel penugasan_ppk.
            PenugasanPPK::create([
                'Id_pengadaan' => $paket->Id_pengadaan,
                'Id_user_ppk' => $validated['id_user_ppk'],
            ]);
        });

        return redirect()
            ->route('ppbj.paket.index')
            ->with('success', 'Paket pengadaan berhasil dibuat.');
    }

    /**
     * Memastikan pengajuan masih versi aktif dan
     * empat keputusan terakhir semuanya Disetujui.
     */
    private function alokasiMemenuhiSyarat(AlokasiMak $alokasi): bool
    {
        $pengajuan = DB::table('pengajuan_surat')
            ->where('Id_pengajuan', $alokasi->Id_pengajuan)
            ->where('Versi_pengajuan', $alokasi->Versi_pengajuan)
            ->whereNotIn('Status_surat', [
                'Draft',
                'Revisi',
                'Ditolak',
            ])
            ->exists();

        if (!$pengajuan) {
            return false;
        }

        foreach ([
            'Wadir 2',
            'PPK',
            'Memo Wadir 2',
            'Memo PPK',
        ] as $tahapan) {
            $statusTerakhir = DB::table('riwayat_approval')
                ->where('Id_pengajuan', $alokasi->Id_pengajuan)
                ->where('Versi_pengajuan', $alokasi->Versi_pengajuan)
                ->where('Tahapan_approval', $tahapan)
                ->orderByDesc('Id_approval')
                ->value('Status_approval');

            if ($statusTerakhir !== 'Disetujui') {
                return false;
            }
        }

        return true;
    }

    /**
     * Mengubah nilai rupiah menjadi satuan sen
     * agar perhitungan nominal tidak mengandalkan pecahan float.
     */
    private function rupiahKeSen($nilai): int
    {
        $nilai = number_format((float) $nilai, 2, '.', '');

        [$rupiah, $sen] = explode('.', $nilai);

        return ((int) $rupiah * 100) + (int) $sen;
    }
}
