    @extends('layouts.'.$prefixRute)

    @section('judul_halaman', 'Detail Permohonan')
    @section('menu_aktif', 'permohonan-mak')
    @section('url_kembali', route($prefixRute.'.mak.index'))

    @section('konten')

    {{--
        Detail Permohonan MAK (Wadir 2) - satu view untuk dua tampilan, ditentukan oleh $permohonan['status']:
        'tinjau'  : Wadir 2 masih harus bertindak (Terbitkan Memo + isi Form Alokasi Anggaran)
        'selesai' : memo sudah terbit (unduh memo, Form Alokasi Anggaran terisi hanya-baca, kartu status PPK)
        Variabel dari Wadir2\MakController@show:
        $permohonan : id, status, nomor_surat, unit_pengaju, judul, tujuan, total_anggaran, lampiran[], pengaju{nama,nip,inisial},
                        anggaran{mata_anggaran,jumlah_alokasi}, memo{nama,ukuran}|null, ppk{judul,subjudul,status,penanggung_jawab,waktu}
                        - lihat App\Support\Wadir2\DataMak
    --}}


    <!-- ===================== BARIS UTAMA: INFORMASI & LAMPIRAN (kiri) + AKSI & ANGGARAN (kanan) ===================== -->
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_386px]">

        <!-- ---------- KOLOM KIRI (sama untuk kedua status) ---------- -->
        <div class="space-y-6">

            <!-- Kartu Informasi Pengadaan: judul kartu, garis pemisah, lalu pasangan label-isi -->
            <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-[23px] pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                <h2 class="border-b border-gray-200 pb-[18px] text-[16px] font-bold leading-6 text-brand-800">Informasi Pengadaan</h2>

                <dl class="mt-[18px] grid grid-cols-1 gap-x-6 gap-y-[18px] md:grid-cols-[323px_1fr]">
                    <div>
                        <dt class="text-[12px] font-medium uppercase leading-4 text-gray-500">Nomor Surat Pernyataan</dt>
                        <dd class="mt-[3px] text-[14px] leading-5 text-gray-900">{{ $permohonan['nomor_surat'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-[12px] font-medium uppercase leading-4 text-gray-500">Unit Pengaju</dt>
                        <dd class="mt-[3px] text-[14px] font-medium leading-5 text-gray-900">{{ $permohonan['unit_pengaju'] }}</dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-[12px] font-medium uppercase leading-4 text-gray-500">Judul Pengajuan</dt>
                        <dd class="mt-[3px] text-[14px] leading-5 text-gray-900">{{ $permohonan['judul'] }}</dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-[12px] font-medium uppercase leading-4 text-gray-500">Tujuan Pengadaan</dt>
                        <dd class="mt-[3px] text-[14px] leading-[22px] text-gray-900">{{ $permohonan['tujuan'] }}</dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-[12px] font-medium uppercase leading-4 text-gray-500">Total Estimasi Anggaran</dt>
                        <!-- TODO Backend: format angka rupiah dari kolom nilai anggaran -->
                        <dd class="mt-[3px] text-[20px] font-bold leading-7 text-tosca-400">{{ $permohonan['total_anggaran'] }}</dd>
                    </div>
                </dl>
            </section>

            <!-- Kartu Lampiran Dokumen Pendukung: satu baris per berkas dengan tombol Unduh -->
            <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                <h2 class="text-[16px] font-bold leading-6 text-brand-800">Lampiran Dokumen Pendukung</h2>

                <ul class="mt-[17px] space-y-[11px]">
                    <!-- MULAI LOOP: Berkas lampiran permohonan dari database (satu iterasi = satu berkas) -->
                    @foreach ($permohonan['lampiran'] as $berkas)
                        <li class="flex h-[58px] items-center gap-3 rounded-lg border border-gray-200 bg-[#f8fafc] pl-[11px] pr-[11px]">
                            <!-- Ikon berkas dalam kotak merah muda -->
                            <span class="flex h-[36px] w-[36px] shrink-0 items-center justify-center rounded-lg bg-[#fde2e2] text-[#e5484d]">
                                <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[13px] font-bold leading-4">{{ $berkas['nama'] }}</p>
                                <p class="text-[11px] leading-4 text-gray-500">{{ $berkas['ukuran'] }}</p>
                            </div>
                            <!-- TODO Backend: arahkan tautan unduh ke route download berkas (mis. Storage::download) -->
                            <a href="#" download class="flex h-[26px] items-center gap-1.5 rounded-md border border-gray-200 bg-white px-[11px] text-[12px] font-semibold text-gray-900 transition hover:bg-gray-50">
                                <svg class="h-[13px] w-[13px]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                Unduh
                            </a>
                        </li>
                    @endforeach
                    <!-- AKHIR LOOP: Berkas lampiran -->
                </ul>
            </section>
        </div>

        
    <!-- ---------- KOLOM KANAN ---------- -->
    <div class="space-y-6">

        <!-- Identitas Pengaju -->
        <section class="rounded-2xl border border-gray-100 bg-white px-6 pb-6 pt-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="border-b border-gray-200 pb-[14px] text-[16px] font-bold leading-6 text-brand-800">
                Identitas Pengaju
            </h2>

            <div class="mt-4 flex items-center gap-[14px]">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#cce9e4] text-[14px] font-bold text-brand-800">
                    {{ $permohonan['pengaju']['inisial'] }}
                </span>

                <div class="min-w-0">
                    <p class="text-[14px] font-bold leading-5">
                        {{ $permohonan['pengaju']['nama'] }}
                    </p>
                    <p class="text-[12px] leading-4 text-gray-500">
                        NIP. {{ $permohonan['pengaju']['nip'] }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Alokasi MAK: hanya untuk dilihat -->
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="border-b border-gray-200 pb-[14px] text-[16px] font-bold leading-6 text-brand-800">
                Rincian Alokasi Anggaran (MAK)
            </h2>

            <div class="mt-4 space-y-3">
                @forelse ($permohonan['anggaran']['daftar'] as $mak)
                    <div class="rounded-lg border border-gray-200 bg-[#f8fafc] p-3">
                        <p class="text-[12px] font-semibold text-gray-500">
                            {{ $mak['kode'] }}
                        </p>

                        <p class="mt-1 text-[13px] font-medium text-gray-900">
                            {{ $mak['nama'] }}
                        </p>

                        <p class="mt-2 text-[14px] font-bold text-tosca-700">
                            Rp {{ $mak['nominal_format'] }}
                        </p>
                    </div>
                @empty
                    <p class="text-[13px] text-gray-500">
                        Belum ada rincian alokasi MAK.
                    </p>
                @endforelse
            </div>

            <div class="mt-4 border-t border-gray-200 pt-4">
                <p class="text-[12px] font-semibold text-gray-500">
                    Total Alokasi
                </p>
                <p class="mt-1 text-[18px] font-bold text-tosca-700">
                    Rp {{ $permohonan['anggaran']['jumlah_alokasi'] }}
                </p>
            </div>
        </section>

        

        <!-- Memo Wadir 2 -->
        <section class="rounded-2xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
            <h2 class="text-[16px] font-bold leading-6 text-brand-800">
                Memo Wadir 2
            </h2>

            @if ($permohonan['memo'])
                <div class="mt-4 rounded-lg border border-gray-200 bg-[#f8fafc] p-3">
                    <p class="break-all text-[13px] font-semibold">
                        {{ $permohonan['memo']['nama'] }}
                    </p>
                    <p class="mt-1 text-[11px] text-gray-500">
                        {{ $permohonan['memo']['ukuran'] }}
                    </p>
                </div>
            @else
                <p class="mt-4 text-[13px] text-gray-500">
                    Memo Wadir 2 belum diunggah.
                </p>
            @endif

            {{-- Upload khusus Wadir 2 --}}
            @if (
    $prefixRute === 'wadir2' &&
    strtolower($permohonan['wadir']['status'] ?? '') === 'menunggu'
)
                <div class="mt-4">
                    <button
                        type="button"
                        data-buka-modal="modal-memo"
                        class="w-full rounded-lg bg-tosca-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-tosca-800"
                    >
                        {{ $permohonan['memo'] ? 'Ganti Memo Wadir 2' : 'Upload Memo Wadir 2' }}
                    </button>
                </div>
            @endif

            <div class="mt-4">
                <x-unit.kartu-persetujuan
                    :judul="$permohonan['wadir']['judul']"
                    :subjudul="$permohonan['wadir']['subjudul']"
                    :status="$permohonan['wadir']['status']"
                    :penanggung-jawab="$permohonan['wadir']['penanggung_jawab']"
                    :waktu="$permohonan['wadir']['waktu']"
                    kelas-kolom="grid-cols-[133px_1fr]" />
            </div>

            {{-- Keputusan khusus Wadir 2 --}}
            @if (
                $prefixRute === 'wadir2' &&
                $permohonan['memo'] &&
                strtolower($permohonan['wadir']['status'] ?? '') === 'menunggu'
            )
                <form
                    action="{{ route('wadir2.mak.memo.keputusan', $permohonan['id']) }}"
                    method="POST"
                    class="mt-5 border-t border-gray-200 pt-5"
                >
                    @csrf

                    <h3 class="text-sm font-bold text-gray-800">
                        Keputusan Memo Wadir 2
                    </h3>

                    <div class="mt-4">
                        <label for="keputusan_wadir" class="mb-2 block text-sm font-medium text-gray-700">
                            Pilih Keputusan
                        </label>

                        <select
                            name="keputusan"
                            id="keputusan_wadir"
                            required
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm"
                        >
                            <option value="">-- Pilih Keputusan --</option>
                            <option value="setuju">Setujui Memo</option>
                            <option value="revisi">Minta Revisi</option>
                            <option value="tolak">Tolak Pengajuan</option>
                        </select>
                    </div>

                    <div class="mt-4">
                        <label for="catatan_wadir" class="mb-2 block text-sm font-medium text-gray-700">
                            Catatan Keputusan
                        </label>

                        <textarea
                            name="catatan"
                            id="catatan_wadir"
                            rows="3"
                            maxlength="2000"
                            placeholder="Masukkan catatan jika diperlukan..."
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm"
                        ></textarea>
                    </div>

                    <button
                        type="submit"
                        onclick="return confirm('Simpan keputusan Memo Wadir 2?')"
                        class="mt-4 w-full rounded-lg bg-tosca-900 px-4 py-3 text-sm font-semibold text-white hover:bg-tosca-800"
                    >
                        Simpan Keputusan
                    </button>
                </form>
            @endif
        </section>

        {{-- Upload memo hanya untuk PPK yang belum memberikan keputusan --}}
@if (
    $prefixRute === 'ppk' &&
    strtolower($permohonan['ppk']['status'] ?? '') === 'menunggu'
)
    <form
        action="{{ route('ppk.mak.memo.store', $permohonan['id']) }}"
        method="POST"
        enctype="multipart/form-data"
        class="mt-4 border-t border-gray-200 pt-4"
    >
        @csrf

        <label for="memo_ppk" class="block text-sm font-semibold text-gray-700">
            {{ $permohonan['memo_ppk'] ? 'Ganti Memo PPK' : 'Upload Memo PPK' }}
        </label>

        <input
            type="file"
            name="memo_persetujuan"
            id="memo_ppk"
            accept=".pdf,.xlsx,.jpg,.jpeg"
            required
            class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm"
        >

        <p class="mt-1 text-xs text-gray-500">
            Format PDF, XLSX, JPG, JPEG. Maksimal 10 MB.
        </p>

        <button
            type="submit"
            class="mt-3 w-full rounded-lg bg-tosca-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-tosca-800"
        >
            {{ $permohonan['memo_ppk'] ? 'Simpan Memo PPK' : 'Upload Memo PPK' }}
        </button>
    </form>
@endif

            {{-- Khusus akun PPK --}}
            @if (
            $prefixRute === 'ppk' &&
            strtolower($permohonan['ppk']['status'] ?? '') === 'menunggu'
            )

                <form
                    action="{{ route('ppk.mak.memo.store', $permohonan['id']) }}"
                    method="POST"
                    enctype="multipart/form-data"
                    class="mt-4 border-t border-gray-200 pt-4"
                >
                    @csrf

                    <label for="memo_ppk" class="block text-sm font-semibold text-gray-700">
                        {{ $permohonan['memo_ppk'] ? 'Ganti Memo PPK' : 'Upload Memo PPK' }}
                    </label>

                    <input
                        type="file"
                        name="memo_persetujuan"
                        id="memo_ppk"
                        accept=".pdf,.xlsx,.jpg,.jpeg"
                        required
                        class="mt-2 block w-full rounded-lg border border-gray-300 p-2 text-sm"
                    >

                    <p class="mt-1 text-xs text-gray-500">
                        Format PDF, XLSX, JPG, JPEG. Maksimal 10 MB.
                    </p>

                    <button
                        type="submit"
                        class="mt-3 w-full rounded-lg bg-tosca-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-tosca-800"
                    >
                        {{ $permohonan['memo_ppk'] ? 'Simpan Memo PPK' : 'Upload Memo PPK' }}
                    </button>
                </form>

                @if (
                    $permohonan['memo_ppk'] &&
                    strtolower($permohonan['ppk']['status'] ?? '') === 'menunggu'
                )
                    <form
                        action="{{ route('ppk.mak.memo.keputusan', $permohonan['id']) }}"
                        method="POST"
                        class="mt-5 border-t border-gray-200 pt-5"
                    >
                        @csrf

                        <h3 class="text-sm font-bold text-gray-800">
                            Keputusan Memo PPK
                        </h3>

                        <div class="mt-4">
                            <label for="keputusan_ppk" class="mb-2 block text-sm font-medium text-gray-700">
                                Pilih Keputusan
                            </label>

                            <select
                                name="keputusan"
                                id="keputusan_ppk"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm"
                            >
                                <option value="">-- Pilih Keputusan --</option>
                                <option value="setuju">Setujui Memo</option>
                                <option value="revisi">Minta Revisi</option>
                                <option value="tolak">Tolak Pengajuan</option>
                            </select>
                        </div>

                        <div class="mt-4">
                            <label for="catatan_ppk" class="mb-2 block text-sm font-medium text-gray-700">
                                Catatan Keputusan
                            </label>

                            <textarea
                                name="catatan"
                                id="catatan_ppk"
                                rows="3"
                                maxlength="2000"
                                placeholder="Masukkan catatan jika diperlukan..."
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm"
                            ></textarea>
                        </div>

                        <button
                            type="submit"
                            onclick="return confirm('Simpan keputusan Memo PPK?')"
                            class="mt-4 w-full rounded-lg bg-tosca-900 px-4 py-3 text-sm font-semibold text-white hover:bg-tosca-800"
                        >
                            Simpan Keputusan
                        </button>
                    </form>
                @endif
            @endif
        </section>


    </div>
</div>

@if ($prefixRute === 'wadir2')
    <x-wadir2.modal-memo
        :action="route('wadir2.mak.memo.store', $permohonan['id'])"
    />
@endif

@endsection

