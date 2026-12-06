
@extends('layouts.ppbj')

@section('judul_halaman', 'Paket Pengadaan')
@section('menu_aktif', 'paket')

@section('konten')
<div class="space-y-6">

    <div>
        <h2 class="text-xl font-semibold text-gray-800">
            Pembentukan Paket Pengadaan
        </h2>
        <p class="mt-1 text-sm text-gray-500">
            Pilih alokasi MAK dan bentuk paket pengadaan sesuai kebutuhan.
        </p>
    </div>

    @if (session('success'))
        <div class="rounded-lg bg-green-50 p-4 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold">Paket belum berhasil disimpan.</p>
            <ul class="mt-2 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @forelse ($alokasi as $item)
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

            <div class="border-b border-gray-200 p-5">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h3 class="font-semibold text-gray-800">
                            {{ $item['nomor_surat'] }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-500">
                            Unit: {{ $item['unit'] }}
                        </p>
                        <p class="mt-1 text-sm text-gray-500">
                            MAK: {{ $item['mak'] }}
                        </p>
                    </div>

                    <div class="text-sm">
                        <p class="text-gray-500">Jumlah paket</p>
                        <p class="text-lg font-semibold text-gray-800">
                            {{ $item['jumlah_paket'] }}
                        </p>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs text-gray-500">Nominal alokasi</p>
                        <p class="mt-1 font-semibold text-gray-800">
                            Rp{{ number_format($item['nominal_alokasi'], 0, ',', '.') }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs text-gray-500">Total paket dibuat</p>
                        <p class="mt-1 font-semibold text-gray-800">
                            Rp{{ number_format($item['total_paket'], 0, ',', '.') }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-gray-50 p-3">
                        <p class="text-xs text-gray-500">Sisa anggaran</p>
                        <p class="mt-1 font-semibold text-gray-800">
                            Rp{{ number_format($item['sisa_anggaran'], 0, ',', '.') }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="p-5">
                @if ($item['sisa_anggaran'] > 0)
                    <h4 class="mb-4 font-semibold text-gray-800">
                        Buat Paket Baru
                    </h4>

                    <form
                        action="{{ route('ppbj.paket.store', $item['id']) }}"
                        method="POST"
                        class="space-y-4"
                    >
                        @csrf

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Jenis Pengadaan
                                </label>

                                <select
                                    name="jenis_pengadaan"
                                    required
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2"
                                >
                                    <option value="">Pilih jenis pengadaan</option>
                                    @foreach ($opsiJenis as $jenis)
                                        <option
                                            value="{{ $jenis }}"
                                            @selected(old('jenis_pengadaan') === $jenis)
                                        >
                                            {{ $jenis }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Metode Pengadaan
                                </label>

                                <select
                                    name="metode_pengadaan"
                                    required
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2"
                                >
                                    <option value="">Pilih metode pengadaan</option>
                                    @foreach ($opsiMetode as $metode)
                                        <option
                                            value="{{ $metode }}"
                                            @selected(old('metode_pengadaan') === $metode)
                                        >
                                            {{ $metode }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Nominal Anggaran Paket
                                </label>

                                <input
                                    type="number"
                                    name="nominal_anggaran"
                                    min="0.01"
                                    max="{{ $item['sisa_anggaran'] }}"
                                    step="0.01"
                                    value="{{ old('nominal_anggaran') }}"
                                    placeholder="Contoh: 25000000"
                                    required
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2"
                                >
                                <p class="mt-1 text-xs text-gray-500">
                                    Maksimal sesuai sisa anggaran alokasi.
                                </p>
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    PPK yang Ditugaskan
                                </label>

                                <select
                                    name="id_user_ppk"
                                    required
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2"
                                >
                                    <option value="">Pilih PPK</option>

                                    @foreach ($daftarPpk as $ppk)
                                        <option
                                            value="{{ $ppk->Id_user }}"
                                            @selected((string) old('id_user_ppk') === (string) $ppk->Id_user)
                                        >
                                            {{ $ppk->Nama_lengkap }}
                                        </option>
                                    @endforeach
                                </select>

                                @if ($daftarPpk->isEmpty())
                                    <p class="mt-1 text-xs text-red-600">
                                        Belum ada akun dengan role PPK.
                                    </p>
                                @endif
                            </div>

                        </div>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                @disabled($daftarPpk->isEmpty())
                                class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                Buat Paket Pengadaan
                            </button>
                        </div>
                    </form>
                @else
                    <p class="text-sm font-medium text-green-700">
                        Seluruh anggaran alokasi sudah digunakan.
                    </p>
                @endif
            </div>
        </div>
    @empty
        <div class="rounded-xl border border-gray-200 bg-white p-8 text-center">
            <p class="font-medium text-gray-700">
                Belum ada alokasi MAK yang memenuhi persyaratan.
            </p>
            <p class="mt-2 text-sm text-gray-500">
                Alokasi akan muncul setelah MAK dipilih dan seluruh persetujuan yang diwajibkan terpenuhi.
            </p>
        </div>
    @endforelse

</div>
@endsection
