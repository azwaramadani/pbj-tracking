@extends('layouts.ppbj')

@section('judul_halaman', 'Detail Permohonan')
@section('menu_aktif', 'permohonan-masuk')

@section('konten')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-semibold text-gray-800">
                Detail Permohonan
            </h2>
            <p class="mt-1 text-sm text-gray-500">
                Informasi lengkap permohonan yang telah disetujui.
            </p>
        </div>

        <a
            href="{{ route('ppbj.permohonan-masuk.index') }}"
            class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50"
        >
            Kembali
        </a>
    </div>

    {{-- Informasi Pengajuan --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h3 class="text-base font-semibold text-gray-800">
            Informasi Pengajuan
        </h3>

        <div class="mt-4 grid grid-cols-1 gap-5 md:grid-cols-2">

            <div>
                <p class="text-sm text-gray-500">Nomor Surat</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $pengajuan->No_surat ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Tanggal Surat</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $pengajuan->Tanggal_surat
                        ? $pengajuan->Tanggal_surat->format('d/m/Y')
                        : '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Judul Permohonan</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $pengajuan->Judul_surat ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Pemohon</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $pengajuan->pemohon?->Nama_lengkap ?? '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Unit Pemohon</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $pengajuan->pemohon?->Asal_unit
                        ?: $pengajuan->Asal_surat
                        ?: '-' }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Nominal Pengadaan</p>
                <p class="mt-1 font-semibold text-gray-800">
                    Rp{{ number_format((float) $pengajuan->Nominal_pengadaan, 0, ',', '.') }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Versi Pengajuan</p>
                <p class="mt-1 font-medium text-gray-800">
                    {{ $versiAktif }}
                </p>
            </div>

            <div>
                <p class="text-sm text-gray-500">Status</p>
                <span class="mt-1 inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700">
                    {{ $pengajuan->Status_surat }}
                </span>
            </div>

        </div>

        <div class="mt-5 border-t border-gray-100 pt-5">
            <p class="text-sm text-gray-500">Tujuan Pengadaan</p>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-gray-700">
                {{ $pengajuan->Tujuan_pengadaan ?? '-' }}
            </p>
        </div>
    </div>

    {{-- Dokumen --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h3 class="text-base font-semibold text-gray-800">
            Dokumen Permohonan
        </h3>

        <p class="mt-1 text-sm text-gray-500">
            Dokumen yang ditampilkan berasal dari versi pengajuan aktif.
        </p>

        <div class="mt-4 space-y-3">
            @forelse ($dokumen as $item)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-4">

                    <div>
                        <p class="font-medium text-gray-800">
                            {{ $item['kategori'] }}
                        </p>
                        <p class="mt-1 text-sm text-gray-500">
                            {{ $item['nama_file'] }}
                        </p>
                    </div>

                    @if ($item['tersedia'])
                        <a
                            href="{{ $item['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-lg bg-blue-50 px-4 py-2 text-sm font-medium text-blue-700 hover:bg-blue-100"
                        >
                            Lihat Dokumen
                        </a>
                    @else
                        <span class="text-sm text-red-600">
                            File tidak tersedia
                        </span>
                    @endif

                </div>
            @empty
                <p class="rounded-lg bg-gray-50 p-4 text-center text-sm text-gray-500">
                    Belum ada dokumen pada versi pengajuan ini.
                </p>
            @endforelse
        </div>
    </div>

    {{-- Riwayat Persetujuan --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h3 class="text-base font-semibold text-gray-800">
            Riwayat Persetujuan
        </h3>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[700px] text-left text-sm">

                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50 text-gray-600">
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Tahapan</th>
                        <th class="px-4 py-3">Approver</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Catatan</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">
                    @forelse ($riwayat as $item)
                        <tr>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $item->Tanggal_approval
                                    ? \Carbon\Carbon::parse($item->Tanggal_approval)->format('d/m/Y')
                                    : '-' }}
                            </td>

                            <td class="px-4 py-3 font-medium text-gray-800">
                                {{ $item->Tahapan_approval ?? '-' }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $item->Nama_lengkap ?? '-' }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $item->Status_approval ?? '-' }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $item->Catatan ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                Belum ada riwayat persetujuan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
        </div>
    </div>

</div>
@endsection