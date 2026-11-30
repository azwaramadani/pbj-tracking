<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\DaftarAdmin;
use App\Http\Controllers\Concerns\TampilTahapTracking;
use App\Support\Admin\DataAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use DaftarAdmin, TampilTahapTracking;

    public function index(Request $request)
    {
        // 1. Hitung jumlah pengajuan surat.
        $jumlahPengajuan = DB::table('pengajuan_surat')->count();

        // 2. Hitung jumlah paket pengadaan.
        $jumlahPengadaan = DB::table('pengadaan')->count();

        // 3. Hitung pengajuan yang masih menunggu tindak lanjut.
        $menungguTindakLanjut = DB::table('pengajuan_surat')
            ->whereIn('Status_surat', [
                'Menunggu Persetujuan Awal',
                'Disetujui Wadir 2 & PPK',
            ])
            ->count();

        // 4. Hitung seluruh data pada tabel utama aplikasi.
        $tabelUtama = [
            'users',
            'roles',
            'mak',
            'pengajuan_surat',
            'pengadaan',
            'riwayat_approval',
            'dokumen_file',
            'reminder',
            'penerimaan_barang',
            'pembayaran',
            'notifikasi',
        ];

        $totalData = 0;

        foreach ($tabelUtama as $tabel) {
            $totalData += DB::table($tabel)->count();
        }

        // 5. Ambil daftar pengajuan terbaru.
        $baris = DB::table('pengajuan_surat as ps')
            ->leftJoin(
                'users as u',
                'u.Id_user',
                '=',
                'ps.Id_user_pemohon'
            )
            ->select([
                'ps.Id_pengajuan',
                'ps.No_surat',
                'ps.Asal_surat',
                'ps.Judul_surat',
                'ps.Nominal_pengadaan',
                'ps.Status_surat',
                'ps.Tanggal_surat',
                'u.Asal_unit',
            ])
            ->orderByDesc('ps.Tanggal_surat')
            ->orderByDesc('ps.Id_pengajuan')
            ->get()
            ->map(function ($pengajuan) {
                return [
                    'id' => $pengajuan->Id_pengajuan,
                    'no_surat' => $pengajuan->No_surat,
                    'unit' => $pengajuan->Asal_unit
                        ?: ($pengajuan->Asal_surat ?: '-'),
                    'judul' => $pengajuan->Judul_surat,
                    'nilai' => $pengajuan->Nominal_pengadaan
                        ? 'Rp ' . $pengajuan->Nominal_pengadaan
                        : '-',
                    'status' => $pengajuan->Status_surat,
                    'keterangan' => $pengajuan->Tanggal_surat
                        ? date(
                            'd M Y',
                            strtotime($pengajuan->Tanggal_surat)
                        )
                        : '-',
                ];
            })
            ->all();

        // 6. Susun struktur data untuk tampilan Dashboard.
        $data = [
            'judul' => 'Dashboard',
            'deskripsi' => 'Ringkasan administrasi dan pengelolaan SIMPATIK-PBJ.',
            'menu' => 'dashboard',
            'tambah' => false,
            'filter' => 'status',

            'kartu' => [
                [
                    'jumlah' => $jumlahPengajuan,
                    'label' => 'Pengajuan Surat',
                ],
                [
                    'jumlah' => $jumlahPengadaan,
                    'label' => 'Paket Pengadaan',
                ],
                [
                    'jumlah' => $menungguTindakLanjut,
                    'label' => 'Menunggu Tindak Lanjut',
                ],
                [
                    'jumlah' => $totalData,
                    'label' => 'Total Data Terkelola',
                ],
            ],

            'kolom' => [
                [
                    'label' => 'No. Surat',
                    'tipe' => 'utama',
                    'kunci' => 'no_surat',
                ],
                [
                    'label' => 'Unit Pengaju',
                    'tipe' => 'teks',
                    'kunci' => 'unit',
                ],
                [
                    'label' => 'Judul Pengadaan',
                    'tipe' => 'teks',
                    'kunci' => 'judul',
                ],
                [
                    'label' => 'Nilai Estimasi',
                    'tipe' => 'teks',
                    'kunci' => 'nilai',
                ],
                [
                    'label' => 'Status',
                    'tipe' => 'teks',
                    'kunci' => 'status',
                ],
            ],

            'baris' => $baris,
        ];

        return view(
            'admin.daftar',
            $this->susunDaftar($request, $data) + [
                'ruteDetail' => 'admin.dashboard.show',
            ]
        );
    }

    
