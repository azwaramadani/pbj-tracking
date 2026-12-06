{{--
    Formulir Usulan Pengadaan Unit - dipakai bersama oleh halaman Buat Permohonan dan Revisi Pengajuan.

    Variabel (opsional):
      $permohonan : data permohonan yang sudah ada. Bila diisi (mode revisi), kolom otomatis terisi nilai lama;
                    bila kosong (mode buat baru), kolom tampil kosong dengan teks contoh.
--}}

@php
    /* Kelas Tailwind bersama untuk semua kolom isian agar tampilannya seragam */
    $kelasInput = 'h-[41px] w-full rounded-lg border border-gray-200 bg-white px-3 text-[14px] text-gray-900 placeholder-gray-500 outline-none transition focus:border-tosca-400 focus:ring-2 focus:ring-tosca-400/20';
    $kelasLabel = 'mb-1.5 block text-[14px] font-semibold text-gray-900';
    $data = $permohonan ?? [];
    $nilaiAnggaranAwal = preg_replace(
    '/\D+/',
    '',
    (string) old('nilai_anggaran', $data['nilai_anggaran'] ?? '')
);
@endphp

<!-- ===================== KARTU FORMULIR USULAN PENGADAAN UNIT ===================== -->
<section class="rounded-2xl border border-gray-100 bg-white p-[31px] shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
    <h2 class="mb-5 text-[18px] font-bold leading-6">Formulir Usulan Pengadaan Unit</h2>

    {{--
        TODO Backend: isi action dengan route penyimpanan (mis. route permohonan.store / permohonan.update).
        Untuk revisi, tambahkan @method('PUT') di dalam form. enctype multipart/form-data wajib karena ada unggah berkas.
        Tombol "Simpan Draf" dan "Kirim Permohonan" membawa name="aksi" (nilai: draf / kirim) agar backend tahu tombol mana yang ditekan.
    --}}
    <form
    id="form-permohonan"
    method="POST"
    action="{{ isset($data['id'])
        ? route('unit.permohonan.update', $data['id'])
        : route('unit.permohonan.store') }}"
    enctype="multipart/form-data"
    class="space-y-[18px]"
>
    @csrf

    @if (isset($data['id']))
        @method('PUT')
    @endif

        <!-- Baris 1: dua kolom sejajar (Nomor Surat dan Judul Pengadaan) -->
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

            <!-- Grup isian: Nomor Surat Resmi Unit -->
            <div>
                <label for="nomor_surat" class="{{ $kelasLabel }}">Nomor Surat Resmi Unit *</label>
                <input id="nomor_surat" name="nomor_surat" type="text" required value="{{ old('nomor_surat', $data['no_surat'] ?? '') }}"
                       placeholder="Contoh: 021/UN1.FT/PBJ/2026" class="{{ $kelasInput }}">
            </div>

            <!-- Grup isian: Judul Pengadaan / Perihal -->
            <div>
                <label for="judul_pengadaan" class="{{ $kelasLabel }}">Judul Pengadaan / Perihal *</label>
                <input id="judul_pengadaan" name="judul_pengadaan" type="text" required value="{{ old('judul_pengadaan', $data['judul'] ?? '') }}"
                       placeholder="Masukkan perihal pengadaan barang / jasa" class="{{ $kelasInput }}">
            </div>
        </div>

        <!-- Baris 2: dua kolom sejajar (Asal Unit Pengusul dan Nilai Anggaran) -->
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

            <!-- Grup isian: pilihan unit pengusul. TODO Backend: isi pilihan dari tabel unit -->
            <div>
                <label for="asal_unit" class="{{ $kelasLabel }}">Asal Unit Pengusul *</label>
                <div class="relative">
                    <select id="asal_unit" name="asal_unit" required class="{{ $kelasInput }} appearance-none pr-10">
                        <option value="FT-02" selected>Fakultas Teknik - Perencanaan &amp; IT (FT-02)</option>
                    </select>
                    <!-- Ikon panah bawah untuk dropdown -->
                    <svg class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-900" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </div>
            </div>

            <!-- Grup isian: Nilai Anggaran (tidak wajib). TODO Backend: bersihkan format rupiah sebelum disimpan sebagai angka -->
            
{{-- Grup isian: Nilai Anggaran --}}
<div>
    <label for="nilai_anggaran_display" class="{{ $kelasLabel }}">
        Nilai Anggaran
    </label>

    <div class="flex h-[41px] w-full overflow-hidden rounded-lg border border-gray-200 bg-white transition focus-within:border-tosca-400 focus-within:ring-2 focus-within:ring-tosca-400/20">

        <span class="flex items-center border-r border-gray-200 bg-gray-50 px-3 text-sm font-medium text-gray-600">
            Rp
        </span>

        {{-- Input yang dilihat dan diketik pengguna --}}
        <input
            id="nilai_anggaran_display"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            value="{{ $nilaiAnggaranAwal !== '' ? number_format((int) $nilaiAnggaranAwal, 0, ',', '.') : '' }}"
            placeholder="Contoh: 200.000.000"
            class="h-full w-full border-0 bg-transparent px-3 text-[14px] text-gray-900 outline-none"
        >

        {{-- Nilai asli yang dikirim ke backend --}}
        <input
            type="hidden"
            id="nilai_anggaran"
            name="nilai_anggaran"
            value="{{ $nilaiAnggaranAwal }}"
        >
    </div>

    @error('nilai_anggaran')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>


        <!-- Baris 3: tujuan dan alasan kebutuhan (area teks, lebar penuh) -->
        <div>
            <label for="alasan_kebutuhan" class="{{ $kelasLabel }}">Tujuan &amp; Alasan Kebutuhan Pengadaan *</label>
            <textarea id="alasan_kebutuhan" name="alasan_kebutuhan" rows="4" required placeholder="Jelaskan urgensi, deskripsi singkat, dan perkiraan manfaat dari pengadaan ini..."
                      class="{{ $kelasInput }} h-[99px] resize-y py-2.5">{{ old('alasan_kebutuhan', $data['deskripsi'] ?? '') }}</textarea>
        </div>

        


