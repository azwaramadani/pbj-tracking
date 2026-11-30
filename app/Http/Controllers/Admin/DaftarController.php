<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\DaftarAdmin;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\Admin\DataAdmin;
use Illuminate\Http\Request;
use App\Models\Mak;
use App\Models\Unit;
use App\Models\PengajuanSurat;
use App\Models\Pengadaan;
use Illuminate\Support\Facades\DB;
use App\Models\DokumenFile;

class DaftarController extends Controller
{
    use DaftarAdmin;

    public function index(Request $request, string $bagian)
    {
        $data = DataAdmin::bagian($bagian);

        abort_if($data === null, 404);

        // Khusus Pengajuan Surat: ambil data langsung dari PostgreSQL.
        if ($bagian === 'pengajuan') {

            $pengajuan = PengajuanSurat::with(['pemohon.unit'])
                ->orderBy('Id_pengajuan')
                ->get();

            // Memetakan pengajuan aktual untuk tabel.
            $data['baris'] = $pengajuan->map(function (PengajuanSurat $item) {

                $unit = $item->pemohon?->unit?->Nama_unit
                    ?? $item->pemohon?->Asal_unit
                    ?? '-';

                $nominal = is_numeric($item->Nominal_pengadaan)
                    ? 'Rp ' . number_format(
                        (float) $item->Nominal_pengadaan,
                        0,
                        ',',
                        '.'
                    )
                    : ($item->Nominal_pengadaan ?: '-');

                return [
                    'id' => $item->Id_pengajuan,
                    'no_surat' => $item->No_surat,
                    'keterangan' => '',
                    'unit' => $unit,
                    'judul' => $item->Judul_surat,
                    'nilai' => $nominal,
                    'status' => $item->Status_surat,
                ];
            })->all();

            // Menghitung ringkasan berdasarkan status aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $pengajuan->count(),
                    'label' => 'Total Pengajuan',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Draft'
                    )->count(),
                    'label' => 'Draft',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Menunggu Persetujuan Awal'
                    )->count(),
                    'label' => 'Menunggu Persetujuan Awal',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Disetujui Wadir 2 & PPK'
                    )->count(),
                    'label' => 'Disetujui Wadir 2 & PPK',
                ],
            ];
        }

        
