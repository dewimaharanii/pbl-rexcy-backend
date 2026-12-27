<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('pembayaran')
            ->where('status_pembayaran', 'Dibayar')
            ->update([
                'status_pembayaran' => 'Dikonfirmasi',
                'metode_pembayaran' => DB::raw("COALESCE(metode_pembayaran, 'midtrans')"),
                'order_id'          => DB::raw('COALESCE(order_id, id_transaksi)'),
                'dibayar_pada'      => DB::raw('COALESCE(dibayar_pada, tanggal_bayar)'),
            ]);
    }

    public function down(): void
    {
        DB::table('pembayaran')
            ->where('status_pembayaran', 'Dikonfirmasi')
            ->where('metode_pembayaran', 'midtrans')
            ->update([
                'status_pembayaran' => 'Dibayar',
                'dibayar_pada'      => null,
            ]);
    }
};
