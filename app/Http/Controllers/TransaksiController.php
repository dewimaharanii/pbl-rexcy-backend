<?php

namespace App\Http\Controllers;

use App\Models\Transaksi;
use App\Models\Produk;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransaksiController extends Controller
{
    // Dipanggil saat Mitra melakukan Pembelian Langsung (TRX)
    public function buatTransaksi(Request $request)
    {
        try {
            $user = $request->user();

            // Ambil nilai field — support lowercase maupun mixed case dari Flutter
            $idProduksi  = $request->input('id_produksi') ?? $request->input('Id_Produksi');
            $jumlah      = (int) ($request->input('jumlah') ?? $request->input('Jumlah') ?? 0);
            $totalHarga  = (int) ($request->input('total_harga') ?? $request->input('Total_Harga') ?? 0);
            $catatan     = $request->input('catatan') ?? $request->input('Catatan', '');
            $namaPemesan = $request->input('nama_pemesan') ?? $request->input('Nama_Pemesan', '');
            $noTelp      = $request->input('no_telp') ?? $request->input('No_Telp', '');
            $alamat      = $request->input('alamat') ?? $request->input('Alamat_Pemesan', $request->input('Alamat', ''));

            if (!$idProduksi || $jumlah < 1 || $totalHarga < 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk, jumlah, dan total harga wajib valid',
                ], 422);
            }

            $produk = Produk::find($idProduksi);
            if (!$produk) {
                return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan'], 404);
            }

            // Generate ID Transaksi
            $lastTrx = Transaksi::orderBy('Id_Transaksi', 'desc')->first();
            $newId = $lastTrx
                ? 'TRX' . str_pad((int) substr($lastTrx->Id_Transaksi, 3) + 1, 3, '0', STR_PAD_LEFT)
                : 'TRX001';

            $customer = [
                'first_name' => $namaPemesan ?: ($user->Nama_Mitra ?? 'Mitra Hilir'),
                'phone'      => $noTelp ?: ($user->No_HP ?? ''),
            ];
            if (!empty($user->Email)) {
                $customer['email'] = $user->Email;
            }

            $snap = MidtransService::buatSnap($newId, $totalHarga, $customer);

            // Buat Transaksi
            Transaksi::create([
                'Id_Transaksi'      => $newId,
                'Id_Mitra'          => $user->Id_Mitra,
                'Id_Produksi'       => $idProduksi,
                'Jumlah'            => $jumlah,
                'Total_Harga'       => $totalHarga,
                'Status'            => 'Menunggu Validasi',
                'Tanggal_Transaksi' => now(),
                'catatan'           => $catatan,
                'nama_pemesan'      => $namaPemesan,
                'no_telp'           => $noTelp,
                'alamat_pemesan'    => $alamat,
            ]);

            // Masukkan ke Tabel Pembayaran untuk Admin
            DB::table('pembayaran')->insert([
                'id_transaksi'      => $newId,
                'order_id'          => $newId,
                'snap_token'        => $snap['snap_token'],
                'id_mitra'          => $user->Id_Mitra,
                'jenis'             => 'pembelian',
                'nama_mitra'        => $user->Nama_Mitra ?? 'Mitra Hilir',
                'nama_produk'       => $produk->Nama_Produk,
                'jumlah_bayar'      => $totalHarga,
                'bukti_transfer'    => null,
                'tanggal_bayar'     => now(),
                'status_pembayaran' => 'Menunggu Konfirmasi',
                'metode_pembayaran' => 'midtrans',
            ]);

            return response()->json([
                'success'    => true,
                'message'    => 'Silakan selesaikan pembayaran melalui Midtrans',
                'order_id'   => $snap['order_id'],
                'snap_url'   => $snap['snap_url'],
                'snap_token' => $snap['snap_token'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat pembayaran Midtrans: ' . $e->getMessage(),
            ], 500);
        }
    }

    // Ambil Riwayat Transaksi Sisi Mitra
    public function getTransaksiMitra(Request $request)
    {
        $mitra = $request->user();

        $transaksi = Transaksi::where('Id_Mitra', $mitra->Id_Mitra)
            ->with('produk')
            ->orderBy('Id_Transaksi', 'desc') // FIX: pakai primary key yang benar
            ->get();

        $mappedData = $transaksi->map(function ($item) {
            return [
                'Id_Transaksi'       => $item->Id_Transaksi,
                'id_permintaan'      => $item->Id_Transaksi,
                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : 'Produk Laut',
                'jumlah_permintaan'  => $item->Jumlah,
                'status'             => strtolower($item->Status),
                'tanggal_permintaan' => $item->Tanggal_Transaksi,
                'total_harga'        => $item->Total_Harga,
                'jenis_pesanan'      => 'pembelian',
                'nama_pemesan'       => $item->nama_pemesan ?? '',
                'no_telp'            => $item->no_telp ?? '',
                'alamat_pemesan'     => $item->alamat_pemesan ?? '',
                'catatan'            => $item->catatan ?? '',
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $mappedData,
        ]);
    }
}