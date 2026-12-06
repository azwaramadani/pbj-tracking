<?php

namespace App\Http\Controllers\Unit;

use App\Models\PengajuanSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Support\Unit\DataPermohonan;
use Illuminate\Http\Request;

class PermohonanController extends Controller
{
    /** Jumlah baris per halaman pada Daftar Permohonan */
    private const PER_HALAMAN = 8;

    /** Kunci filter status yang diizinkan pada query string ?status= */
    private const FILTER_STATUS = ['semua', 'draft', 'menunggu', 'diproses', 'selesai'];

    /**
     * Daftar Permohonan Saya.
     * Mendukung filter tab (?status=), pencarian (?q=), dan paginasi (?page=) di sisi server,
     * sehingga URL dapat dibagikan dan nanti mudah dialihkan ke query Eloquent.
     */
    
public function index(Request $request)
{
    $status = in_array($request->query('status'), self::FILTER_STATUS, true)
        ? $request->query('status')
        : 'semua';

    $kataKunci = trim((string) $request->query('q', ''));

    $idUser = auth()->user()->Id_user;

    // Pemetaan status tampilan ke status database.
    $pemetaanStatus = [
        'draft' => 'Draft',
        'menunggu' => 'Menunggu Persetujuan Awal',
    ];

    // Query dasar hanya untuk permohonan milik pengguna login.
    $queryDasar = PengajuanSurat::query()
        ->where('Id_user_pemohon', $idUser);

    // Menghitung jumlah data setiap tab.
    $jumlahTab = [
        'semua' => (clone $queryDasar)->count(),
        'draft' => (clone $queryDasar)
            ->where('Status_surat', 'Draft')
            ->count(),
        'menunggu' => (clone $queryDasar)
            ->where('Status_surat', 'Menunggu Persetujuan Awal')
            ->count(),
        'diproses' => 0,
        'selesai' => 0,
    ];

    $query = clone $queryDasar;

    // Filter status.
    if ($status !== 'semua') {
        if (isset($pemetaanStatus[$status])) {
            $query->where('Status_surat', $pemetaanStatus[$status]);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    // Pencarian nomor surat dan judul pengadaan.
    if ($kataKunci !== '') {
        $query->where(function ($subQuery) use ($kataKunci) {
            $subQuery
                ->where('No_surat', 'ILIKE', "%{$kataKunci}%")
                ->orWhere('Judul_surat', 'ILIKE', "%{$kataKunci}%");
        });
    }

    // Mengambil data terbaru dengan paginasi.
    $permohonan = $query
        ->orderByDesc('Id_pengajuan')
        ->paginate(self::PER_HALAMAN)
        ->withQueryString();

    return view('unit.permohonan.index', [
        'permohonan' => $permohonan,
        'jumlahTab' => $jumlahTab,
        'statusAktif' => $status,
        'kataKunci' => $kataKunci,
    ]);
}


    /** Formulir Revisi Pengajuan: formulir terisi data lama + kotak Permintaan Perbaikan */
   

public function revisi(int $id)
{
    // Ambil pengajuan milik pengguna yang sedang login.
    $pengajuan = PengajuanSurat::with('dokumen')
        ->where('Id_user_pemohon', auth()->user()->Id_user)
        ->findOrFail($id);

    // Periksa apakah versi aktif memiliki keputusan Revisi.
    $versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

    $adaRevisiAktif = DB::table('riwayat_approval')
        ->where('Id_pengajuan', $id)
        ->where('Versi_pengajuan', $versiAktif)
        ->where('Status_approval', 'Revisi')
        ->exists();

    $adaPenolakanAktif = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $id)
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Status_approval', 'Ditolak')
    ->exists();

    // Hanya Draft atau pengajuan yang diminta revisi yang boleh diedit.
    abort_unless(
    $pengajuan->Status_surat === 'Draft' ||
    ($adaRevisiAktif && !$adaPenolakanAktif),
    404
);

    // Ambil dokumen Surat Permohonan dari versi aktif saja.
   $dokumenLama = $pengajuan->dokumen
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Kategori_dokumen', 'Surat Permohonan')
    ->sortByDesc('Id_dokumen')
    ->first();


    // Ambil catatan revisi atau penolakan dari approval versi saat ini.
$approvalTerakhir = DB::table('riwayat_approval')
    ->leftJoin(
        'users',
        'riwayat_approval.Id_user_approver',
        '=',
        'users.Id_user'
    )
    ->where('riwayat_approval.Id_pengajuan', $id)
    ->where(
        'riwayat_approval.Versi_pengajuan',
        $pengajuan->Versi_pengajuan
    )
    ->whereIn('riwayat_approval.Tahapan_approval', [
    'Wadir 2',
    'PPK',
    'Memo Wadir 2',
    'Memo PPK',
])
    ->where('riwayat_approval.Status_approval', 'Revisi')
    ->select(
        'riwayat_approval.*',
        'users.Nama_lengkap'
    )
    ->orderByDesc('riwayat_approval.Id_approval')
    ->first();

    $permohonan = [
        'id' => $pengajuan->Id_pengajuan,
        'no_surat' => $pengajuan->No_surat,
        'judul' => $pengajuan->Judul_surat,
        'nilai_anggaran' => $pengajuan->Nominal_pengadaan,
        'deskripsi' => $pengajuan->Tujuan_pengadaan,
        'asal_unit' => $pengajuan->Asal_surat,

        'dokumen' => [
    'surat_permohonan' => $dokumenLama,
    ],

        // Draft belum memiliki catatan permintaan revisi dari peninjau.
        'permintaan_perbaikan' => [
        'diminta_oleh' => $approvalTerakhir->Nama_lengkap ?? '-',
        'peninjau' => $approvalTerakhir->Tahapan_approval ?? '-',
        'waktu' => $approvalTerakhir && $approvalTerakhir->Tanggal_approval
        ? \Carbon\Carbon::parse($approvalTerakhir->Tanggal_approval)
            ->format('d/m/Y H:i')
        : '-',
        'penanggung_jawab' => 'Unit Pemohon',
        'catatan' => $approvalTerakhir->Catatan
        ?? 'Pengajuan ini masih berstatus Draft dan dapat dilengkapi sebelum dikirim.',
],

    ];

    return view('unit.permohonan.revisi', [
        'permohonan' => $permohonan,
    ]);
}


    /** Detail Permohonan berdasarkan id */
    
public function show(int $id)
{
    // 1. Ambil pengajuan milik pengguna yang sedang login.
    $pengajuan = PengajuanSurat::with('dokumen')
        ->where('Id_user_pemohon', auth()->user()->Id_user)
        ->findOrFail($id);

    // 2. Ambil riwayat persetujuan berdasarkan pengajuan.
    $riwayatApproval = DB::table('riwayat_approval')
        ->leftJoin(
            'users',
            'riwayat_approval.Id_user_approver',
            '=',
            'users.Id_user'
        )
        ->where('riwayat_approval.Id_pengajuan', $id)
        ->select(
            'riwayat_approval.*',
            'users.Nama_lengkap'
        )
        ->orderBy('riwayat_approval.Tanggal_approval')
        ->orderBy('riwayat_approval.Id_approval')
        ->get();

    // 3. Pemetaan status database ke status komponen frontend.
    $ubahStatus = function ($status) {
        $status = mb_strtolower(trim((string) $status));

        if (str_contains($status, 'belum disetujui')) {
            return 'menunggu';
        }

        if (
            str_contains($status, 'tidak disetujui') ||
            str_contains($status, 'tolak') ||
            str_contains($status, 'reject')
        ) {
            return 'ditolak';
        }

        if (
            str_contains($status, 'revisi') ||
            str_contains($status, 'perbaikan')
        ) {
            return 'revisi';
        }

        if (
            str_contains($status, 'setuju') ||
            str_contains($status, 'approved') ||
            str_contains($status, 'accept')
        ) {
            return 'disetujui';
        }

        return 'menunggu';
    };

   // 4. Cari approval berdasarkan tahapan dan versi aktif.
$versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

$adaRevisiAktif = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $id)
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Status_approval', 'Revisi')
    ->exists();

$adaPenolakanAktif = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $id)
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Status_approval', 'Ditolak')
    ->exists();

$bolehRevisi = (
    $pengajuan->Status_surat === 'Draft' ||
    ($adaRevisiAktif && !$adaPenolakanAktif)
);

$approvalBerdasarkanTahap = function ($tahapan) use (
    $riwayatApproval,
    $versiAktif
) {
    return $riwayatApproval
        ->filter(function ($item) use ($tahapan, $versiAktif) {
            return (int) ($item->Versi_pengajuan ?? 1) === $versiAktif
                && $item->Tahapan_approval === $tahapan;
        })
        ->last();
};

// Approval awal.
$approvalWadir = $approvalBerdasarkanTahap('Wadir 2');
$approvalPpk = $approvalBerdasarkanTahap('PPK');
$approvalPerencanaan = $approvalBerdasarkanTahap('Perencanaan');

// Approval memo.
$approvalMemoWadir = $approvalBerdasarkanTahap('Memo Wadir 2');
$approvalMemoPpk = $approvalBerdasarkanTahap('Memo PPK');


// Periksa apakah Perencanaan sudah menyimpan alokasi
// untuk versi pengajuan yang sedang aktif.
$adaAlokasiAktif = DB::table('alokasi_mak')
    ->where('Id_pengajuan', $id)
    ->where('Versi_pengajuan', $versiAktif)
    ->exists();