public function show(int $id)
{
    // Ambil data pengajuan asli berdasarkan primary key.
    $data = DB::table('pengajuan_surat as ps')
        ->leftJoin('users as u', 'u.Id_user', '=', 'ps.Id_user_pemohon')
        ->where('ps.Id_pengajuan', $id)
        ->select([
            'ps.Id_pengajuan',
            'ps.No_surat',
            'ps.Asal_surat',
            'ps.Judul_surat',
            'ps.Tujuan_pengadaan',
            'ps.Nominal_pengadaan',
            'ps.Status_surat',
            'ps.Tanggal_surat',
            'ps.Versi_pengajuan',
            'u.Asal_unit',
        ])
        ->first();

    abort_if($data === null, 404);

    // Ambil riwayat approval untuk versi pengajuan saat ini.
    $riwayat = DB::table('riwayat_approval as ra')
        ->leftJoin('users as u', 'u.Id_user', '=', 'ra.Id_user_approver')
        ->where('ra.Id_pengajuan', $id)
        ->where('ra.Versi_pengajuan', $data->Versi_pengajuan ?? 1)
        ->orderBy('ra.Id_approval')
        ->select([
            'ra.Tahapan_approval',
            'ra.Status_approval',
            'ra.Tanggal_approval',
            'ra.Catatan',
            'u.Nama_lengkap',
        ])
        ->get();

    // Tahap pertama: pengajuan oleh unit.
    $alur = [[
        'nomor' => 1,
        'judul' => 'Permohonan Diajukan',
        'pelaku' => $data->Asal_unit ?: ($data->Asal_surat ?: 'Unit Pemohon'),
        'state' => 'selesai',
        'teks' => $data->Tanggal_surat
            ? 'Tanggal pengajuan: ' . date('d M Y', strtotime($data->Tanggal_surat))
            : 'Data pengajuan tercatat.',
    ]];

    // Tahap berikutnya hanya berasal dari riwayat approval database.
    foreach ($riwayat as $item) {
        $nomor = count($alur) + 1;

        $teks = 'Status: ' . ($item->Status_approval ?: 'Belum diketahui');

        if ($item->Tanggal_approval) {
            $teks .= ' | ' . date(
                'd M Y H:i',
                strtotime($item->Tanggal_approval)
            );
        }

        if ($item->Catatan) {
            $teks .= ' | Catatan: ' . $item->Catatan;
        }

        $alur[] = [
            'nomor' => $nomor,
            'judul' => $item->Tahapan_approval ?: 'Approval',
            'pelaku' => $item->Nama_lengkap ?: 'Pengguna',
            'state' => in_array(
                $item->Status_approval,
                ['Menunggu'],
                true
            ) ? 'aktif' : 'selesai',
            'teks' => $teks,
        ];
    }

    $nominal = $data->Nominal_pengadaan;

    $totalAnggaran = $nominal
        ? (str_starts_with(strtolower(trim($nominal)), 'rp')
            ? $nominal
            : 'Rp ' . $nominal)
        : '-';

    $pengajuan = [
        'id' => $data->Id_pengajuan,
        'status' => $data->Status_surat,
        'nomor_surat' => $data->No_surat ?: '-',
        'unit_pengaju' => $data->Asal_unit
            ?: ($data->Asal_surat ?: '-'),
        'judul' => $data->Judul_surat ?: '-',
        'tujuan' => $data->Tujuan_pengadaan ?: '-',
        'total_anggaran' => $totalAnggaran,
        'alur' => $alur,
    ];

    return view('ppk.tracking.show', [
        'pengajuan' => $pengajuan,
        'layoutRole' => 'admin',
        'menuAktif' => 'dashboard',
        'urlKembali' => route('admin.dashboard'),
        'rutePerTahap' => null,
    ]);
}


    public function tahap(int $id, int $nomor)
    {
        return $this->tampilTahap(
            $id,
            $nomor,
            'admin',
            route('admin.dashboard.show', $id),
            'dashboard'
        );
    }
}
