<?php

namespace App\Http\Controllers;

use App\Models\Permintaan;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrackingController extends Controller
{
    // Urutan tahap pengiriman; status baru tidak boleh mundur dari tahap terakhir
    private const TAHAP = ['Dikemas', 'Dikirim', 'Dalam Perjalanan', 'Tiba'];

    // Cari pesanan dari id: awalan PMT = Permintaan, selain itu = Transaksi
    private function cariPesanan(string $id): array
    {
        if (str_starts_with($id, 'PMT')) {
            return ['permintaan', Permintaan::with('produk')->where('Id_Permintaan', $id)->first()];
        }
        return ['transaksi', Transaksi::with('produk')->where('Id_Transaksi', $id)->first()];
    }

    // Ambil semua riwayat tracking satu pesanan, terbaru di atas
    private function ambilRiwayat(string $id, string $jenis): array
    {
        $baris = DB::table('tracking_pengiriman')
            ->where('Id_Pesanan', $id)
            ->where('Jenis_Pesanan', $jenis)
            ->orderByDesc('Waktu_Update')
            ->orderByDesc('Id_Tracking')
            ->get();

        $riwayat = $baris->map(fn ($b) => [
            'status'      => $b->Status_Pengiriman,
            'keterangan'  => $b->Keterangan,
            'nama_kurir'  => $b->Nama_Kurir,
            'no_resi'     => $b->No_Resi,
            'waktu'       => $b->Waktu_Update,
        ])->values();

        // Nama kurir & resi terbaru yang pernah diisi (bisa dari baris sebelumnya)
        $kurir = $baris->first(fn ($b) => !empty($b->Nama_Kurir));
        $resi  = $baris->first(fn ($b) => !empty($b->No_Resi));

        return [
            'status_terakhir' => $riwayat->first()['status'] ?? null,
            'nama_kurir'      => $kurir->Nama_Kurir ?? null,
            'no_resi'         => $resi->No_Resi ?? null,
            'riwayat'         => $riwayat,
        ];
    }

    // PRODUSEN — tambah pembaruan pengiriman
    // POST /api/produsen/tracking/{id}
    public function tambah(Request $request, $id)
    {
        $request->validate([
            'status'     => 'required|string|in:' . implode(',', self::TAHAP),
            'keterangan' => 'nullable|string|max:255',
            'nama_kurir' => 'nullable|string|max:100',
            'no_resi'    => 'nullable|string|max:100',
        ]);

        $produsen = $request->user();
        [$jenis, $pesanan] = $this->cariPesanan((string) $id);

        if (!$pesanan) {
            return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
        }
        // Pesanan harus milik produk produsen yang sedang login
        if (!$pesanan->produk || $pesanan->produk->Id_Produsen !== $produsen->Id_Produsen) {
            return response()->json(['success' => false, 'message' => 'Pesanan bukan milik Anda'], 403);
        }
        // Tracking hanya bisa diisi saat pesanan sedang diproses
        if (strtolower((string) $pesanan->Status) !== 'diproses') {
            return response()->json(['success' => false, 'message' => 'Tracking hanya untuk pesanan berstatus Diproses'], 409);
        }

        // Cegah status mundur (mis. dari Dalam Perjalanan kembali ke Dikemas)
        $terakhir = DB::table('tracking_pengiriman')
            ->where('Id_Pesanan', $id)->where('Jenis_Pesanan', $jenis)
            ->orderByDesc('Id_Tracking')->value('Status_Pengiriman');
        if ($terakhir !== null
            && array_search($request->status, self::TAHAP) <= array_search($terakhir, self::TAHAP)) {
            return response()->json(['success' => false, 'message' => "Status harus setelah \"$terakhir\""], 422);
        }

        DB::table('tracking_pengiriman')->insert([
            'Id_Pesanan'        => $id,
            'Jenis_Pesanan'     => $jenis,
            'Status_Pengiriman' => $request->status,
            'Keterangan'        => $request->keterangan,
            'Nama_Kurir'        => $request->nama_kurir,
            'No_Resi'           => $request->no_resi,
            'Id_Produsen'       => $produsen->Id_Produsen,
            'Waktu_Update'      => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Status pengiriman diperbarui']);
    }

    // PRODUSEN — lihat riwayat tracking pesanan miliknya
    // GET /api/produsen/tracking/{id}
    public function riwayatProdusen(Request $request, $id)
    {
        $produsen = $request->user();
        [$jenis, $pesanan] = $this->cariPesanan((string) $id);

        if (!$pesanan) {
            return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
        }
        if (!$pesanan->produk || $pesanan->produk->Id_Produsen !== $produsen->Id_Produsen) {
            return response()->json(['success' => false, 'message' => 'Pesanan bukan milik Anda'], 403);
        }

        return response()->json(['success' => true, 'data' => $this->ambilRiwayat((string) $id, $jenis)]);
    }

    // MITRA — lihat riwayat tracking pesanannya
    // GET /api/mitra/tracking/{id}
    public function riwayatMitra(Request $request, $id)
    {
        $mitra = $request->user();
        [$jenis, $pesanan] = $this->cariPesanan((string) $id);

        if (!$pesanan) {
            return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
        }
        if ($pesanan->Id_Mitra !== $mitra->Id_Mitra) {
            return response()->json(['success' => false, 'message' => 'Pesanan bukan milik Anda'], 403);
        }

        return response()->json(['success' => true, 'data' => $this->ambilRiwayat((string) $id, $jenis)]);
    }
}