<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Controller;
use App\Support\Wadir2\DataMak;
use Illuminate\Http\Request;

class MakController extends Controller
{
    /** Awalan nama route role pemilik halaman */
    protected string $prefixRute = 'wadir2';

    /** Status yang boleh dipakai pada filter tabel */
    private const FILTER_STATUS = [
        'tinjau',
        'selesai',
        'menunggu_approve',
        'ditolak',
        'revisi',
    ];

    /** Jumlah baris per halaman */
    private const PER_HALAMAN = 6;

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $status = in_array($status, self::FILTER_STATUS, true)
            ? $status
            : '';

        // Ambil seluruh permohonan MAK.
        $semuaPermohonan = DataMak::daftar();

        // Hitung ringkasan berdasarkan status seluruh permohonan.
        $ringkasan = [
            [
                'jumlah' => $semuaPermohonan->where('status', 'tinjau')->count(),
                'label' => "Menunggu\nTinjauan",
            ],
            [
                'jumlah' => $semuaPermohonan->where('status', 'selesai')->count(),
                'label' => "Permohonan\nDisetujui",
            ],
            [
                'jumlah' => $semuaPermohonan->where('status', 'menunggu_approve')->count(),
                'label' => "Menunggu\nApprove",
            ],
            [
                'jumlah' => $semuaPermohonan->where('status', 'ditolak')->count(),
                'label' => "Permohonan\nDitolak",
            ],
            [
                'jumlah' => $semuaPermohonan->where('status', 'revisi')->count(),
                'label' => "Perlu\nRevisi",
            ],
        ];

        // Terapkan pencarian dan filter untuk tabel.
        $hasil = $semuaPermohonan
            ->when($q !== '', fn ($c) => $c->filter(
                fn (array $p) => stripos($p['no_surat'], $q) !== false
            ))
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->values();

        $total = $hasil->count();

        $totalHalaman = max(
            1,
            (int) ceil($total / self::PER_HALAMAN)
        );

        $halaman = min(
            max(1, (int) $request->query('page', 1)),
            $totalHalaman
        );

        $baris = $hasil
            ->forPage($halaman, self::PER_HALAMAN)
            ->values();

        return view($this->prefixRute . '.mak.index', [
            'prefixRute' => $this->prefixRute,
            'ringkasan' => $ringkasan,
            'permohonan' => $baris,
            'totalPermohonan' => $total,
            'paginasi' => [
                'halaman' => $halaman,
                'total_halaman' => $totalHalaman,
                'dari' => $total === 0
                    ? 0
                    : ($halaman - 1) * self::PER_HALAMAN + 1,
                'sampai' => ($halaman - 1) * self::PER_HALAMAN
                    + $baris->count(),
                'total' => $total,
            ],
            'filter' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function show(int $id)
    {
        $permohonan = DataMak::cari($id);

        abort_if($permohonan === null, 404);

        return view($this->prefixRute . '.mak.show', [
            'permohonan' => $permohonan,
            'prefixRute' => $this->prefixRute,
        ]);
    }
}