{{-- Baris 4: unggah satu dokumen Surat Permohonan --}}
@php
    $dokumenSurat = $data['dokumen']['surat_permohonan'] ?? null;
@endphp

<div class="space-y-3">
    <div>
        <label for="surat_permohonan" class="{{ $kelasLabel }}">
            Surat Permohonan *
        </label>
        <p class="mt-1 text-xs text-gray-500">
            Unggah satu file Surat Permohonan yang sudah memuat
            rincian kebutuhan, spesifikasi barang, dan rencana anggaran biaya.
            Format PDF, maksimal 10 MB.
        </p>
    </div>

    <label
        id="zona-surat-permohonan"
        for="surat_permohonan"
        class="flex min-h-[120px] cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-gray-300 bg-gray-50 p-5 text-center transition hover:border-blue-400 hover:bg-blue-50"
    >
        <svg
            class="mb-2 h-8 w-8 text-gray-400"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
        >
            <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="1.5"
                d="M12 16V4m0 0L8 8m4-4 4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"
            />
        </svg>

        <span class="text-sm font-medium text-gray-700">
            Klik atau tarik file PDF ke sini
        </span>

        <span
            id="nama-surat-permohonan"
            class="mt-1 text-xs text-gray-500"
        >
            Belum ada file baru dipilih
        </span>

        <input
            id="surat_permohonan"
            name="surat_permohonan"
            type="file"
            accept=".pdf,application/pdf"
            class="sr-only"
        >
    </label>

    @if ($dokumenSurat)
        <p class="text-xs text-green-700">
            <span class="font-semibold">Dokumen tersimpan:</span>
            {{ basename($dokumenSurat->File_path) }}
        </p>
    @else
        <p class="text-xs text-gray-400">
            Belum ada Surat Permohonan tersimpan.
        </p>
    @endif

    @error('surat_permohonan')
        <p class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>




        <!-- Baris tombol aksi di kanan bawah: Simpan Draf (outline) dan Kirim Permohonan (tosca gelap) -->
        <div class="flex justify-end gap-3 !pt-[14px]">
            <button type="submit" name="aksi" value="draf"
                    class="h-[41px] rounded-lg border border-gray-200 bg-white px-6 text-[14px] font-semibold text-gray-500 transition hover:bg-gray-50">Simpan Draf</button>
            <button type="submit" name="aksi" value="kirim"
                    class="h-[41px] rounded-lg bg-tosca-900 px-6 text-[14px] font-semibold text-white transition hover:bg-tosca-800">Kirim Permohonan</button>
        </div>
    </form>
</section>


@push('skrip')
<script>

const zonaSurat = document.getElementById('zona-surat-permohonan');
const inputSurat = document.getElementById('surat_permohonan');
const namaSurat = document.getElementById('nama-surat-permohonan');

if (zonaSurat && inputSurat && namaSurat) {
    const tampilkanNamaSurat = () => {
        namaSurat.textContent = inputSurat.files.length
            ? inputSurat.files[0].name
            : 'Belum ada file baru dipilih';
    };

    inputSurat.addEventListener('change', tampilkanNamaSurat);

    ['dragenter', 'dragover'].forEach(eventName => {
        zonaSurat.addEventListener(eventName, event => {
            event.preventDefault();
            zonaSurat.classList.add('border-blue-500', 'bg-blue-50');
        });
    });

    ['dragleave', 'drop'].forEach(eventName => {
        zonaSurat.addEventListener(eventName, event => {
            event.preventDefault();
            zonaSurat.classList.remove('border-blue-500', 'bg-blue-50');
        });
    });

    zonaSurat.addEventListener('drop', event => {
        const files = event.dataTransfer.files;

        if (files.length > 0) {
            inputSurat.files = files;
            tampilkanNamaSurat();
        }
    });
}

    // Format otomatis nominal Rupiah.
const inputNominal = document.getElementById('nilai_anggaran_display');
const nominalAsli = document.getElementById('nilai_anggaran');
const formPermohonan = document.getElementById('form-permohonan');

if (inputNominal && nominalAsli) {

    const formatRupiah = (angka) => {
        const angkaBersih = angka.replace(/\D/g, '');

        return angkaBersih.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };

    inputNominal.addEventListener('input', function () {

        const angkaBersih = this.value.replace(/\D/g, '');

        this.value = formatRupiah(angkaBersih);

        // Hidden input menyimpan angka tanpa titik.
        nominalAsli.value = angkaBersih;
    });

    // Sinkronisasi ketika form dikirim.
    if (formPermohonan) {
        formPermohonan.addEventListener('submit', function () {
            nominalAsli.value = inputNominal.value.replace(/\D/g, '');
        });
    }
}
</script>
@endpush