    // 5. Format nominal pengadaan.
    $nominal = preg_replace(
        '/\D+/',
        '',
        (string) $pengajuan->Nominal_pengadaan
    );

    $nominalFormat = $nominal !== ''
        ? 'Rp ' . number_format((int) $nominal, 0, ',', '.')
        : '-';

    // 6. Format tanggal pengajuan.
    $tanggalPengajuan = $pengajuan->Tanggal_surat
        ? $pengajuan->Tanggal_surat->format('d/m/Y')
        : '-';

    // 7. Ambil Surat Permohonan dari versi aktif saja.
$lampiran = $pengajuan->dokumen
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Kategori_dokumen', 'Surat Permohonan')
    ->sortByDesc('Id_dokumen')
    ->take(1)
    ->map(function ($dokumen) {
        $disk = Storage::disk('public');

        $ukuran = $disk->exists($dokumen->File_path)
            ? $disk->size($dokumen->File_path)
            : 0;

        return [
            'nama' => basename($dokumen->File_path),
            'ukuran' => $ukuran > 0
                ? number_format($ukuran / 1024, 1, ',', '.') . ' KB'
                : 'Ukuran tidak tersedia',
        ];
    })
    ->values()
    ->all();

    // 8. Data kartu persetujuan Wadir 2.
    $dataWadir = [
        'judul' => 'Persetujuan Wadir 2',
        'subjudul' => 'Pemeriksaan dan persetujuan awal',
        'status' => $approvalWadir
            ? $ubahStatus($approvalWadir->Status_approval)
            : 'menunggu',
        'penanggung_jawab' => $approvalWadir->Nama_lengkap
            ?? 'Wadir 2',
        'waktu' => $approvalWadir && $approvalWadir->Tanggal_approval
            ? \Carbon\Carbon::parse($approvalWadir->Tanggal_approval)
                ->format('d/m/Y H:i')
            : '-',
    ];

