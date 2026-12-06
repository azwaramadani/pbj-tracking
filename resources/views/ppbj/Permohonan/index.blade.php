@extends('layouts.ppbj')

@section('judul_halaman', 'Permohonan Masuk')
@section('menu_aktif', 'permohonan-masuk')

@section('konten')
<div class="space-y-6">

    <div>
        <h2 class="text-xl font-semibold text-gray-800">
            Permohonan Masuk
        </h2>
        <p class="mt-1 text-sm text-gray-500">
            Daftar permohonan yang telah mendapatkan persetujuan awal
            dari Wadir 2 dan PPK.
        </p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm text-gray-500">
                    Total permohonan
                </p>
                <p class="text-2xl font-semibold text-gray-800">
                    {{ $paginasi['total'] }}
                </p>
            </div>

            <form
                action="{{ route('ppbj.permohonan-masuk.index') }}"
                method="GET"
                class="flex flex-wrap gap-2"
            >
                <input
                    type="text"
                    name="q"
                    value="{{ $filter['q'] }}"
                    placeholder="Cari nomor surat..."
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                >

                <button
                    type="submit"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
                >
                    Cari
                </button>

                @if ($filter['q'] !== '')
                    <a
                        href="{{ route('ppbj.permohonan-masuk.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50"
                    >
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">

                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50 text-gray-600">
                        <th class="px-4 py-3 font-semibold">No.</th>
                        <th class="px-4 py-3 font-semibold">Nomor Surat</th>
                        <th class="px-4 py-3 font-semibold">Tanggal</th>
                        <th class="px-4 py-3 font-semibold">Judul Permohonan</th>
                        <th class="px-4 py-3 font-semibold">Unit Pemohon</th>
                        <th class="px-4 py-3 font-semibold">Nominal</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">

                    @forelse ($baris as $index => $item)
                        <tr class="hover:bg-gray-50">

                            <td class="px-4 py-3 text-gray-500">
                                {{ $paginasi['dari'] + $index }}
                            </td>

                            <td class="px-4 py-3 font-medium text-gray-800">
                                {{ $item['no_surat'] }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $item['tanggal'] }}
                            </td>

                            <td class="px-4 py-3 text-gray-700">
                                {{ $item['judul'] }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $item['unit'] }}
                            </td>

                            <td class="px-4 py-3 font-medium text-gray-800">
                                Rp{{ number_format($item['nominal'], 0, ',', '.') }}
                            </td>

                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700">
                                    {{ $item['status'] }}
                                </span>
                            </td>
                          <td class="px-4 py-3">
    <a
        href="{{ route('ppbj.permohonan-masuk.show', $item['id']) }}"
        class="inline-flex rounded-lg bg-blue-50 px-3 py-2 text-xs font-medium text-blue-700 hover:bg-blue-100"
    >
        Detail
    </a>
</td>        

                        </tr>
                    @empty
                        <tr>
                            <td
                                colspan="8"
                                class="px-4 py-10 text-center"
                            >
                                <p class="font-medium text-gray-700">
                                    Belum ada permohonan masuk.
                                </p>
                                <p class="mt-1 text-sm text-gray-500">
                                    Permohonan akan muncul setelah persetujuan awal
                                    Wadir 2 dan PPK terpenuhi.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        @if ($paginasi['total_halaman'] > 1)
            <div class="mt-5 flex flex-wrap items-center justify-between gap-3">

                <p class="text-sm text-gray-500">
                    Menampilkan {{ $paginasi['dari'] }}
                    sampai {{ $paginasi['sampai'] }}
                    dari {{ $paginasi['total'] }} permohonan
                </p>

                <div class="flex gap-2">

                    @if ($paginasi['halaman'] > 1)
                        <a
                            href="{{ route('ppbj.permohonan-masuk.index', ['q' => $filter['q'], 'page' => $paginasi['halaman'] - 1]) }}"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50"
                        >
                            Sebelumnya
                        </a>
                    @endif

                    @if ($paginasi['halaman'] < $paginasi['total_halaman'])
                        <a
                            href="{{ route('ppbj.permohonan-masuk.index', ['q' => $filter['q'], 'page' => $paginasi['halaman'] + 1]) }}"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50"
                        >
                            Selanjutnya
                        </a>
                    @endif

                </div>
            </div>
        @endif

    </div>
</div>
@endsection