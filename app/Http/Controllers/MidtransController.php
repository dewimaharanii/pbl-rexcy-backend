<?php

namespace App\Http\Controllers;

use App\Models\Permintaan;
use App\Models\Transaksi;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MidtransController extends Controller
{
    public function cekStatus(Request $request, string $id)
    {
        $user = $request->user();

        if (str_starts_with($id, 'TRX')) {
            $pesanan = Transaksi::where('Id_Transaksi', $id)->first();
            $grossAmount = $pesanan ? (int) $pesanan->Total_Harga : 0;
        } elseif (str_starts_with($id, 'PMT')) {
            $pesanan = Permintaan::with('produk')->where('Id_Permintaan', $id)->first();
            $grossAmount = $pesanan
                ? (int) ($pesanan->Jumlah_Diminta * ($pesanan->produk->Harga_Produksi ?? 0))
                : 0;
        } else {
            return response()->json(['success' => false, 'message' => 'Jenis pesanan tidak dikenali'], 404);
        }

        if (!$pesanan || (string) $pesanan->Id_Mitra !== (string) $user->Id_Mitra) {
            return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
        }

        try {
            $status = MidtransService::cekStatus($id);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengecek status Midtrans: ' . $e->getMessage(),
            ], 502);
        }

        if ($status['paid']) {
            $pesanan->Status = 'Dibayar';
            $pesanan->save();

            DB::table('pembayaran')
                ->where('id_transaksi', $id)
                ->update([
                    'status_pembayaran' => 'Dikonfirmasi',
                    'metode_pembayaran' => 'midtrans',
                    'order_id'          => $id,
                    'dibayar_pada'      => now(),
                ]);

            return response()->json([
                'success' => true,
                'status'  => 'dibayar',
                'message' => 'Pembayaran Midtrans berhasil dikonfirmasi',
                'data'    => $status,
            ]);
        }

        if ($status['failed']) {
            $pesanan->Status = 'Ditolak';
            $pesanan->save();

            DB::table('pembayaran')
                ->where('id_transaksi', $id)
                ->update(['status_pembayaran' => 'Gagal']);

            return response()->json([
                'success' => true,
                'status'  => 'gagal',
                'message' => 'Pembayaran Midtrans gagal: ' . ($status['transaction_status'] ?? 'unknown'),
                'data'    => $status,
            ]);
        }

        return response()->json([
            'success' => true,
            'status'  => 'menunggu',
            'message' => 'Pembayaran belum selesai. Silakan cek lagi setelah menyelesaikan pembayaran.',
            'data'    => $status,
        ]);
    }
}
