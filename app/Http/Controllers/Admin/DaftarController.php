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
use App\Models\Reminder;
use App\Models\PenerimaanBarang;
use App\Models\Pembayaran;
use App\Models\AuditTrail;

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


        // Khusus Reminder: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'reminder') {

            $reminder = Reminder::with(['pengadaan.pengajuan'])
                ->orderBy('Id_reminder')
                ->get();

            // Memetakan data Reminder aktual untuk tabel.
            $data['baris'] = $reminder->map(function (Reminder $item) {

                $pengadaanId = $item->Id_pengadaan;

                $referensi = $item->pengadaan?->pengajuan?->No_surat
                    ?: 'Pengadaan #' . $pengadaanId;

                return [
                    'id' => $item->Id_reminder,
                    'referensi' => $referensi,
                    'jenis_termin' => $item->Jenis_termin ?: '-',
                    'termin_ke' => $item->Termin_ke ?? '-',
                    'tanggal_pengiriman' => $item->Tanggal_pengiriman
                        ? $item->Tanggal_pengiriman->format('d M Y')
                        : '-',
                    'tanggal_alarm_h2' => $item->Tanggal_alarm_H2
                        ? $item->Tanggal_alarm_H2->format('d M Y')
                        : '-',
                    'status' => $item->Status_reminder ?: '-',
                ];
            })->all();

            // Menghitung ringkasan berdasarkan status aktual.
            $ringkasanStatus = $reminder
                ->groupBy(fn (Reminder $item) => $item->Status_reminder ?: '-')
                ->map(fn ($items, $status) => [
                    'jumlah' => $items->count(),
                    'label' => $status,
                ])
                ->values()
                ->all();

            $data['kartu'] = array_merge(
                [
                    [
                        'jumlah' => $reminder->count(),
                        'label' => 'Total Reminder',
                    ],
                ],
                $ringkasanStatus
            );

            // Kolom tabel berdasarkan struktur tabel Reminder.
            $data['kolom'] = [
                [
                    'label' => 'Referensi Pengadaan',
                    'tipe' => 'utama',
                    'kunci' => 'referensi',
                ],
                [
                    'label' => 'Jenis Termin',
                    'tipe' => 'teks',
                    'kunci' => 'jenis_termin',
                ],
                [
                    'label' => 'Termin Ke',
                    'tipe' => 'teks',
                    'kunci' => 'termin_ke',
                ],
                [
                    'label' => 'Tanggal Pengiriman',
                    'tipe' => 'teks',
                    'kunci' => 'tanggal_pengiriman',
                ],
                [
                    'label' => 'Tanggal Alarm H-2',
                    'tipe' => 'teks',
                    'kunci' => 'tanggal_alarm_h2',
                ],
                [
                    'label' => 'Status',
                    'tipe' => 'pil',
                    'kunci' => 'status',
                    'pil' => [],
                ],
            ];
        }

        

        // Khusus Penerimaan Barang: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'penerimaan') {

            $penerimaan = PenerimaanBarang::with([
                'pengadaan.pengajuan',
                'petugas',
            ])
                ->orderBy('Id_penerimaan')
                ->get();

            $data['baris'] = $penerimaan->map(function (PenerimaanBarang $item) {

                $pengadaanId = $item->Id_pengadaan;

                $referensi = $item->pengadaan?->pengajuan?->No_surat
                    ?: 'Pengadaan #' . $pengadaanId;

                return [
                    'id' => $item->Id_penerimaan,
                    'referensi' => $referensi,
                    'barang' => $item->pengadaan?->Jenis_pengadaan ?: '-',
                    'tanggal' => $item->Tanggal_terima
                        ? $item->Tanggal_terima->format('d M Y')
                        : '-',
                    'petugas' => $item->petugas?->Nama_lengkap ?: '-',
                    'bukti' => $item->Bukti_terima ?: '-',
                    'status' => $item->Status_terima ?: '-',
                ];
            })->all();

            $ringkasanStatus = $penerimaan
                ->groupBy(fn (PenerimaanBarang $item) => $item->Status_terima ?: 'Belum ada status')
                ->map(fn ($items, $status) => [
                    'jumlah' => $items->count(),
                    'label' => $status,
                ])
                ->values()
                ->all();

            $data['kartu'] = array_merge(
                [
                    [
                        'jumlah' => $penerimaan->count(),
                        'label' => 'Total Penerimaan',
                    ],
                ],
                $ringkasanStatus
            );
        }

        
        // Khusus Pembayaran: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'pembayaran') {

            $pembayaran = Pembayaran::with([
                'pengadaan.pengajuan',
                'petugasKeuangan',
                'dokumen',
            ])
                ->orderBy('Id_pembayaran')
                ->get();

            // Memetakan data pembayaran aktual.
            $data['baris'] = $pembayaran->map(function (Pembayaran $item) {

                $pengadaanId = $item->Id_pengadaan;

                $referensi = $item->pengadaan?->pengajuan?->No_surat
                    ?: 'Pengadaan #' . $pengadaanId;

                $nominal = $item->Nominal_dibayar !== null
                    ? 'Rp ' . number_format((float) $item->Nominal_dibayar, 0, ',', '.')
                    : '-';

                return [
                    'id' => $item->Id_pembayaran,
                    'referensi' => $referensi,
                    'penyedia' => $item->pengadaan?->Vendor ?: '-',
                    'nominal' => $nominal,
                    'tanggal' => $item->Tanggal_bayar
                        ? $item->Tanggal_bayar->format('d M Y')
                        : '-',
                    'status' => $item->Status_bayar ?: '-',
                    'bruto' => $item->Bruto ?: '-',
                    'neto' => $item->Neto ?: '-',
                    'termin_ke' => $item->Termin_ke ?? '-',
                    'petugas' => $item->petugasKeuangan?->Nama_lengkap ?: '-',
                ];
            })->all();

            // Menghitung ringkasan berdasarkan status pembayaran aktual.
            $ringkasanStatus = $pembayaran
                ->groupBy(fn (Pembayaran $item) => $item->Status_bayar ?: 'Belum ada status')
                ->map(fn ($items, $status) => [
                    'jumlah' => $items->count(),
                    'label' => $status,
                ])
                ->values()
                ->all();

            $data['kartu'] = array_merge(
                [
                    [
                        'jumlah' => $pembayaran->count(),
                        'label' => 'Total Pembayaran',
                    ],
                ],
                $ringkasanStatus
            );
        }

                // Khusus Notifikasi: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'notifikasi') {

            $notifikasi = DB::table('notifikasi as n')
                ->leftJoin(
                    'users as u',
                    'n.Id_user',
                    '=',
                    'u.Id_user'
                )
                ->select(
                    'n.Id_notifikasi',
                    'n.Id_user',
                    'n.Id_pengajuan',
                    'n.Id_pengadaan',
                    'n.Kategori',
                    'n.Judul',
                    'n.Pesan',
                    'n.Icon',
                    'n.Dibaca_pada',
                    'n.created_at',
                    'u.Nama_lengkap'
                )
                ->orderByDesc('n.created_at')
                ->orderByDesc('n.Id_notifikasi')
                ->get();

            // Memetakan notifikasi aktual untuk tabel dan detail.
            $data['baris'] = $notifikasi->map(function ($item) {

                $sudahDibaca = $item->Dibaca_pada !== null;

                return [
                    'id' => $item->Id_notifikasi,
                    'judul' => $item->Judul ?: '-',
                    'pesan' => $item->Pesan ?: '-',
                    'penerima' => $item->Nama_lengkap ?: '-',
                    'kategori' => $item->Kategori ?: '-',
                    'tanggal' => $item->created_at
                        ? \Carbon\Carbon::parse($item->created_at)->format('d M Y')
                        : '-',
                    'status' => $sudahDibaca
                        ? 'Dibaca'
                        : 'Belum dibaca',
                    'icon' => $item->Icon ?: '-',
                    'dibaca_pada' => $item->Dibaca_pada
                        ? \Carbon\Carbon::parse($item->Dibaca_pada)->format('d M Y H:i')
                        : '-',
                    'id_pengajuan' => $item->Id_pengajuan ?? '-',
                    'id_pengadaan' => $item->Id_pengadaan ?? '-',
                ];
            })->all();

            // Menghitung ringkasan dari data notifikasi aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $notifikasi->count(),
                    'label' => 'Total Notifikasi',
                ],
                [
                    'jumlah' => $notifikasi
                        ->whereNull('Dibaca_pada')
                        ->count(),
                    'label' => 'Belum Dibaca',
                ],
                [
                    'jumlah' => $notifikasi
                        ->where('Kategori', 'Approval')
                        ->count(),
                    'label' => 'Approval',
                ],
                [
                    'jumlah' => $notifikasi
                        ->where('Kategori', 'Reminder')
                        ->count(),
                    'label' => 'Reminder',
                ],
            ];
        }

        
        
        // Khusus Tracking Proses Pengadaan.
        elseif ($bagian === 'audit') {

            // Ambil seluruh pengajuan beserta unit pemohon.
            $pengajuan = PengajuanSurat::with(['pemohon.unit'])
                ->orderBy('Id_pengajuan')
                ->get();

            // Ambil riwayat approval terbaru untuk setiap pengajuan.
            $approvalTerbaru = DB::table('riwayat_approval')
                ->select(
                    'Id_pengajuan',
                    'Tahapan_approval',
                    'Status_approval',
                    'Tanggal_approval',
                    'Id_approval'
                )
                ->orderByDesc('Tanggal_approval')
                ->orderByDesc('Id_approval')
                ->get()
                ->groupBy('Id_pengajuan')
                ->map(fn ($items) => $items->first());

            // Satu pengajuan hanya menghasilkan satu baris tracking.
            $data['baris'] = $pengajuan->map(function (
                PengajuanSurat $item
            ) use ($approvalTerbaru) {

                $approval = $approvalTerbaru->get(
                    $item->Id_pengajuan
                );

                $unit = $item->pemohon?->unit?->Nama_unit
                    ?? $item->pemohon?->Asal_unit
                    ?? '-';

                $tahap = $approval?->Tahapan_approval
                    ?? 'Pengajuan Surat';

                $status = $approval?->Status_approval
                    ?? $item->Status_surat
                    ?? '-';

                return [
                    'id' => $item->Id_pengajuan,
                    'referensi' => $item->No_surat ?: '-',
                    'paket' => $item->Judul_surat ?: '-',
                    'unit' => $unit,
                    'tahap' => $tahap,
                    'status' => $status,

                    // Informasi untuk modal Detail.
                    'id_pengajuan' => $item->Id_pengajuan,
                    'status_pengajuan' => $item->Status_surat ?: '-',
                    'tanggal_approval' => $approval?->Tanggal_approval
                        ? \Carbon\Carbon::parse(
                            $approval->Tanggal_approval
                        )->format('d M Y')
                        : '-',
                ];
            })->all();

            // Ringkasan tracking berdasarkan data aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $pengajuan->count(),
                    'label' => 'Total Pengajuan',
                ],
                [
                    'jumlah' => $pengajuan->filter(
                        fn ($item) => $approvalTerbaru->has(
                            $item->Id_pengajuan
                        )
                    )->count(),
                    'label' => 'Sudah Approval',
                ],
                [
                    'jumlah' => DB::table('penerimaan_barang')
                        ->distinct()
                        ->count('Id_pengadaan'),
                    'label' => 'Ada Penerimaan',
                ],
                [
                    'jumlah' => DB::table('pembayaran')
                        ->distinct()
                        ->count('Id_pengadaan'),
                    'label' => 'Ada Pembayaran',
                ],
            ];

            // Kolom tabel Tracking.
            $data['kolom'] = [
                [
                    'label' => 'Nomor Surat',
                    'tipe' => 'utama',
                    'kunci' => 'referensi',
                ],
                [
                    'label' => 'Nama Paket',
                    'tipe' => 'teks',
                    'kunci' => 'paket',
                ],
                [
                    'label' => 'Unit',
                    'tipe' => 'teks',
                    'kunci' => 'unit',
                ],
                [
                    'label' => 'Tahap Proses',
                    'tipe' => 'teks',
                    'kunci' => 'tahap',
                ],
                [
                    'label' => 'Status',
                    'tipe' => 'pil',
                    'kunci' => 'status',
                    'pil' => [],
                ],
            ];

            // Informasi yang ditampilkan saat tombol Detail ditekan.
            $data['detail'] = [
                [
                    'label' => 'ID Pengajuan',
                    'kunci' => 'id_pengajuan',
                ],
                [
                    'label' => 'Nomor Surat',
                    'kunci' => 'referensi',
                ],
                [
                    'label' => 'Nama Paket',
                    'kunci' => 'paket',
                ],
                [
                    'label' => 'Unit',
                    'kunci' => 'unit',
                ],
                [
                    'label' => 'Tahap Proses',
                    'kunci' => 'tahap',
                ],
                [
                    'label' => 'Status Approval',
                    'kunci' => 'status',
                ],
                [
                    'label' => 'Status Pengajuan',
                    'kunci' => 'status_pengajuan',
                ],
                [
                    'label' => 'Tanggal Approval Terakhir',
                    'kunci' => 'tanggal_approval',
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