    // Data kartu persetujuan PPK.
$dataPpk = [
    'judul' => 'Persetujuan PPK',
    'subjudul' => 'Pemeriksaan dan persetujuan awal',
    'status' => $approvalPpk
        ? $ubahStatus($approvalPpk->Status_approval)
        : 'menunggu',
    'penanggung_jawab' => $approvalPpk->Nama_lengkap
        ?? 'PPK',
    'waktu' => $approvalPpk && $approvalPpk->Tanggal_approval
        ? \Carbon\Carbon::parse($approvalPpk->Tanggal_approval)
            ->format('d/m/Y H:i')
        : '-',
];

    // 9. Data kartu persetujuan Perencanaan.
    
$dataPerencanaan = [
    'judul' => 'Pemeriksaan Perencanaan',
    'subjudul' => 'Pemeriksaan anggaran dan penentuan MAK',
    'status' => $adaAlokasiAktif
        ? 'disetujui'
        : 'menunggu',
    'penanggung_jawab' => 'Tim Perencanaan',
    'waktu' => '-',
];


    // 10. Data tabel riwayat aktivitas.
    $riwayat = $riwayatApproval->map(function ($item) {
        return [
            'waktu' => $item->Tanggal_approval
                ? \Carbon\Carbon::parse($item->Tanggal_approval)
                    ->format('d/m/Y H:i')
                : '-',

            'user' => $item->Nama_lengkap ?? '-',
            'role' => $item->Tahapan_approval ?? '-',
            'aktivitas' => 'Proses persetujuan',
            'sebelumnya' => '-',
            'baru' => $item->Status_approval ?? '-',
            'catatan' => $item->Catatan ?? '-',
        ];
    })->values()->all();

