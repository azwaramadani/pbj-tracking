<?php

use App\Http\Controllers\Wadir2\DashboardController;
use App\Http\Controllers\Wadir2\NotifikasiController;
use App\Http\Controllers\Wadir2\PembayaranController;
use App\Http\Controllers\Wadir2\PermohonanController;
use App\Http\Controllers\Wadir2\ProfilController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Wadir2\MakController;
use App\Http\Controllers\Wadir2\MemoController;

/*
 * Rute role Wadir 2.
 * Semua URL diawali /wadir2 dan semua nama route diawali "wadir2." (contoh: wadir2.dashboard),
 * sehingga tidak bentrok dengan role lain. Nanti tambahkan middleware role di group ini.
 */
Route::prefix('wadir2')
    ->name('wadir2.')
    ->middleware(['auth', 'role:Wadir 2'])
    ->group(function () {

    // Dashboard utama Wadir 2 (sama seperti Dashboard User Unit + kolom Unit Pengaju)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dashboard Permohonan MAK Wadir 2
    Route::get('/permohonan-mak', [MakController::class, 'index'])
    ->name('mak.index');

    // Detail Permohonan MAK Wadir 2
    Route::get('/permohonan-mak/{id}', [MakController::class, 'show'])
    ->whereNumber('id')
    ->name('mak.show');

    // Upload Memo Persetujuan Wadir 2
    Route::post('/permohonan-mak/{id}/memo', [MemoController::class, 'store'])
    ->whereNumber('id')
    ->name('mak.memo.store');

    Route::post('/permohonan-mak/{id}/memo/keputusan', [MemoController::class, 'keputusan'])
    ->whereNumber('id')
    ->name('mak.memo.keputusan');

    // Detail Permohonan (dibuka dari tombol "Detail" di Dashboard) lengkap dengan modal Konfirmasi Persetujuan
    Route::get('/permohonan/{id}', [PermohonanController::class, 'show'])->whereNumber('id')->name('permohonan.show');
    Route::post('/permohonan/{id}/keputusan', [PermohonanController::class, 'keputusan'])
    ->whereNumber('id')
    ->name('permohonan.keputusan');

    // Tab "Pembayaran": kartu ringkasan paket pembayaran + Daftar Permohonan dengan jenis dan nilai pengadaan
    Route::get('/pembayaran', [PembayaranController::class, 'index'])->name('pembayaran.index');

    // Persetujuan Paket Pembayaran (dibuka dari tombol "Detail" di tab Pembayaran)
    Route::get('/pembayaran/{id}', [PembayaranController::class, 'show'])->whereNumber('id')->name('pembayaran.show');

    Route::post('/pembayaran/{id}/keputusan', [PembayaranController::class, 'keputusan'])
    ->whereNumber('id')
    ->name('pembayaran.keputusan');

    // Notifikasi (komponen x-notifikasi-panel dipakai bersama role lain) + aksi tandai dibaca
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/dibaca-semua', [NotifikasiController::class, 'tandaiSemuaDibaca'])->name('notifikasi.dibaca-semua');
    Route::post('/notifikasi/{id}/dibaca', [NotifikasiController::class, 'tandaiDibaca'])->whereNumber('id')->name('notifikasi.dibaca');

    // Profil (komponen x-profil-panel dan x-profil-modal dipakai bersama role lain)
    Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
});
