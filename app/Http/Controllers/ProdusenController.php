<?php

namespace App\Http\Controllers;

use App\Models\Produsen;
use App\Models\Produk;
use App\Models\Permintaan;
use App\Models\Transaksi;
use App\Models\PencairanDana;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ProdusenController extends Controller
{
    private function statusTampilAktif(): array
    {
        return ['pending', 'menunggu', 'diterima', 'menunggu validasi', 'menungguverifikasi', 'dibayar', 'diproses'];
    }

    private function statusMenungguProses(): array
    {
        return ['pending', 'menunggu', 'diterima', 'menunggu validasi', 'menungguverifikasi', 'dibayar'];
    }

    private function ambilAntrean(string $modelClass, $produsen, string $dateColumn, string $idColumn)
    {
        return $modelClass::whereHas('produk', function ($q) use ($produsen) {
                $q->where('Id_Produsen', $produsen->Id_Produsen);
            })
            ->whereIn(DB::raw('LOWER(Status)'), $this->statusTampilAktif())
            ->orderBy($dateColumn, 'asc')
            ->orderBy($idColumn, 'asc')
            ->get();
    }

    private function menghitungAntrean($collection, string $idColumn): array
    {
        $result = [];
        $nomor = 0;
        $penghalang = null;

        foreach ($collection as $item) {
            $nomor++;
            $id = (string) $item->{$idColumn};
            $status = strtolower((string) $item->Status);

            $result[$id] = [
                'urutan_antrean'     => $nomor,
                'status'             => $status,
                'bisa_diproses'      => $penghalang === null && $status === 'dibayar',
                'antrean_penghalang' => $penghalang,
            ];

            if ($penghalang === null && in_array($status, $this->statusMenungguProses(), true)) {
                $penghalang = $nomor;
            }
        }

        return $result;
    }

   // Register Produsen

    public function register(Request $request)

    {

        $request->validate([

            'Nama_Produsen' => 'required',

            'Username'      => 'required|unique:produsen,Username',

            'Kata_Sandi'    => 'required|min:6',

            'No_HP'         => 'required',

            'Alamat'        => 'required',

            'Jenis_Usaha'   => 'required'

        ]);



        $total       = Produsen::count() + 1;

        $id_produsen = 'PRD' . str_pad($total, 3, '0', STR_PAD_LEFT);



        $produsen = Produsen::create([

            'Id_Produsen'   => $id_produsen,

            'Nama_Produsen' => $request->Nama_Produsen,

            'Username'      => $request->Username,

            'Kata_Sandi'    => Hash::make($request->Kata_Sandi),

            'No_HP'         => $request->No_HP,

            'Alamat'        => $request->Alamat,

            'Jenis_Usaha'   => $request->Jenis_Usaha

        ]);



        return response()->json(['success' => true, 'message' => 'Registrasi berhasil', 'data' => $produsen], 201);

    }



    // Login Produsen

    public function login(Request $request)

    {

        $request->validate(['Username' => 'required', 'Kata_Sandi' => 'required']);

        $produsen = Produsen::where('Username', $request->Username)->first();



        if (!$produsen || !Hash::check($request->Kata_Sandi, $produsen->Kata_Sandi)) {

            return response()->json(['success' => false, 'message' => 'Username atau password salah'], 401);

        }



        return response()->json([

            'success' => true,

            'message' => 'Login berhasil',

            'token'   => $produsen->createToken('produsen-token')->plainTextToken,

            'user'    => $produsen

        ]);

    }



    // Logout

    public function logout(Request $request)

    {

        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Logout berhasil']);

    }



    // Tambah Produk

    public function tambahProduk(Request $request)

    {

        $request->validate(['Nama_Produk' => 'required', 'Jumlah_Stok' => 'required|numeric', 'Harga_Produksi' => 'required|numeric']);



        $last  = Produk::orderBy('Id_Produksi', 'desc')->first();

        $newId = $last ? 'PRD' . str_pad(((int) substr($last->Id_Produksi, 3)) + 1, 3, '0', STR_PAD_LEFT) : 'PRD001';



        $gambarPath = $request->hasFile('Gambar') ? $request->file('Gambar')->store('produk', 'public') : null;



        $produk = Produk::create([

            'Id_Produksi'    => $newId,

            'Id_Produsen'    => $request->user()->Id_Produsen,

            'Nama_Produk'    => $request->Nama_Produk,

            'Jumlah_Stok'    => $request->Jumlah_Stok,

            'Harga_Produksi' => $request->Harga_Produksi,

            'Lokasi_Tangkap' => $request->Lokasi_Tangkap ?? '',

            'Catatan'        => $request->Catatan ?? '',

            'Gambar'         => $gambarPath,

            'Dibuat_Pada'    => now(),

        ]);



        return response()->json(['success' => true, 'message' => 'Produk berhasil ditambahkan', 'data' => $produk], 201);

    }



    public function getProduk(Request $request)

    {

        return response()->json(['success' => true, 'data' => $request->user()->produk]);

    }



    public function updateProduk(Request $request, $id)

    {

        $produk = Produk::find($id);

        if (!$produk) return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan'], 404);



        if ($request->hasFile('Gambar')) {

            if ($produk->Gambar && Storage::disk('public')->exists($produk->Gambar)) Storage::disk('public')->delete($produk->Gambar);

            $produk->Gambar = $request->file('Gambar')->store('produk', 'public');
        }



        if ($request->has('Nama_Produk'))    $produk->Nama_Produk    = $request->Nama_Produk;

        if ($request->has('Jumlah_Stok'))    $produk->Jumlah_Stok    = $request->Jumlah_Stok;

        if ($request->has('Harga_Produksi')) $produk->Harga_Produksi = $request->Harga_Produksi;



        $produk->save();

        return response()->json(['success' => true, 'message' => 'Produk berhasil diupdate', 'data' => $produk]);

    }



    public function hapusProduk($id)

    {

        $produk = Produk::find($id);

        if (!$produk) return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan'], 404);

        if ($produk->Gambar && Storage::disk('public')->exists($produk->Gambar)) Storage::disk('public')->delete($produk->Gambar);

        $produk->delete();

        return response()->json(['success' => true, 'message' => 'Produk berhasil dihapus']);

    }

    // ─── PERMINTAAN AKTIF (PMT) ────────────────────────────────────────────────

    public function getPermintaanMasuk(Request $request)
    {
        $produsen = $request->user();

        $antrean = $this->menghitungAntrean(
            $this->ambilAntrean(Permintaan::class, $produsen, 'Tanggal_Permintaan', 'Id_Permintaan'),
            'Id_Permintaan'
        );

        $permintaan = Permintaan::whereHas('produk', function ($q) use ($produsen) {
                            $q->where('Id_Produsen', $produsen->Id_Produsen);
                        })
                        ->whereIn(DB::raw('LOWER(Status)'), $this->statusTampilAktif())
                        ->orderBy('Tanggal_Permintaan', 'desc')
                        ->orderBy('Id_Permintaan', 'desc')
                        ->with(['produk', 'mitra'])->get();

        $mapped = $permintaan->map(function ($item) use ($antrean) {
            $info = $antrean[$item->Id_Permintaan] ?? [];
            return [
                'id_permintaan'      => $item->Id_Permintaan,
                'nama_mitra'         => $item->mitra ? $item->mitra->Nama_Mitra : 'Mitra',
                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : '-',
                'nama_produksi'      => $item->produk ? $item->produk->Nama_Produk : '-',
                'jumlah_permintaan'  => $item->Jumlah_Diminta,
                'status'             => strtolower($item->Status),
                'tanggal_permintaan' => $item->Tanggal_Permintaan,
                'estimasi_total'     => $item->Jumlah_Diminta * ($item->produk ? $item->produk->Harga_Produksi : 0),
                'jenis_pesanan'      => 'permintaan',
                'nama_pemesan'       => $item->nama_pemesan ?? '',
                'no_telp'            => $item->no_telp ?? '',
                'alamat_pemesan'     => $item->alamat_pemesan ?? '',
                'alamat_pengiriman'  => $item->alamat_pemesan ?? '',
                'catatan'            => $item->Catatan ?? '',
                'urutan_antrean'     => $info['urutan_antrean'] ?? 0,
                'bisa_diproses'      => $info['bisa_diproses'] ?? false,
                'antrean_penghalang' => $info['antrean_penghalang'] ?? null,
            ];
        });
        return response()->json(['success' => true, 'data' => $mapped]);
    }

    public function terimaPermintaan(Request $request, $id)
    {
        $p = Permintaan::where('Id_Permintaan', $id)->first();
        if (!$p) return response()->json(['success' => false, 'message' => 'Tidak ditemukan'], 404);
        
        $p->Status = 'Diterima';
        $p->save();
        return response()->json(['success' => true, 'message' => 'Permintaan diterima, menunggu konfirmasi pembayaran']);
    }

    public function prosesPermintaan(Request $request, $id)
    {
        $p = Permintaan::where('Id_Permintaan', $id)->first();
        if (!$p) return response()->json(['success' => false, 'message' => 'Tidak ditemukan'], 404);

        $produk = Produk::where('Id_Produksi', $p->Id_Produksi)->first();
        if (!$produk) return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan'], 404);

        $produsen = Produsen::where('Id_Produsen', $produk->Id_Produsen)->first();
        if ($produsen) {
            $antrean = $this->menghitungAntrean(
                $this->ambilAntrean(Permintaan::class, $produsen, 'Tanggal_Permintaan', 'Id_Permintaan'),
                'Id_Permintaan'
            );
            $info = $antrean[$p->Id_Permintaan] ?? null;
            if ($info && $info['antrean_penghalang'] !== null) {
                return response()->json([
                    'success' => false,
                    'message' => "Antrean #{$info['antrean_penghalang']} belum diproses. Selesaikan antrean sebelum {$info['urutan_antrean']} terlebih dahulu.",
                ], 409);
            }
        }

        if ($produk->Jumlah_Stok < $p->Jumlah_Diminta) {
            return response()->json(['success' => false, 'message' => "Stok tidak cukup. Tersisa: {$produk->Jumlah_Stok} kg"], 400);
        }

        $produk->Jumlah_Stok -= $p->Jumlah_Diminta;
        $produk->save();
        $p->Status = 'DiProses';
        $p->save();

        return response()->json(['success' => true, 'message' => 'Permintaan mulai diproses, stok berkurang']);
    }

    public function tolakPermintaan(Request $request, $id)
    {
        $p = Permintaan::where('Id_Permintaan', $id)->first();
        if (!$p) return response()->json(['success' => false, 'message' => 'Tidak ditemukan'], 404);
        $p->Status = 'Ditolak';
        $p->save();
        return response()->json(['success' => true]);
    }

    // ─── PEMBELIAN AKTIF (TRX) ─────────────────────────────────────────────────

    public function getRiwayatTransaksi(Request $request)
    {
        $produsen = $request->user();

        $antrean = $this->menghitungAntrean(
            $this->ambilAntrean(Transaksi::class, $produsen, 'Tanggal_Transaksi', 'Id_Transaksi'),
            'Id_Transaksi'
        );

        $transaksi = Transaksi::whereHas('produk', function ($q) use ($produsen) {
                            $q->where('Id_Produsen', $produsen->Id_Produsen);
                        })
                        ->whereIn(DB::raw('LOWER(Status)'), $this->statusTampilAktif())
                        ->orderBy('Tanggal_Transaksi', 'desc')
                        ->orderBy('Id_Transaksi', 'desc')
                        ->with(['produk', 'mitra'])->get();

        $mapped = $transaksi->map(function ($item) use ($antrean) {
            $info = $antrean[$item->Id_Transaksi] ?? [];
            return [
                'id_permintaan'      => $item->Id_Transaksi,
                'nama_mitra'         => $item->mitra ? $item->mitra->Nama_Mitra : 'Mitra',
                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : '-',
                'nama_produksi'      => $item->produk ? $item->produk->Nama_Produk : '-',
                'jumlah_permintaan'  => $item->Jumlah,
                'status'             => strtolower($item->Status),
                'tanggal_permintaan' => $item->Tanggal_Transaksi,
                'estimasi_total'     => $item->Total_Harga,
                'jenis_pesanan'      => 'pembelian',
                'nama_pemesan'       => $item->nama_pemesan ?? '',
                'no_telp'            => $item->no_telp ?? '',
                'alamat_pemesan'     => $item->alamat_pemesan ?? '',
                'alamat_pengiriman'  => $item->alamat_pemesan ?? '',
                'catatan'            => $item->catatan ?? '',
                'urutan_antrean'     => $info['urutan_antrean'] ?? 0,
                'bisa_diproses'      => $info['bisa_diproses'] ?? false,
                'antrean_penghalang' => $info['antrean_penghalang'] ?? null,
            ];
        });
        return response()->json(['success' => true, 'data' => $mapped]);
    }

    public function prosesTransaksi(Request $request, $id)
    {
        $t = Transaksi::where('Id_Transaksi', $id)->first();
        if (!$t) return response()->json(['success' => false], 404);

        $produk = Produk::where('Id_Produksi', $t->Id_Produksi)->first();
        if (!$produk) return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan'], 404);

        $produsen = Produsen::where('Id_Produsen', $produk->Id_Produsen)->first();
        if ($produsen) {
            $antrean = $this->menghitungAntrean(
                $this->ambilAntrean(Transaksi::class, $produsen, 'Tanggal_Transaksi', 'Id_Transaksi'),
                'Id_Transaksi'
            );
            $info = $antrean[$t->Id_Transaksi] ?? null;
            if ($info && $info['antrean_penghalang'] !== null) {
                return response()->json([
                    'success' => false,
                    'message' => "Antrean #{$info['antrean_penghalang']} belum diproses. Selesaikan antrean sebelum {$info['urutan_antrean']} terlebih dahulu.",
                ], 409);
            }
        }

        if ($produk->Jumlah_Stok < $t->Jumlah) {
            return response()->json(['success' => false, 'message' => "Stok tidak cukup. Tersisa: {$produk->Jumlah_Stok} kg"], 400);
        }

        $produk->Jumlah_Stok -= $t->Jumlah;
        $produk->save();
        $t->Status = 'DiProses';
        $t->save();

        return response()->json(['success' => true, 'message' => 'Pesanan diproses, stok diperbarui']);
    }

    public function tolakTransaksi(Request $request, $id)
    {
        $t = Transaksi::where('Id_Transaksi', $id)->first();
        if (!$t) return response()->json(['success' => false], 404);
        $t->Status = 'Ditolak';
        $t->save();
        return response()->json(['success' => true]);
    }

    public function getRiwayatTotalSelesai(Request $request)

    {

        $produsen   = $request->user();

        $productIds = \App\Models\Produk::where('Id_Produsen', $produsen->Id_Produsen)

                        ->pluck('Id_Produksi')->toArray();



        $trx = \App\Models\Transaksi::whereIn('Id_Produksi', $productIds)

                    ->whereIn('Status', ['Selesai', 'Ditolak', 'selesai', 'ditolak'])

                    ->with(['produk', 'mitra'])->get();



        $mappedTrx = $trx->map(function ($item) {

            return [

                'id_permintaan'      => $item->Id_Transaksi,

                'nama_mitra'         => $item->mitra ? $item->mitra->Nama_Mitra : 'Mitra',

                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : '-',

                'nama_produksi'      => $item->produk ? $item->produk->Nama_Produk : '-',

                'jumlah_permintaan'  => $item->Jumlah,

                'status'             => strtolower($item->Status),

                'tanggal_permintaan' => $item->Tanggal_Transaksi,

                'total_harga'        => $item->Total_Harga,

                'estimasi_total'     => $item->Total_Harga,

                'jenis_pesanan'      => 'pembelian',

                'nama_pemesan'       => $item->nama_pemesan ?? '',

                'no_telp'            => $item->no_telp ?? '',

                'alamat_pemesan'     => $item->alamat_pemesan ?? '',

                'alamat_pengiriman'  => $item->alamat_pemesan ?? '',

                'catatan'            => $item->catatan ?? '',

            ];

        });



        $pmt = \App\Models\Permintaan::whereIn('Id_Produksi', $productIds)

                    ->whereIn('Status', ['Selesai', 'Ditolak', 'selesai', 'ditolak'])

                    ->with(['produk', 'mitra'])->get();



        $mappedPmt = $pmt->map(function ($item) {

            $hargaProduk = $item->produk ? $item->produk->Harga_Produksi : 0;

            $total       = $item->Jumlah_Diminta * $hargaProduk;

            return [
                'id_permintaan'      => $item->Id_Permintaan,
                'nama_mitra'         => $item->mitra ? $item->mitra->Nama_Mitra : 'Mitra',
                'nama_produk'        => $item->produk ? $item->produk->Nama_Produk : '-',
                'nama_produksi'      => $item->produk ? $item->produk->Nama_Produk : '-',
                'jumlah_permintaan'  => $item->Jumlah_Diminta,
                'status'             => strtolower($item->Status),
                'tanggal_permintaan' => $item->Tanggal_Permintaan,
                'total_harga'        => $total,
                'estimasi_total'     => $total,
                'jenis_pesanan'      => 'permintaan',

                'nama_pemesan'       => $item->nama_pemesan ?? '',

                'no_telp'            => $item->no_telp ?? '',

                'alamat_pemesan'     => $item->alamat_pemesan ?? '',

                'alamat_pengiriman'  => $item->alamat_pemesan ?? '',

                'catatan'            => $item->Catatan ?? '',

            ];
        });

        $gabungan = $mappedTrx->concat($mappedPmt)->sortByDesc('tanggal_permintaan')->values();
        return response()->json(['success' => true, 'data' => $gabungan]);
    }

    // ── PENCAIRAN DANA ────────────────────────────────────────

public function ajukanPencairan(Request $request)
{
    $request->validate([
        'jumlah_dana'           => 'required|numeric|min:1',
        'nama_bank'             => 'required|string',
        'no_rekening'           => 'required|string|min:6|max:20',
        'nama_pemilik_rekening' => 'required|string',
    ]);

    $idProdusen = $request->user()->Id_Produsen;

    $pendapatanTrx = Transaksi::whereHas('produk', function ($q) use ($idProdusen) {
            $q->where('Id_Produsen', $idProdusen);
        })
        ->where('Status', 'Selesai')
        ->sum('Total_Harga');

    $pendapatanPmt = Permintaan::with('produk')
        ->whereHas('produk', function ($q) use ($idProdusen) {
            $q->where('Id_Produsen', $idProdusen);
        })
        ->where('Status', 'Selesai')
        ->get()
        ->sum(fn($item) => $item->Jumlah_Diminta * ($item->produk?->Harga_Produksi ?? 0));

    $totalPendapatan = $pendapatanTrx + $pendapatanPmt;

    $totalPencairan = PencairanDana::where('id_produsen', $idProdusen)
        ->whereIn('status', ['Menunggu', 'Disetujui', 'Selesai'])
        ->sum('jumlah_dana');

    $saldoTersedia = $totalPendapatan - $totalPencairan;

    if ($request->jumlah_dana > $saldoTersedia) {
        return response()->json([
            'success' => false,
            'message' => 'Saldo tidak cukup. Saldo tersedia: Rp ' . number_format($saldoTersedia, 0, ',', '.'),
        ], 400);
    }

    $last  = PencairanDana::orderBy('id', 'desc')->first();
    $lastNumber = $last ? (int) substr($last->id_pencairan, 3) : 0;
    $newId = 'PCR' . str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);

    $pencairan = PencairanDana::create([
        'id_pencairan'          => $newId,
        'id_produsen'           => $idProdusen,
        'jumlah_dana'           => $request->jumlah_dana,
        'nama_bank'             => $request->nama_bank,
        'no_rekening'           => $request->no_rekening,
        'nama_pemilik_rekening' => $request->nama_pemilik_rekening,
        'status'                => 'Menunggu',
        'tanggal_pengajuan'     => now(),
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Pengajuan pencairan dana berhasil dikirim',
        'data'    => $pencairan,
    ], 201);
}