    // 11. Susun data sesuai kebutuhan show.blade.php.
    $permohonan = [
        'id' => $pengajuan->Id_pengajuan,
        'status' => $pengajuan->Status_surat,
        'boleh_revisi' => $bolehRevisi,
        'no_surat' => $pengajuan->No_surat,
        'judul' => $pengajuan->Judul_surat,
        'nilai_anggaran' => $nominalFormat,
        'unit' => $pengajuan->Asal_surat,
        'deskripsi' => $pengajuan->Tujuan_pengadaan,
        'tgl_kirim_lengkap' => $tanggalPengajuan,
        'lampiran' => $lampiran,

        'persetujuan' => [
            'wadir2' => $dataWadir,
            'ppk' => $dataPpk,
            'perencanaan' => $dataPerencanaan,
        ],

        'riwayat' => $riwayat,
    ];

   
// 12. Tentukan status setiap tahapan timeline.
$statusSurat = $pengajuan->Status_surat;

// Persetujuan awal Wadir 2.
$wadirState = $approvalWadir
    ? $ubahStatus($approvalWadir->Status_approval)
    : (
        $statusSurat === 'Menunggu Persetujuan Awal'
            ? 'aktif'
            : 'menunggu'
    );

// Persetujuan awal PPK.
$ppkState = $approvalPpk
    ? $ubahStatus($approvalPpk->Status_approval)
    : (
        $statusSurat === 'Menunggu Persetujuan Awal'
            ? 'aktif'
            : 'menunggu'
    );

// Kedua persetujuan awal harus disetujui.
$persetujuanAwalLengkap = (
    $wadirState === 'disetujui'
    && $ppkState === 'disetujui'
);

// Perencanaan selesai jika alokasi versi aktif tersedia.
$perencanaanState = $adaAlokasiAktif
    ? 'selesai'
    : (
        $persetujuanAwalLengkap
            ? 'aktif'
            : 'menunggu'
    );

// Memo Wadir 2 dan PPK berjalan secara independen.
// Masing-masing baru aktif setelah alokasi MAK selesai.
$memoWadirState = $approvalMemoWadir
    ? $ubahStatus($approvalMemoWadir->Status_approval)
    : (
        $adaAlokasiAktif
            ? 'aktif'
            : 'menunggu'
    );

$memoPpkState = $approvalMemoPpk
    ? $ubahStatus($approvalMemoPpk->Status_approval)
    : (
        $adaAlokasiAktif
            ? 'aktif'
            : 'menunggu'
    );

// PPBJ baru dapat dimulai jika kedua memo disetujui.
$keduaMemoDisetujui = (
    $memoWadirState === 'disetujui'
    && $memoPpkState === 'disetujui'
);

if (
    $memoWadirState === 'ditolak' ||
    $memoPpkState === 'ditolak'
) {
    $ppbjState = 'ditolak';
} elseif (
    $memoWadirState === 'revisi' ||
    $memoPpkState === 'revisi'
) {
    $ppbjState = 'revisi';
} elseif ($keduaMemoDisetujui) {
    $ppbjState = 'aktif';
} else {
    $ppbjState = 'menunggu';
}

// 13. Susun timeline lengkap.
$alur = [
    [
        'state' => $statusSurat === 'Draft' ? 'aktif' : 'selesai',
        'nomor' => '01.',
        'judul' => 'Pengajuan Permohonan',
        'peran' => 'User Unit',
        'bullet' => true,
        'keterangan' => 'Unit mengisi dan mengirim surat permohonan pengadaan.',
    ],
    [
        'state' => $wadirState,
        'nomor' => '02.',
        'judul' => 'Persetujuan Wadir 2',
        'peran' => 'Wadir 2',
        'bullet' => true,
        'keterangan' => 'Pemeriksaan dan persetujuan awal permohonan.',
    ],
    [
        'state' => $ppkState,
        'nomor' => '03.',
        'judul' => 'Persetujuan PPK',
        'peran' => 'PPK',
        'bullet' => true,
        'keterangan' => 'Pemeriksaan dan persetujuan awal permohonan.',
    ],
    [
        'state' => $perencanaanState,
        'nomor' => '04.',
        'judul' => 'Pemeriksaan Anggaran dan MAK',
        'peran' => 'Perencanaan',
        'bullet' => true,
        'keterangan' => 'Perencanaan melakukan pembagian anggaran dan menentukan MAK.',
    ],
    [
        'state' => $memoWadirState,
        'nomor' => '05.',
        'judul' => 'Persetujuan Memo Wadir 2',
        'peran' => 'Wadir 2',
        'bullet' => true,
        'keterangan' => 'Wadir 2 mengunggah dan memberikan keputusan atas memo.',
    ],
    [
        'state' => $memoPpkState,
        'nomor' => '06.',
        'judul' => 'Persetujuan Memo PPK',
        'peran' => 'PPK',
        'bullet' => true,
        'keterangan' => 'PPK mengunggah dan memberikan keputusan atas memo.',
    ],
    [
        'state' => $ppbjState,
        'nomor' => '07.',
        'judul' => 'Proses Pengadaan',
        'peran' => 'PPBJ',
        'bullet' => true,
        'keterangan' => 'Proses pengadaan dapat dilanjutkan setelah kedua memo disetujui.',
    ],
];


