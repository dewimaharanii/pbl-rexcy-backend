<?php

namespace App\Http\Controllers;

use App\Models\MitraHilir;
use App\Models\Permintaan;
use App\Models\Transaksi;
use App\Models\Produk;
use App\Models\Pembayaran;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Carbon\Carbon;

class MitraHilirController extends Controller
{
    // Register Mitra
    public function register(Request $request)
    {
        $request->validate([
            'Nama_Mitra' => 'required',
            'Username'   => 'required|unique:mitra_hilir,Username',
            'Kata_Sandi' => 'required|min:6',
            'No_HP'      => 'required',
            'Alamat'     => 'nullable',
        ]);

        $lastMitra = MitraHilir::orderBy('Id_Mitra', 'desc')->first();
        $newId = $lastMitra 
            ? 'MTR' . str_pad((int)substr($lastMitra->Id_Mitra, 3) + 1, 3, '0', STR_PAD_LEFT) 
            : 'MTR001';

        $mitra = MitraHilir::create([
            'Id_Mitra'   => $newId,
            'Nama_Mitra' => $request->Nama_Mitra,
            'Username'   => $request->Username,
            'Kata_Sandi' => Hash::make($request->Kata_Sandi), 
            'No_HP'      => $request->No_HP,
            'Alamat'     => $request->Alamat ?? '',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil',
            'data'    => $mitra
        ], 201);
    }