// Khusus Data Pengadaan: ambil data langsung dari PostgreSQL.
elseif ($bagian === 'pengadaan') {

    $pengadaan = Pengadaan::with('pengajuan')
        ->orderBy('Id_pengadaan')
        ->get();

    // Memetakan data paket pengadaan aktual.
    $data['baris'] = $pengadaan->map(function (Pengadaan $item) {

        $nominal = is_numeric($item->Nominal_anggaran)
            ? 'Rp ' . number_format(
                (float) $item->Nominal_anggaran,
                0,
                ',',
                '.'
            )
            : ($item->Nominal_anggaran ?: '-');

        return [
            'id' => $item->Id_pengadaan,
            'kode' => $item->Id_pengadaan,
            'no_surat' => $item->pengajuan?->No_surat ?? '-',
            'nama' => $item->pengajuan?->Judul_surat ?? '-',
            'metode' => $item->Metode_pengadaan ?: '-',
            'nilai' => $nominal,
            'status' => $item->Status_pengadaan ?: '-',
        ];
    })->all();

    // Menghitung jumlah paket berdasarkan status aktual.
    $data['kartu'] = [
        [
            'jumlah' => $pengadaan->count(),
            'label' => 'Total Paket',
        ],
        [
            'jumlah' => $pengadaan->whereIn(
                'Status_pengadaan',
                ['diproses', 'revisi', 'tinjauan']
            )->count(),
            'label' => 'Sedang Berjalan',
        ],
        [
            'jumlah' => DB::table('penerimaan_barang')
                ->where('Status_terima', 'selesai')
                ->distinct()
                ->count('Id_pengadaan'),
            'label' => 'Barang Diterima',
        ],
        [
            'jumlah' => $pengadaan->where(
                'Status_pengadaan',
                'selesai'
            )->count(),
            'label' => 'Selesai',
        ],
    ];

    // Kolom tabel Data Pengadaan.
    $data['kolom'] = [
        [
            'label' => 'ID Pengadaan',
            'tipe' => 'utama',
            'kunci' => 'kode',
        ],
        [
            'label' => 'Nomor Surat',
            'tipe' => 'teks',
            'kunci' => 'no_surat',
        ],
        [
            'label' => 'Nama Paket',
            'tipe' => 'teks',
            'kunci' => 'nama',
        ],
        [
            'label' => 'Metode',
            'tipe' => 'teks',
            'kunci' => 'metode',
        ],
        [
            'label' => 'Nilai',
            'tipe' => 'teks',
            'kunci' => 'nilai',
        ],
        [
            'label' => 'Status',
            'tipe' => 'pil',
            'kunci' => 'status',
            'pil' => [
                'diproses' => 'kuning',
                'revisi' => 'kuning',
                'tinjauan' => 'kuning',
                'selesai' => 'hijau',
            ],
        ],
    ];
}

        // Khusus Data Pengadaan: ambil data langsung dari PostgreSQL.
        
        // Khusus Dokumen & Lampiran: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'dokumen') {

            $dokumen = DokumenFile::with('pengajuan')
                ->orderBy('Id_dokumen')
                ->get();

            // Memetakan dokumen aktual untuk ditampilkan pada tabel.
            $data['baris'] = $dokumen->map(function (DokumenFile $item) {

                return [
                    'id' => $item->Id_dokumen,
                    'kode' => $item->Id_dokumen,
                    'keterangan' => $item->pengajuan?->Judul_surat ?? '-',
                    'no_surat' => $item->pengajuan?->No_surat ?? '-',
                    'kategori' => $item->Kategori_dokumen ?: '-',
                    'file' => $item->File_path
                        ? basename($item->File_path)
                        : '-',
                    'tanggal' => $item->Tanggal_dokumen
                        ? $item->Tanggal_dokumen->format('d M Y')
                        : '-',
                ];
            })->all();

            // Menghitung statistik berdasarkan kategori dokumen aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $dokumen->count(),
                    'label' => 'Total Dokumen',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'KAK'
                    )->count(),
                    'label' => 'Dokumen KAK',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'RAB'
                    )->count(),
                    'label' => 'Dokumen RAB',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'Spesifikasi'
                    )->count(),
                    'label' => 'Dokumen Spesifikasi',
                ],
            ];

            // Konfigurasi kolom tabel Dokumen & Lampiran.
            $data['kolom'] = [
                [
                    'label' => 'ID Dokumen',
                    'tipe' => 'utama',
                    'kunci' => 'kode',
                ],
                [
                    'label' => 'Nomor Surat',
                    'tipe' => 'teks',
                    'kunci' => 'no_surat',
                ],
                [
                    'label' => 'Kategori',
                    'tipe' => 'pil',
                    'kunci' => 'kategori',
                    'pil' => [
                        'KAK' => 'biru',
                        'RAB' => 'hijau',
                        'Spesifikasi' => 'kuning',
                    ],
                    'huruf' => false,
                ],
                [
                    'label' => 'Nama File',
                    'tipe' => 'teks',
                    'kunci' => 'file',
                ],
                [
                    'label' => 'Tanggal Dokumen',
                    'tipe' => 'teks',
                    'kunci' => 'tanggal',
                ],
            ];
        }


        // Khusus Riwayat Approval: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'approval') {

            $approval = DB::table('riwayat_approval as ra')
                ->leftJoin(
                    'pengajuan_surat as ps',
                    'ra.Id_pengajuan',
                    '=',
                    'ps.Id_pengajuan'
                )
                ->leftJoin(
                    'pengadaan as p',
                    'ra.Id_pengadaan',
                    '=',
                    'p.Id_pengadaan'
                )
                ->leftJoin(
                    'pengajuan_surat as ps_pengadaan',
                    'p.Id_pengajuan',
                    '=',
                    'ps_pengadaan.Id_pengajuan'
                )
                ->leftJoin(
                    'users as approver',
                    'ra.Id_user_approver',
                    '=',
                    'approver.Id_user'
                )
                ->select(
                    'ra.Id_approval',
                    'ra.Id_pengajuan',
                    'ra.Id_pengadaan',
                    'ra.Versi_pengajuan',
                    'ra.Versi_pengadaan',
                    'ra.Tahapan_approval',
                    'ra.Status_approval',
                    'ra.Tanggal_approval',
                    'ra.Catatan',
                    'approver.Nama_lengkap',
                    DB::raw('COALESCE(ps."No_surat", ps_pengadaan."No_surat") as "No_surat"')
                )
                ->orderByDesc('ra.Tanggal_approval')
                ->orderByDesc('ra.Id_approval')
                ->get();

            // Memetakan riwayat approval aktual untuk tabel.
            $data['baris'] = $approval->map(function ($item) {
                return [
                    'id' => $item->Id_approval,
                    'referensi' => $item->No_surat ?: '-',
                    'tahap' => $item->Tahapan_approval ?: '-',
                    'pelaku' => $item->Nama_lengkap ?: '-',
                    'keputusan' => $item->Status_approval ?: '-',
                    'tanggal' => $item->Tanggal_approval
                        ? \Carbon\Carbon::parse($item->Tanggal_approval)->format('d M Y')
                        : '-',
                    'catatan' => $item->Catatan ?: '-',

                    // Informasi tambahan untuk kebutuhan detail.
                    'versi_pengajuan' => $item->Versi_pengajuan ?? '-',
                    'versi_pengadaan' => $item->Versi_pengadaan ?? '-',
                    'id_pengajuan' => $item->Id_pengajuan ?? '-',
                    'id_pengadaan' => $item->Id_pengadaan ?? '-',
                ];
            })->all();

            