    return view('unit.permohonan.show', [
        'permohonan' => $permohonan,
        'alur' => $alur,
    ]);
}



/**
 * Menyimpan draf atau mengirim pengajuan permohonan.
 */
public function store(Request $request)
{
    $request->validate([
        'aksi' => ['required', Rule::in(['draf', 'kirim'])],

        'nomor_surat' => [
            'required',
            'string',
            'max:255',
            'unique:pengajuan_surat,No_surat',
        ],

        'judul_pengadaan' => ['required', 'string', 'max:255'],
        'asal_unit' => ['required', 'string', 'max:255'],
        'alasan_kebutuhan' => ['required', 'string', 'max:255'],
        'nilai_anggaran' => ['nullable', 'string', 'max:255'],

       
        'surat_permohonan' => [
       Rule::requiredIf($request->aksi === 'kirim'),
      'nullable',
      'file',
      'mimes:pdf',
      'max:10240',
    ],

    ], [
        'surat_permohonan.required' => 'Surat Permohonan wajib diunggah sebelum pengajuan dikirim.',
'surat_permohonan.mimes' => 'Surat Permohonan harus menggunakan format PDF.',
'surat_permohonan.max' => 'Ukuran Surat Permohonan maksimal 10 MB.',
'nomor_surat.unique' => 'Nomor surat tersebut sudah pernah digunakan.',
    ]);

    $fileTersimpan = [];

    try {
        DB::transaction(function () use ($request, &$fileTersimpan) {

            // Menentukan status berdasarkan tombol yang ditekan.
            $status = $request->aksi === 'draf'
                ? 'Draft'
                : 'Menunggu Persetujuan Awal';

            // Membuat data pengajuan.
            $pengajuan = PengajuanSurat::create([
                'Id_user_pemohon' => auth()->user()->Id_user,
                'Tujuan_pengadaan' => $request->alasan_kebutuhan,
                'Status_surat' => $status,
                'Asal_surat' => $request->asal_unit,
                'Tanggal_surat' => now()->toDateString(),
                'Judul_surat' => $request->judul_pengadaan,
                'No_surat' => $request->nomor_surat,
                'Nominal_pengadaan' => $request->nilai_anggaran,
            ]);

          
// Menyimpan satu dokumen Surat Permohonan.
if ($request->hasFile('surat_permohonan')) {
    $file = $request->file('surat_permohonan');

    $path = $file->store(
        'dokumen-pengajuan',
        'public'
    );

    $fileTersimpan[] = $path;

    $pengajuan->dokumen()->create([
        'Id_pengadaan' => null,
        'Versi_pengajuan' => 1,
        'Tanggal_dokumen' => now()->toDateString(),
        'File_path' => $path,
        'Kategori_dokumen' => 'Surat Permohonan',
    ]);
}
        });
    } catch (\Throwable $e) {
        // Membersihkan file jika transaksi database gagal.
        if (!empty($fileTersimpan)) {
            Storage::disk('public')->delete($fileTersimpan);
        }

        throw $e;
    }

    if ($request->aksi === 'draf') {
        return redirect()
            ->route('unit.permohonan.create')
            ->with('success', 'Draf permohonan berhasil disimpan.');
    }

    return redirect()
        ->route('unit.permohonan.create')
        ->with('success', 'Permohonan berhasil dikirim dan menunggu persetujuan awal.');
}

    