public function getRiwayatPencairan(Request $request)
{
    $idProdusen = $request->user()->Id_Produsen;

    $data = PencairanDana::where('id_produsen', $idProdusen)
            ->orderBy('tanggal_pengajuan', 'desc')
            ->get();

    return response()->json(['success' => true, 'data' => $data]);
}

public function getSaldoProdusen(Request $request)
{
    $idProdusen = $request->user()->Id_Produsen;

    $pendapatanTrx = Transaksi::whereHas('produk', function ($q) use ($idProdusen) {
            $q->where('Id_Produsen', $idProdusen);
        })
        ->where('Status', 'Selesai')
        ->sum('Total_Harga');

    $pendapatanPmt = Permintaan::with('produk')
        ->whereHas('produk', function ($q) use ($idProdusen) {
            $q->where('Id_Produsen', $idProdusen);
        })
        ->where('Status', 'Selesai')
        ->get()
        ->sum(fn($item) => $item->Jumlah_Diminta * ($item->produk?->Harga_Produksi ?? 0));

    $totalPendapatan = $pendapatanTrx + $pendapatanPmt;

    $totalPencairan = PencairanDana::where('id_produsen', $idProdusen)
        ->whereIn('status', ['Menunggu', 'Disetujui', 'Selesai'])
        ->sum('jumlah_dana');

    $saldoTersedia = $totalPendapatan - $totalPencairan;

    return response()->json([
        'success' => true,
        'data' => [
            'total_pendapatan' => (int) $totalPendapatan,
            'total_pencairan'  => (int) $totalPencairan,
            'saldo_tersedia'   => (int) $saldoTersedia,
        ],
    ]);
}

// ── LUPA PASSWORD ─────────────────────────────────────────
public function kirimToken(Request $request)
{
    try {
        $email = $request->input('email');
        if (!$email) {
            return response()->json(['success' => false, 'message' => 'Email harus diisi']);
        }

        $user = Produsen::where('Username', $email)->first();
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

        $user = Produsen::where('Username', $email)->first();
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