// Menghitung statistik berdasarkan keputusan aktual.
$data['kartu'] = [
    [
        'jumlah' => $approval->count(),
        'label' => 'Total Approval',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Disetujui'
        )->count(),
        'label' => 'Disetujui',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Revisi'
        )->count(),
        'label' => 'Revisi',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Ditolak'
        )->count(),
        'label' => 'Ditolak',
    ],
];
        }


        // Khusus Manajemen Pengguna: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'pengguna') {

            $pengguna = User::with(['role', 'unit'])
                ->orderBy('Id_user')
                ->get();

            // Memetakan data pengguna untuk ditampilkan pada tabel.
            $data['baris'] = $pengguna->map(function (User $user) {
                return [
                    'id' => $user->Id_user,
                    'nama' => $user->Nama_lengkap,
                    'keterangan' => $user->NIP ?: 'NIP belum tersedia',
                    'email' => $user->Email_user,
                    'nip' => $user->NIP ?? '',
                    'unit' => $user->unit?->Nama_unit ?? '-',
                    'Id_unit' => $user->Id_unit,
                    'role' => $user->role?->Nama_role ?? '-',
                    'role_id' => $user->Id_role,
                    'status' => $user->Status_user ?? 'Nonaktif',
                ];
            })->all();

            // Menghitung kartu ringkasan pengguna.
            $data['kartu'] = [
                [
                    'jumlah' => $pengguna->count(),
                    'label' => 'Total Pengguna',
                ],
                [
                    'jumlah' => $pengguna->where('Status_user', 'Aktif')->count(),
                    'label' => 'Akun Aktif',
                ],
                [
                    'jumlah' => $pengguna->where('Status_user', 'Nonaktif')->count(),
                    'label' => 'Nonaktif',
                ],
                [
                    'jumlah' => Role::count(),
                    'label' => 'Role Terdaftar',
                ],
            ];

            // Mengambil pilihan Role langsung dari tabel roles.
            $pilihanRole = Role::orderBy('Id_role')
                ->get(['Id_role', 'Nama_role'])
                ->map(function (Role $role) {
                    return [
                        'value' => (string) $role->Id_role,
                        'label' => $role->Nama_role,
                    ];
                })
                ->all();

            $pilihanUnit = Unit::orderBy('Nama_unit')
                ->get(['Id_unit', 'Nama_unit'])
                ->map(fn ($unit) => [
                    'value' => (string) $unit->Id_unit,
                    'label' => $unit->Nama_unit,
                ])
                ->all();

            // Mengirim pilihan Role dan Unit ke dropdown modal.
            foreach ($data['detail'] as &$field) {
                if ($field['kunci'] === 'role_id') {
                    $field['opsi'] = $pilihanRole;
                }

                if ($field['kunci'] === 'Id_unit') {
                    $field['opsi'] = $pilihanUnit;
                }
            }
            unset($field);
        }

        elseif ($bagian === 'mak') {

            $mak = Mak::orderBy('Kode_MAK')
                ->get();

            // Mengambil data MAK langsung dari PostgreSQL.
            $data['baris'] = $mak->map(function (Mak $item) {
                return [
                    'id' => $item->Id_MAK,
                    'kode' => $item->Kode_MAK,
                    'nama' => $item->Nama_MAK,
                    'jenis' => $item->Jenis_anggaran,
                    'keterangan' => '',
                ];
            })->all();

            // Ringkasan jumlah MAK aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $mak->count(),
                    'label' => 'Total MAK',
                ],
            ];
        }

        elseif ($bagian === 'unit') {

            $units = Unit::withCount('users')
                ->orderBy('Nama_unit')
                ->get();

            // Data Unit aktual dari PostgreSQL.
            $data['baris'] = $units->map(function (Unit $unit) {
                return [
                    'id' => $unit->Id_unit,
                    'nama' => $unit->Nama_unit,
                    'keterangan' => 'ID Unit: ' . $unit->Id_unit,
                ];
            })->all();

            // Ringkasan jumlah Unit.
            $data['kartu'] = [
                [
                    'jumlah' => $units->count(),
                    'label' => 'Total Unit',
                ],
            ];

            // Kolom tabel Unit.
            $data['kolom'] = [
                [
                    'label' => 'Nama Unit / Fakultas',
                    'tipe' => 'utama',
                    'kunci' => 'nama',
                ],
            ];

            // Isian modal Detail dan Edit.
            $data['detail'] = [
                [
                    'label' => 'ID Unit',
                    'kunci' => 'id',
                    'tetap' => true,
                ],
                [
                    'label' => 'Nama Unit / Fakultas',
                    'kunci' => 'nama',
                    'nama' => 'nama',
                ],
            ];
        }

        elseif ($bagian === 'role') {

            $roles = Role::orderBy('Id_role')->get();

            $data['baris'] = $roles->map(function ($role) {
                return [
                    'id' => $role->Id_role,
                    'nama' => $role->Nama_role,
                    'hak_akses' => $role->Hak_akses ?? '-',
                    'keterangan' => 'ID Role: ' . $role->Id_role,
                ];
            })->all();

            $data['kartu'] = [
                [
                    'jumlah' => $roles->count(),
                    'label' => 'Total Role',
                ],
            ];

            $data['kolom'] = [
                [
                    'label' => 'Nama Role',
                    'tipe' => 'utama',
                    'kunci' => 'nama',
                ],
                [
                    'label' => 'Hak Akses',
                    'tipe' => 'teks',
                    'kunci' => 'hak_akses',
                ],
            ];
        }

        return view(
            'admin.daftar',
            $this->susunDaftar($request, $data) + [
                'ruteDetail' => null,
            ]
        );
    }
}