public function update(Request $request, int $id)
{
    // Ambil pengajuan milik pengguna yang sedang login.
    $pengajuan = PengajuanSurat::with('dokumen')
        ->where('Id_user_pemohon', auth()->user()->Id_user)
        ->findOrFail($id);

    $versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

    // Periksa apakah versi aktif memiliki keputusan Revisi.
    $adaRevisiAktif = DB::table('riwayat_approval')
        ->where('Id_pengajuan', $id)
        ->where('Versi_pengajuan', $versiAktif)
        ->where('Status_approval', 'Revisi')
        ->exists();

    $adaPenolakanAktif = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $id)
    ->where('Versi_pengajuan', $versiAktif)
    ->where('Status_approval', 'Ditolak')
    ->exists();
    
    // Hanya Draft atau pengajuan yang diminta revisi yang boleh diedit.
    abort_unless(
    $pengajuan->Status_surat === 'Draft' ||
    ($adaRevisiAktif && !$adaPenolakanAktif),
    404
);

    $statusSebelumnya = $pengajuan->Status_surat;

    // Validasi data formulir.
    $request->validate([
        'aksi' => ['required', Rule::in(['draf', 'kirim'])],

        'nomor_surat' => [
            'required',
            'string',
            'max:255',
            Rule::unique('pengajuan_surat', 'No_surat')
                ->ignore($pengajuan->Id_pengajuan, 'Id_pengajuan'),
        ],

        'judul_pengadaan' => ['required', 'string', 'max:255'],
        'asal_unit' => ['required', 'string', 'max:255'],
        'alasan_kebutuhan' => ['required', 'string', 'max:255'],
        'nilai_anggaran' => ['nullable', 'string', 'max:255'],

        'surat_permohonan' => [
            'nullable',
            'file',
            'mimes:pdf',
            'max:10240',
        ],
    ]);

    // Ambil dokumen Surat Permohonan versi aktif.
    $dokumenLama = $pengajuan->dokumen
        ->where('Versi_pengajuan', $versiAktif)
        ->where('Kategori_dokumen', 'Surat Permohonan')
        ->sortByDesc('Id_dokumen')
        ->first();

    // Ketika mengirim revisi, wajib unggah Surat Permohonan terbaru.
    if (
        $request->aksi === 'kirim' &&
        $adaRevisiAktif &&
        !$request->hasFile('surat_permohonan')
    ) {
        return back()
            ->withErrors([
                'surat_permohonan' =>
                    'Unggah Surat Permohonan versi terbaru sebelum mengirim revisi.',
            ])
            ->withInput();
    }

    // Ketika mengirim Draft, pastikan dokumen sudah tersedia.
    if (
        $request->aksi === 'kirim' &&
        !$adaRevisiAktif &&
        !$dokumenLama &&
        !$request->hasFile('surat_permohonan')
    ) {
        return back()
            ->withErrors([
                'surat_permohonan' =>
                    'Surat Permohonan wajib diunggah sebelum pengajuan dikirim.',
            ])
            ->withInput();
    }

    $fileTersimpan = [];

    try {
        DB::transaction(function () use (
            $request,
            $pengajuan,
            $statusSebelumnya,
            $adaRevisiAktif,
            &$fileTersimpan
        ) {
            // Kunci data pengajuan selama proses perubahan.
            $pengajuanTerkunci = PengajuanSurat::where(
                'Id_pengajuan',
                $pengajuan->Id_pengajuan
            )
                ->lockForUpdate()
                ->firstOrFail();

            
$versiPengajuan = (int) (
    $pengajuanTerkunci->Versi_pengajuan ?? 1
);

// Periksa kembali keputusan pada versi yang sedang dikunci.
$adaRevisiSekarang = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuanTerkunci->Id_pengajuan)
    ->where('Versi_pengajuan', $versiPengajuan)
    ->where('Status_approval', 'Revisi')
    ->exists();

$adaPenolakanSekarang = DB::table('riwayat_approval')
    ->where('Id_pengajuan', $pengajuanTerkunci->Id_pengajuan)
    ->where('Versi_pengajuan', $versiPengajuan)
    ->where('Status_approval', 'Ditolak')
    ->exists();

// Pastikan pengajuan masih boleh diedit.
abort_unless(
    $pengajuanTerkunci->Status_surat === 'Draft' ||
    ($adaRevisiSekarang && !$adaPenolakanSekarang),
    404
);

// Versi baru hanya dibuat saat revisi dikirim ulang.
if (
    $request->aksi === 'kirim' &&
    $adaRevisiSekarang
) {
    $versiPengajuan++;
}


            // Tentukan status pengajuan.
            if ($request->aksi === 'kirim') {
                $statusBaru = 'Menunggu Persetujuan Awal';
            } else {
                $statusBaru = $pengajuanTerkunci->Status_surat === 'Draft'
    ? 'Draft'
    : $pengajuanTerkunci->Status_surat;
            }

            // Perbarui data pengajuan.
            $pengajuanTerkunci->update([
                'Tujuan_pengadaan' => $request->alasan_kebutuhan,
                'Asal_surat' => $request->asal_unit,
                'Judul_surat' => $request->judul_pengadaan,
                'No_surat' => $request->nomor_surat,
                'Nominal_pengadaan' => $request->nilai_anggaran,
                'Status_surat' => $statusBaru,
            ]);

            $pengajuanTerkunci->Versi_pengajuan = $versiPengajuan;
            $pengajuanTerkunci->save();

            // Simpan dokumen baru tanpa menimpa riwayat dokumen lama.
            if ($request->hasFile('surat_permohonan')) {
                $path = $request->file('surat_permohonan')->store(
                    'dokumen-pengajuan',
                    'public'
                );

                $fileTersimpan[] = $path;

                $pengajuanTerkunci->dokumen()->create([
                    'Id_pengadaan' => null,
                    'Versi_pengajuan' => $versiPengajuan,
                    'Tanggal_dokumen' => now()->toDateString(),
                    'File_path' => $path,
                    'Kategori_dokumen' => 'Surat Permohonan',
                ]);
            }
        });
    } catch (\Throwable $e) {
        // Hapus hanya file baru jika transaksi gagal.
        if (!empty($fileTersimpan)) {
            Storage::disk('public')->delete($fileTersimpan);
        }

        throw $e;
    }

    return redirect()
        ->route('unit.permohonan.index')
        ->with(
            'success',
            $request->aksi === 'draf'
                ? 'Draf permohonan berhasil diperbarui.'
                : 'Permohonan berhasil dikirim dan menunggu persetujuan awal.'
        );
}

}