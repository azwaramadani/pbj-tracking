
@extends('layouts.ppbj')

@section('judul_halaman', 'Unggah Kontrak & SPK')
@section('menu_aktif', 'kontrak')
@section('url_kembali', route('ppbj.kontrak.show', $kontrak['id']))
@section('breadcrumb_ekstra', 'Unggah / Edit Kontrak & SPK')

@section('konten')

@php
    $kelasIsian = 'h-[44px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[13px] text-gray-900 outline-none transition focus:border-tosca-600 focus:ring-2 focus:ring-tosca-600/20';
    $ikonChevron = 'M5.25 7.5h9.5L10 13.25 5.25 7.5z';
@endphp

<form method="POST"
      action="{{ route('ppbj.kontrak.store', $kontrak['id']) }}"
      enctype="multipart/form-data">
    @csrf

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
        <x-ppbj.kartu-pengadaan
            :data="$kontrak"
            label-tombol="Lihat Pengadaan"
            :url="route('ppbj.pengadaan.show', $kontrak['pengadaan_id'])"
        />

        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6">Dokumen Resmi *</h2>

            <div class="mt-4">
                <x-ppbj.zona-unggah
                    name="dokumen_resmi"
                    judul="Unggah Bundel Surat Kontrak / SPK / Surat Pesanan"
                    :wajib="empty($form['dokumen_lama'])"
                />
            </div>

            @if ($form['dokumen_lama'])
                <p class="mt-3 text-[12px] text-gray-500">
                    Dokumen saat ini: {{ $form['dokumen_lama'] }}.
                    Kosongkan unggahan jika tidak ingin menggantinya.
                </p>
            @endif

            @error('dokumen_resmi')
                <p class="mt-2 text-[12px] text-red-600">{{ $message }}</p>
            @enderror
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
        <h2 class="text-[16px] font-bold leading-6">Data Dokumen</h2>

        <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2">

            <div>
                <label for="nomor_dokumen" class="mb-2 block text-[12px] font-medium text-gray-800">
                    Nomor Dokumen *
                </label>
                <input
                    id="nomor_dokumen"
                    name="nomor_dokumen"
                    type="text"
                    maxlength="100"
                    required
                    value="{{ $form['nomor_dokumen'] }}"
                    class="{{ $kelasIsian }}"
                >
                @error('nomor_dokumen')
                    <p class="mt-1 text-[12px] text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="jenis_dokumen" class="mb-2 block text-[12px] font-medium text-gray-800">
                    Jenis Dokumen *
                </label>
                <div class="relative">
                    <select
                        id="jenis_dokumen"
                        name="jenis_dokumen"
                        required
                        class="{{ $kelasIsian }} appearance-none pr-9"
                    >
                        <option value="">Pilih jenis dokumen</option>
                        @foreach (['Surat Kontrak', 'SPK', 'Surat Pesanan'] as $opsi)
                            <option value="{{ $opsi }}" @selected($form['jenis_dokumen'] === $opsi)>
                                {{ $opsi }}
                            </option>
                        @endforeach
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-500"
                         fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path d="{{ $ikonChevron }}"/>
                    </svg>
                </div>
                @error('jenis_dokumen')
                    <p class="mt-1 text-[12px] text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="mb-2 block text-[12px] font-medium text-gray-800">
                    Nomor Pengadaan
                </label>
                <input
                    type="text"
                    readonly
                    value="{{ $kontrak['kode'] }}"
                    class="{{ $kelasIsian }} bg-gray-50"
                >
            </div>

            <div>
                <label class="mb-2 block text-[12px] font-medium text-gray-800">
                    Nilai Pengadaan
                </label>
                <input
                    type="text"
                    readonly
                    value="{{ $kontrak['nilai'] }}"
                    class="{{ $kelasIsian }} bg-gray-50"
                >
            </div>

            @foreach ([
                'tanggal_terbit' => 'Tanggal Terbit *',
                'tanggal_mulai' => 'Tanggal Mulai *',
                'target_pengiriman' => 'Target Pengiriman *',
                'tanggal_pengingat' => 'Tanggal Pengingat *',
            ] as $nama => $label)
                <div>
                    <label for="{{ $nama }}" class="mb-2 block text-[12px] font-medium text-gray-800">
                        {{ $label }}
                    </label>
                    <input
                        id="{{ $nama }}"
                        name="{{ $nama }}"
                        type="date"
                        required
                        value="{{ $form[$nama] }}"
                        class="{{ $kelasIsian }}"
                    >
                    @error($nama)
                        <p class="mt-1 text-[12px] text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

        </div>

        <p class="mt-4 text-[12px] text-gray-500">
            Tanggal pengingat tidak boleh melewati target pengiriman.
            Status pengadaan dikelola melalui proses pengadaan, bukan dari form ini.
        </p>
    </section>

    <div class="mt-4 flex justify-end gap-3">
        <a
            href="{{ route('ppbj.kontrak.show', $kontrak['id']) }}"
            class="flex h-10 items-center rounded-lg border border-gray-200 bg-white px-6 text-[13px] font-semibold text-gray-800 transition hover:bg-gray-50"
        >
            Batal
        </a>

        <button
            type="submit"
            class="h-10 rounded-lg bg-tosca-900 px-6 text-[13px] font-semibold text-white transition hover:bg-tosca-800"
        >
            Simpan Dokumen
        </button>
    </div>
</form>

@endsection