    // Login Mitra
    public function login(Request $request)
    {
        $request->validate([
            'Username'   => 'required',
            'Kata_Sandi' => 'required'
        ]);

        $mitra = MitraHilir::where('Username', $request->Username)->first();

        if (!$mitra || !Hash::check($request->Kata_Sandi, $mitra->Kata_Sandi)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah'
            ], 401);
        }

        $token = $mitra->createToken('mitra-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'token'   => $token,
            'user'    => $mitra
        ]);
    }

    // Logout
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['success' => true, 'message' => 'Logout berhasil']);
    }

    // Lihat semua produk
    public function getProduk()
    {
        $produk = Produk::with('produsen')->get();
        return response()->json(['success' => true, 'data' => $produk]);
    }

    // Buat permintaan khusus
    public function buatPermintaan(Request $request)
    {
        $request->validate([
            'Id_Produksi'    => 'required',
            'Jumlah_Diminta' => 'required|numeric',
        ]);

        $mitra = $request->user();

        $lastPermintaan = Permintaan::where('Id_Permintaan', 'like', 'PMT%')
                            ->orderBy('Id_Permintaan', 'desc')
                            ->first();
                            
        if ($lastPermintaan) {
            $lastNumber = (int) substr($lastPermintaan->Id_Permintaan, 3);
            $newId = 'PMT' . str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $newId = 'PMT0001';
        }

        $permintaan = Permintaan::create([
            'Id_Permintaan'      => $newId, 
            'Id_Mitra'           => $mitra->Id_Mitra,
            'Id_Produksi'        => $request->Id_Produksi,
            'Jumlah_Diminta'     => $request->Jumlah_Diminta,
            'Catatan'            => $request->Catatan ?? '',
            'Status'             => 'Pending',
            'Tanggal_Permintaan' => now(),
            'nama_pemesan'       => $request->nama_pemesan ?? $mitra->Nama_Mitra ?? '',
            'no_telp'            => $request->no_telp ?? $mitra->No_HP ?? '',
            'alamat_pemesan'     => $request->alamat ?? $mitra->Alamat ?? '',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan khusus berhasil dikirim ke produsen',
            'data'    => $permintaan
        ], 201);
    }

    // Lihat riwayat permintaan khusus
    public function getPermintaan(Request $request)
    {
        $mitra = $request->user();

        $permintaan = Permintaan::where('Id_Mitra', $mitra->Id_Mitra)
            ->with('produk')
            ->orderBy('Tanggal_Permintaan', 'desc')
            ->get();

        $mappedData = $permintaan->map(function ($item) {
            $hargaProduk = $item->produk ? $item->produk->Harga_Produksi : 0;
            $totalHarga = $item->Jumlah_Diminta * $hargaProduk;

            return [
                'id_permintaan'      => $item->Id_Permintaan,
                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : 'Produk Laut',
                'jumlah_permintaan'  => $item->Jumlah_Diminta,
                'status'             => strtolower($item->Status), 
                'tanggal_permintaan' => $item->Tanggal_Permintaan,
                'estimasi_total'     => $totalHarga,
                'total_harga'        => $totalHarga, 
                'nama_pemesan'       => $item->nama_pemesan ?? '',
                'no_telp'            => $item->no_telp ?? '',
                'alamat_pemesan'     => $item->alamat_pemesan ?? '',
                'catatan'            => $item->Catatan ?? '',
            ];
        });

        return response()->json(['success' => true, 'data' => $mappedData]);
    }

    // Konfirmasi Pesanan Selesai
    public function konfirmasiSelesai(Request $request, $id)
    {
        if (str_starts_with($id, 'PMT')) {
            $pesanan = Permintaan::where('Id_Permintaan', $id)->first();
        } else {
            $pesanan = Transaksi::where('Id_Transaksi', $id)->orWhere('id_transaksi', $id)->first();
        }
        
        if (!$pesanan) return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);

        $pesanan->Status = 'Selesai'; 
        $pesanan->save();

        return response()->json(['success' => true, 'message' => 'Pesanan berhasil diselesaikan']);
    }
    
    // Update Profile
    public function updateProfile(Request $request)
    {
        $mitra = $request->user();
        $request->validate([
            'Nama_Mitra' => 'required',
            'No_HP'      => 'nullable',
            'Kata_Sandi_Baru' => 'nullable|min:6',
        ]);

        $mitra->Nama_Mitra = $request->Nama_Mitra;
        if ($request->filled('No_HP')) $mitra->No_HP = $request->No_HP;
        if ($request->filled('Kata_Sandi_Baru')) $mitra->Kata_Sandi = Hash::make($request->Kata_Sandi_Baru); 

        $mitra->save();
        return response()->json(['success' => true, 'message' => 'Profil berhasil diperbarui', 'user' => $mitra]);
    }

    public function getPesananMitraAll(Request $request)
    {
        $mitra = $request->user();

        // Ambil Pembelian (TRX)
        $trx = Transaksi::where('Id_Mitra', $mitra->Id_Mitra)
                        ->with('produk')->get();
        
        // Ambil Permintaan (PMT)
        $pmt = Permintaan::where('Id_Mitra', $mitra->Id_Mitra)
                        ->with('produk')->get();

        // Gabungkan
        $data = $trx->map(fn($i) => [
            'id' => $i->Id_Transaksi, 
            'jenis' => 'pembelian', 
            'status' => strtolower($i->Status), 
            'total' => $i->Total_Harga, 
            'tanggal' => $i->Tanggal_Transaksi, 
            'produk' => $i->produk->Nama_Produk ?? 'Produk',
            'nama_pemesan' => $i->nama_pemesan ?? '',
            'no_telp' => $i->no_telp ?? '',
            'alamat_pemesan' => $i->alamat_pemesan ?? '',
        ])->concat($pmt->map(fn($i) => [
            'id' => $i->Id_Permintaan, 
            'jenis' => 'permintaan', 
            'status' => strtolower($i->Status), 
            'total' => ($i->Jumlah_Diminta * ($i->produk->Harga_Produksi ?? 0)), 
            'tanggal' => $i->Tanggal_Permintaan, 
            'produk' => $i->produk->Nama_Produk ?? 'Produk',
            'nama_pemesan' => $i->nama_pemesan ?? '',
            'no_telp' => $i->no_telp ?? '',
            'alamat_pemesan' => $i->alamat_pemesan ?? '',
        ]))->sortByDesc('tanggal')->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

   
    public function bayarPermintaan(Request $request, $id)
    {
        try {
            $user = $request->user();
            $pesanan = Permintaan::with(['mitra', 'produk'])->where('Id_Permintaan', $id)->first();

            if (!$pesanan || (string) $pesanan->Id_Mitra !== (string) $user->Id_Mitra) {
                return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
            }

            // Simpan data pemesan dari request jika dikirim
            if ($request->filled('nama_pemesan')) {
                $pesanan->nama_pemesan = $request->nama_pemesan;
            }
            if ($request->filled('no_telp')) {
                $pesanan->no_telp = $request->no_telp;
            }
            if ($request->filled('alamat')) {
                $pesanan->alamat_pemesan = $request->alamat;
            }
            if ($request->filled('catatan')) {
                $pesanan->Catatan = $request->catatan;
            }
            $pesanan->save();

            $grossAmount = (int) ($pesanan->Jumlah_Diminta * ($pesanan->produk->Harga_Produksi ?? 0));
            if ($grossAmount < 1) {
                return response()->json(['success' => false, 'message' => 'Harga produk belum tersedia'], 422);
            }

            $customer = [
                'first_name' => $pesanan->nama_pemesan ?: ($pesanan->mitra->Nama_Mitra ?? 'Mitra Hilir'),
                'phone'      => $pesanan->no_telp ?: ($pesanan->mitra->No_HP ?? ''),
            ];
            if (!empty($pesanan->mitra->Email)) {
                $customer['email'] = $pesanan->mitra->Email;
            }

            $snap = MidtransService::buatSnap($id, $grossAmount, $customer);

            // MASUKKAN / UPDATE TABEL PEMBAYARAN (Ini yang membuat PMT muncul di Admin)
            $pembayaran = [
                'order_id'          => $id,
                'snap_token'        => $snap['snap_token'],
                'id_mitra'          => $pesanan->Id_Mitra,
                'jenis'             => 'permintaan',
                'nama_mitra'        => $pesanan->mitra->Nama_Mitra ?? 'Mitra Hilir',
                'nama_produk'       => $pesanan->produk->Nama_Produk ?? 'Produk Laut',
                'jumlah_bayar'      => $grossAmount,
                'bukti_transfer'    => null,
                'tanggal_bayar'     => now(),
                'status_pembayaran' => 'Menunggu Konfirmasi',
                'metode_pembayaran' => 'midtrans',
                'dibayar_pada'      => null,
            ];

            $existing = DB::table('pembayaran')->where('id_transaksi', $id)->first();
            if ($existing) {
                DB::table('pembayaran')->where('id_transaksi', $id)->update($pembayaran);
            } else {
                DB::table('pembayaran')->insert(array_merge(['id_transaksi' => $id], $pembayaran));
            }

            // Ubah Status di Tabel Permintaan
            $pesanan->Status = 'Menunggu Validasi';
            $pesanan->save();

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

    // ── LUPA PASSWORD ─────────────────────────────────────────
    public function kirimToken(Request $request)
    {
        try {
            $email = $request->input('email');
            if (!$email) {
                return response()->json(['success' => false, 'message' => 'Email harus diisi']);
            }

            $user = MitraHilir::where('Username', $email)->first();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Email tidak ditemukan']);
            }

            $token = Str::random(60);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                ['token' => $token, 'created_at' => now()]
            );

            return response()->json([
                'success' => true,
                'message' => 'Token reset berhasil dibuat',
                'token' => $token,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function resetPassword(Request $request)
    {
        try {
            $email = $request->input('email');
            $token = $request->input('token');
            $password = $request->input('password');

            if (!$email || !$token || !$password) {
                return response()->json(['success' => false, 'message' => 'Email, token, dan password baru harus diisi']);
            }

            if (strlen($password) < 6) {
                return response()->json(['success' => false, 'message' => 'Password minimal 6 karakter']);
            }

            $record = DB::table('password_reset_tokens')->where('email', $email)->first();
            if (!$record || $record->token !== $token) {
                return response()->json(['success' => false, 'message' => 'Token tidak valid']);
            }

            $expiresAt = Carbon::parse($record->created_at)->addHour();
            if (now()->greaterThan($expiresAt)) {
                return response()->json(['success' => false, 'message' => 'Token sudah kedaluwarsa']);
            }

            $user = MitraHilir::where('Username', $email)->first();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'User tidak ditemukan']);
            }

            $user->Kata_Sandi = Hash::make($password);
            $user->save();

            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return response()->json(['success' => true, 'message' => 'Password berhasil direset']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}