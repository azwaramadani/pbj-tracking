<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_user_keuangan')->nullable()->change();
            $table->date('Tanggal_bayar')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_user_keuangan')->nullable(false)->change();
            $table->date('Tanggal_bayar')->nullable(false)->change();
        });
    }
};