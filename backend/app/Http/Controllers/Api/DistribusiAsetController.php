<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DistribusiAset;
use App\Models\SaranaPrasarana;
use App\Models\InventarisGudang;
use App\Models\RiwayatPemakaianBarang;
use App\Models\Ruangan;
use App\Models\User;
use App\Models\History;
use App\Models\Notifikasi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DistribusiAsetController extends Controller
{
    /**
     * Tampilkan daftar pengiriman aset / distribusi
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = DistribusiAset::with([
            'saranaPrasarana.fotos',
            'inventarisGudang',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima',
            'riwayatPemakaian.user',
        ]);

        // Jika Wakapro, batasi HANYA ruangan miliknya berdasarkan ruangan_id
        // Jika ruangan_id belum di-assign, kembalikan data kosong (bukan fallback ke wakapro_penerima_id
        // karena itu bisa menyebabkan wakapro melihat distribusi milik workshop lain)
        if ($user->role === 'wakapro') {
            if ($user->ruangan_id) {
                $query->where('ruangan_tujuan_id', $user->ruangan_id);
            } else {
                // Ruangan belum di-assign — kembalikan kosong agar tidak bocor ke data workshop lain
                return response()->json([]);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('ruangan_id')) {
            $query->where('ruangan_tujuan_id', $request->ruangan_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_surat_jalan', 'like', "%{$search}%")
                  ->orWhere('nomor_bast', 'like', "%{$search}%")
                  ->orWhere('nomor_pengiriman', 'like', "%{$search}%")
                  ->orWhereHas('saranaPrasarana', function ($sq) use ($search) {
                      $sq->where('nama_barang', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  })
                  ->orWhereHas('inventarisGudang', function ($gq) use ($search) {
                      $gq->where('nama_barang', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  });
            });
        }

        $items = $query->latest('tanggal_kirim')->latest('id')->get();

        return response()->json($items);
    }

    /**
     * Petugas Input / Super Admin mendistribusikan aset ke bengkel (terbit Surat Jalan)
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'sarana_prasarana_id'  => 'nullable|exists:sarana_prasaranas,id',
            'inventaris_gudang_id' => 'nullable|exists:inventaris_gudangs,id',
            'jenis_barang'         => 'nullable|in:habis_pakai,tidak_habis_pakai',
            'ruangan_tujuan_id'    => 'required|exists:ruangans,id',
            'jumlah'               => 'nullable|integer|min:1',
            'harga_satuan'         => 'nullable|numeric|min:0',
            'catatan_pengiriman'   => 'nullable|string',
        ]);

        if (empty($validated['sarana_prasarana_id']) && empty($validated['inventaris_gudang_id'])) {
            return response()->json([
                'message' => 'Pilih barang dari Sarana Prasarana atau Inventaris Gudang.',
            ], 422);
        }

        $user = $request->user();
        $jumlah = $validated['jumlah'] ?? 1;

        $sarana = null;
        $gudang = null;
        if (!empty($validated['sarana_prasarana_id'])) {
            $sarana = SaranaPrasarana::find($validated['sarana_prasarana_id']);
        }
        if (!empty($validated['inventaris_gudang_id'])) {
            $gudang = InventarisGudang::find($validated['inventaris_gudang_id']);
        }

        $hargaSatuan = isset($validated['harga_satuan']) && $validated['harga_satuan'] !== ''
            ? (float) $validated['harga_satuan']
            : (float) ($sarana?->nilai_harga_pembelian ?? 0);
        $totalHarga = $hargaSatuan * $jumlah;

        // Cari Wakapro yang bertanggung jawab atas ruangan tujuan jika ada
        $wakapro = User::where('role', 'wakapro')
            ->where('ruangan_id', $validated['ruangan_tujuan_id'])
            ->first();

        // Generate Nomor Surat Jalan: SJ-YYYYMM-XXXX
        $prefix = 'SJ-' . date('Ym') . '-';
        $countThisMonth = DistribusiAset::where('nomor_surat_jalan', 'like', "{$prefix}%")->count();
        $seq = $countThisMonth + 1;
        do {
            $nomorSuratJalan = $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (DistribusiAset::where('nomor_surat_jalan', $nomorSuratJalan)->exists());

        $distribusi = DB::transaction(function () use ($validated, $user, $wakapro, $nomorSuratJalan, $jumlah, $hargaSatuan, $totalHarga, $sarana, $gudang) {
            $saranaId = $validated['sarana_prasarana_id'] ?? null;

            // Jika distribusi berasal dari gudang dan belum ada sarana_prasarana, buatkan agar kompatibel dengan sistem
            if ($gudang) {
                // Potong / tambah stok keluar di gudang
                $gudang->stok_keluar = (int)$gudang->stok_keluar + (int)$jumlah;
                $gudang->save();

                if (!$saranaId) {
                    $saranaNew = SaranaPrasarana::create([
                        'kode'                  => $gudang->kode,
                        'nama_barang'           => $gudang->nama_barang,
                        'satuan'                => $gudang->satuan ?? 'Unit',
                        'stok_awal'             => $jumlah,
                        'stok_masuk'            => 0,
                        'stok_keluar'           => 0,
                        'nilai_harga_pembelian' => $hargaSatuan,
                        'nilai_harga_sekarang'  => $hargaSatuan,
                        'kondisi'               => 'Baik',
                        'keterangan'            => 'Distribusi dari Inventaris Gudang' . ($gudang->keterangan ? ' - ' . $gudang->keterangan : ''),
                        'id_user'               => $user->id,
                        'id_folder'             => $gudang->id_folder,
                    ]);
                    $saranaId = $saranaNew->id;
                    $sarana = $saranaNew;
                }
            }

            $jenisBarang = $validated['jenis_barang'] ?? ($gudang ? 'habis_pakai' : 'tidak_habis_pakai');

            $record = DistribusiAset::create([
                'nomor_surat_jalan'    => $nomorSuratJalan,
                'sarana_prasarana_id'  => $saranaId,
                'inventaris_gudang_id' => $validated['inventaris_gudang_id'] ?? null,
                'ruangan_tujuan_id'    => $validated['ruangan_tujuan_id'],
                'petugas_pengirim_id'  => $user->id,
                'wakapro_penerima_id'  => $wakapro ? $wakapro->id : null,
                'jenis_barang'         => $jenisBarang,
                'jumlah'               => $jumlah,
                'sisa_unit'            => $jumlah,
                'harga_satuan'         => $hargaSatuan,
                'total_harga'          => $totalHarga,
                'tanggal_kirim'        => Carbon::today(),
                'status'               => 'menunggu_konfirmasi',
                'catatan_pengiriman'   => $validated['catatan_pengiriman'] ?? null,
            ]);

            // Catat history aktivitas jika model History aktif
            try {
                $namaBrg = $gudang?->nama_barang ?? $sarana?->nama_barang ?? 'Barang';
                History::create([
                    'id_user'    => $user->id,
                    'aksi'       => 'Kirim Aset ke Bengkel',
                    'keterangan' => "Pengiriman {$namaBrg} dengan No. {$nomorSuratJalan} ke bengkel tujuan.",
                    'tanggal'    => Carbon::now(),
                ]);
            } catch (\Exception $e) {
                // Abaikan jika history opsional
            }

            return $record;
        });

        $distribusi->load(['saranaPrasarana', 'inventarisGudang', 'ruanganTujuan.gedung', 'petugasPengirim', 'wakaproPenerima']);

        return response()->json([
            'message' => 'Pengiriman aset berhasil dicatat. Surat Jalan telah dibuat.',
            'data'    => $distribusi,
        ], 201);
    }

    /**
     * Bulk store - Distribusi banyak aset sekaligus
     */
    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'ruangan_tujuan_id'           => 'required|exists:ruangans,id',
            'catatan_pengiriman'          => 'nullable|string',
            'items'                       => 'required|array|min:1',
            'items.*.sarana_prasarana_id' => 'nullable|exists:sarana_prasaranas,id',
            'items.*.inventaris_gudang_id'=> 'nullable|exists:inventaris_gudangs,id',
            'items.*.jenis_barang'        => 'nullable|in:habis_pakai,tidak_habis_pakai',
            'items.*.jumlah'              => 'required|integer|min:1',
            'items.*.harga_satuan'        => 'nullable|numeric|min:0',
            // Data untuk barang baru jika sarana_prasarana_id tidak ada
            'items.*.nama_barang'         => 'nullable|string',
            'items.*.satuan'              => 'nullable|string',
            'items.*.kondisi'             => 'nullable|string|in:Baik,Rusak Ringan,Rusak Berat',
            'items.*.keterangan'          => 'nullable|string',
        ]);

        $user = $request->user();
        $ruanganTujuanId = $validated['ruangan_tujuan_id'];

        // Cari Wakapro yang bertanggung jawab atas ruangan tujuan jika ada
        $wakapro = User::where('role', 'wakapro')
            ->where('ruangan_id', $ruanganTujuanId)
            ->first();

        $distribusiResults = DB::transaction(function () use ($validated, $user, $wakapro, $ruanganTujuanId) {
            $results = [];
            $prefix = 'SJ-' . date('Ym') . '-';

            // ── Generate satu Nomor Pengiriman untuk seluruh batch ───────────
            $npPrefix = 'PGRM-' . date('Ym') . '-';
            $npCount  = DistribusiAset::where('nomor_pengiriman', 'like', "{$npPrefix}%")
                            ->distinct('nomor_pengiriman')
                            ->count('nomor_pengiriman');
            $npSeq = $npCount + 1;
            do {
                $nomorPengiriman = $npPrefix . str_pad($npSeq, 4, '0', STR_PAD_LEFT);
                $npSeq++;
            } while (DistribusiAset::where('nomor_pengiriman', $nomorPengiriman)->exists());

            foreach ($validated['items'] as $item) {
                $hargaSatuan = isset($item['harga_satuan']) && $item['harga_satuan'] !== ''
                    ? (float) $item['harga_satuan']
                    : 0;

                $gudangId = $item['inventaris_gudang_id'] ?? null;
                $gudangItem = $gudangId ? InventarisGudang::find($gudangId) : null;

                // Jika ada barang dari gudang, potong stok keluar gudang
                if ($gudangItem) {
                    $gudangItem->stok_keluar = (int)$gudangItem->stok_keluar + (int)$item['jumlah'];
                    $gudangItem->save();
                }

                // Jika sarana_prasarana_id tidak ada, buat data barang baru agar relasi sistem tetap utuh
                if (empty($item['sarana_prasarana_id'])) {
                    if ($gudangItem) {
                        // Gunakan data dari gudang
                        $saranaNew = SaranaPrasarana::create([
                            'kode'                  => $gudangItem->kode,
                            'nama_barang'           => $gudangItem->nama_barang,
                            'satuan'                => $gudangItem->satuan ?? 'Unit',
                            'stok_awal'             => $item['jumlah'],
                            'stok_masuk'            => 0,
                            'stok_keluar'           => 0,
                            'nilai_harga_pembelian' => $hargaSatuan,
                            'nilai_harga_sekarang'  => $hargaSatuan,
                            'kondisi'               => $item['kondisi'] ?? 'Baik',
                            'keterangan'            => 'Distribusi dari Inventaris Gudang' . ($gudangItem->keterangan ? ' - ' . $gudangItem->keterangan : ''),
                            'id_user'               => $user->id,
                            'id_folder'             => $gudangItem->id_folder,
                        ]);
                        $saranaId = $saranaNew->id;
                    } else {
                        if (empty($item['nama_barang'])) {
                            continue; // Skip jika nama barang kosong
                        }

                        // Generate kode otomatis untuk barang baru
                        $kodePrefix = 'BRG-' . date('Ym') . '-';
                        $countBarang = SaranaPrasarana::where('kode', 'like', "{$kodePrefix}%")->count();
                        $kodeSeq = $countBarang + 1;
                        do {
                            $kode = $kodePrefix . str_pad($kodeSeq, 4, '0', STR_PAD_LEFT);
                            $kodeSeq++;
                        } while (SaranaPrasarana::where('kode', $kode)->exists());

                        $saranaNew = SaranaPrasarana::create([
                            'kode'                  => $kode,
                            'nama_barang'           => $item['nama_barang'],
                            'satuan'                => $item['satuan'] ?? 'Unit',
                            'stok_awal'             => $item['jumlah'],
                            'stok_masuk'            => 0,
                            'stok_keluar'           => 0,
                            'nilai_harga_pembelian' => $hargaSatuan,
                            'nilai_harga_sekarang'  => $hargaSatuan,
                            'kondisi'               => $item['kondisi'] ?? 'Baik',
                            'keterangan'            => $item['keterangan'] ?? 'Input manual saat distribusi',
                            'id_user'               => $user->id,
                        ]);

                        $saranaId = $saranaNew->id;
                    }
                } else {
                    $saranaId = $item['sarana_prasarana_id'];
                    $saranaExist = SaranaPrasarana::find($saranaId);
                    if ($hargaSatuan <= 0 && $saranaExist) {
                        $hargaSatuan = (float) ($saranaExist->nilai_harga_pembelian ?? 0);
                    }
                }

                $totalHarga = $hargaSatuan * $item['jumlah'];

                // Generate Nomor Surat Jalan untuk setiap item
                $countThisMonth = DistribusiAset::where('nomor_surat_jalan', 'like', "{$prefix}%")->count();
                $sjSeq = $countThisMonth + 1;
                do {
                    $nomorSuratJalan = $prefix . str_pad($sjSeq, 4, '0', STR_PAD_LEFT);
                    $sjSeq++;
                } while (DistribusiAset::where('nomor_surat_jalan', $nomorSuratJalan)->exists());

                $jenisBarang = $item['jenis_barang'] ?? ($gudangItem ? 'habis_pakai' : 'tidak_habis_pakai');

                $distribusi = DistribusiAset::create([
                    'nomor_surat_jalan'    => $nomorSuratJalan,
                    'nomor_pengiriman'     => $nomorPengiriman,
                    'sarana_prasarana_id'  => $saranaId,
                    'inventaris_gudang_id' => $gudangId,
                    'ruangan_tujuan_id'    => $ruanganTujuanId,
                    'petugas_pengirim_id'  => $user->id,
                    'wakapro_penerima_id'  => $wakapro ? $wakapro->id : null,
                    'jenis_barang'         => $jenisBarang,
                    'jumlah'               => $item['jumlah'],
                    'sisa_unit'            => $item['jumlah'],
                    'harga_satuan'         => $hargaSatuan,
                    'total_harga'          => $totalHarga,
                    'tanggal_kirim'        => Carbon::today(),
                    'status'               => 'menunggu_konfirmasi',
                    'catatan_pengiriman'   => $validated['catatan_pengiriman'] ?? null,
                ]);

                $distribusi->load(['saranaPrasarana', 'inventarisGudang', 'ruanganTujuan.gedung', 'petugasPengirim', 'wakaproPenerima']);
                $results[] = $distribusi;
            }

            // Catat history aktivitas jika model History aktif
            try {
                History::create([
                    'id_user'    => $user->id,
                    'aksi'       => 'Distribusi Bulk Aset',
                    'keterangan' => "Distribusi " . count($results) . " item barang ke workshop.",
                    'tanggal'    => Carbon::now(),
                ]);
            } catch (\Exception $e) {
                // Abaikan jika history opsional
            }

            // Kirim notifikasi terkhususkan HANYA untuk Wakapro workshop penerima
            try {
                $countResults = count($results);
                $namaRuang = Ruangan::find($ruanganTujuanId)?->nama_ruangan ?? 'Workshop';
                $existingDistNotif = Notifikasi::where('tipe', 'distribusi_masuk')
                    ->where('target_ruangan_id', $ruanganTujuanId)
                    ->where('is_read', false)
                    ->first();

                if ($existingDistNotif) {
                    $existingDistNotif->update([
                        'judul' => "Pengiriman Aset Baru ke Workshop",
                        'pesan' => "Petugas {$user->nama_lengkap} menambahkan pengiriman aset ke {$namaRuang}. Terdapat item yang menunggu verifikasi dan BAST.",
                        'updated_at' => Carbon::now(),
                    ]);
                } else {
                    Notifikasi::create([
                        'target_role'       => 'wakapro',
                        'target_user_id'    => $wakapro ? $wakapro->id : null,
                        'target_ruangan_id' => $ruanganTujuanId,
                        'tipe'              => 'distribusi_masuk',
                        'judul'             => "Pengiriman Aset Baru ({$countResults} Item)",
                        'pesan'             => "Petugas {$user->nama_lengkap} mengirimkan {$countResults} item barang ke {$namaRuang}. Silakan periksa fisik barang dan lakukan konfirmasi BAST.",
                        'data'              => [
                            'ruangan_id' => $ruanganTujuanId,
                            'link_url'   => '/wakapro/penerimaan',
                        ],
                        'is_read'           => false,
                    ]);
                }
            } catch (\Exception $e) {
                // Jangan gagalkan transaksi jika notifikasi gagal
            }

            return $results;
        });

        return response()->json([
            'message' => count($distribusiResults) . ' item barang berhasil didistribusikan ke workshop.',
            'data'    => $distribusiResults,
        ], 201);
    }

    /**
     * Pencarian barang untuk autocomplete
     */
    public function searchBarang(Request $request)
    {
        $search = $request->get('q', '');
        $source = $request->get('source', 'all'); // 'all', 'gudang', 'sarpras'
        $results = [];

        // 1. Cari dari Inventaris Gudang jika source adalah 'all' atau 'gudang'
        if ($source === 'all' || $source === 'gudang') {
            $gudangItems = InventarisGudang::where(function ($query) use ($search) {
                $query->where('nama_barang', 'like', "%{$search}%")
                      ->orWhere('kode', 'like', "%{$search}%");
            })
            ->with('folder')
            ->limit(15)
            ->get()
            ->map(function ($item) {
                return [
                    'id'                    => 'gudang_' . $item->id,
                    'source'                => 'gudang',
                    'inventaris_gudang_id'  => $item->id,
                    'sarana_prasarana_id'   => null,
                    'kode'                  => $item->kode,
                    'nama_barang'           => $item->nama_barang,
                    'satuan'                => $item->satuan,
                    'stok_akhir'            => (int) $item->stok_akhir,
                    'kondisi'               => 'Baik',
                    'nilai_harga_pembelian' => 0,
                    'folder_nama'           => $item->folder ? $item->folder->nama_folder : 'Gudang Utama',
                    'jenis_barang'          => 'habis_pakai', // Default barang gudang
                ];
            });

            foreach ($gudangItems as $gi) {
                $results[] = $gi;
            }
        }

        // 2. Cari dari Sarana & Prasarana jika source adalah 'all' atau 'sarpras'
        if ($source === 'all' || $source === 'sarpras') {
            $sarprasItems = SaranaPrasarana::where(function ($query) use ($search) {
                $query->where('nama_barang', 'like', "%{$search}%")
                      ->orWhere('kode', 'like', "%{$search}%");
            })
            ->with('folder')
            ->limit(15)
            ->get()
            ->map(function ($item) {
                return [
                    'id'                    => 'sarpras_' . $item->id,
                    'source'                => 'sarpras',
                    'sarana_prasarana_id'   => $item->id,
                    'inventaris_gudang_id'  => null,
                    'kode'                  => $item->kode,
                    'nama_barang'           => $item->nama_barang,
                    'satuan'                => $item->satuan,
                    'stok_akhir'            => (int) $item->stok_akhir,
                    'kondisi'               => $item->kondisi,
                    'nilai_harga_pembelian' => (float) ($item->nilai_harga_pembelian ?? 0),
                    'folder_nama'           => $item->folder ? $item->folder->nama_folder : null,
                    'jenis_barang'          => 'tidak_habis_pakai', // Default sarpras
                ];
            });

            foreach ($sarprasItems as $si) {
                $results[] = $si;
            }
        }

        return response()->json($results);
    }

    /**
     * Konfirmasi penerimaan aset oleh Wakapro (atau Super Admin)
     */
    public function konfirmasi(Request $request, $id)
    {
        $distribusi = DistribusiAset::findOrFail($id);
        $user = $request->user();

        // Validasi hak akses: Hanya Waka Program workshop penerima yang berhak mengonfirmasi
        if ($user->role !== 'wakapro') {
            return response()->json([
                'message' => 'Hanya Waka Program / Workshop penerima yang berhak mengonfirmasi penerimaan barang. Admin hanya memiliki akses monitoring.',
            ], 403);
        }

        if (!$user->ruangan_id) {
            return response()->json([
                'message' => 'Akun Anda belum terhubung ke ruangan manapun. Hubungi administrator.',
            ], 403);
        }
        if ($distribusi->ruangan_tujuan_id != $user->ruangan_id) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak untuk mengonfirmasi barang ruangan lain.',
            ], 403);
        }

        $validated = $request->validate([
            'aksi'                 => 'required|in:terima,tolak',
            'catatan_penerimaan'   => 'nullable|string',
            'kondisi_diterima'     => 'nullable|in:Baik,Rusak Ringan,Rusak Berat',
            'foto_kerusakan'       => 'nullable|file|image|mimes:jpeg,png,jpg,webp|max:5120',
            'foto_kondisi_wakapro' => 'nullable|file|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($validated['aksi'] === 'terima') {
            $kondisi = $validated['kondisi_diterima'] ?? 'Baik';

            // Jika barang diterima dalam kondisi rusak, wajib menyertakan foto kerusakan
            if (in_array($kondisi, ['Rusak Ringan', 'Rusak Berat'])) {
                if (!$request->hasFile('foto_kerusakan') && !$distribusi->foto_kerusakan) {
                    return response()->json([
                        'message' => 'Wajib mengunggah foto kerusakan saat menerima barang dengan kondisi rusak.',
                        'errors'  => [
                            'foto_kerusakan' => ['Foto barang rusak wajib dilampirkan jika kondisi barang Rusak Ringan atau Rusak Berat.']
                        ]
                    ], 422);
                }
            }

            $fotoKerusakanPath = $distribusi->foto_kerusakan;
            if ($request->hasFile('foto_kerusakan')) {
                if ($fotoKerusakanPath) {
                    $this->deleteFotoKerusakan($fotoKerusakanPath);
                }
                $fotoKerusakanPath = $this->uploadFotoKerusakan($request->file('foto_kerusakan'));
            }

            // Upload foto kondisi wakapro (opsional, bisa untuk barang kondisi apapun)
            $fotoKondisiWakaproPath = $distribusi->foto_kondisi_wakapro;
            if ($request->hasFile('foto_kondisi_wakapro')) {
                $file = $request->file('foto_kondisi_wakapro');
                $filename = 'kondisi_' . $distribusi->id . '_' . time() . '.' . $file->getClientOriginalExtension();
                $fotoKondisiWakaproPath = $file->storeAs('kondisi-wakapro', $filename, 'public');
            }

            // Generate Nomor BAST: BAST-YYYYMM-XXXX
            $prefix = 'BAST-' . date('Ym') . '-';
            $countThisMonth = DistribusiAset::where('nomor_bast', 'like', "{$prefix}%")->count();
            $bastSeq = $countThisMonth + 1;
            do {
                $nomorBast = $prefix . str_pad($bastSeq, 4, '0', STR_PAD_LEFT);
                $bastSeq++;
            } while (DistribusiAset::where('nomor_bast', $nomorBast)->exists());

            $distribusi->update([
                'status'                 => 'diterima',
                'nomor_bast'             => $nomorBast,
                'tanggal_terima'         => Carbon::now(),
                'wakapro_penerima_id'    => $user->id,
                'catatan_penerimaan'     => $validated['catatan_penerimaan'] ?? ($kondisi === 'Baik' ? 'Barang telah diperiksa fisik dan diterima dalam kondisi baik.' : "Barang diterima dalam kondisi {$kondisi}."),
                'foto_kerusakan'         => $fotoKerusakanPath,
                'foto_kondisi_wakapro'   => $fotoKondisiWakaproPath,
            ]);

            // Jika ada perubahan kondisi saat diterima
            $sarana = SaranaPrasarana::find($distribusi->sarana_prasarana_id);
            if ($sarana) {
                $saranaData = ['kondisi' => $kondisi];
                if ($fotoKerusakanPath) {
                    $saranaData['foto_kerusakan'] = $fotoKerusakanPath;
                }
                $sarana->update($saranaData);
            }

            $message = "Aset berhasil diterima dan Berita Acara Serah Terima ({$nomorBast}) telah diterbitkan.";
        } else {
            $distribusi->update([
                'status'             => 'ditolak',
                'tanggal_terima'     => Carbon::now(),
                'catatan_penerimaan' => $validated['catatan_penerimaan'] ?? 'Ditolak saat pemeriksaan fisik di bengkel.',
            ]);

            $message = 'Konfirmasi pengiriman aset ditolak dengan catatan.';
        }

        // Cek sisa aset yang menunggu konfirmasi di ruangan ini; jika 0, tandai notifikasi distribusi masuk sebagai selesai/dibaca
        try {
            $sisaMenunggu = DistribusiAset::where('ruangan_tujuan_id', $distribusi->ruangan_tujuan_id)
                ->where('status', 'menunggu_konfirmasi')
                ->count();

            if ($sisaMenunggu === 0) {
                Notifikasi::where('tipe', 'distribusi_masuk')
                    ->where('target_ruangan_id', $distribusi->ruangan_tujuan_id)
                    ->where('is_read', false)
                    ->update(['is_read' => true]);
            }

            // Notifikasi ke Admin bahwa Wakapro telah memproses serah terima
            $namaBarang = $distribusi->saranaPrasarana?->nama_barang ?? 'Aset';
            $namaRuang  = $distribusi->ruanganTujuan?->nama_ruangan ?? 'Workshop';
            $statusText = $validated['aksi'] === 'terima' ? 'menerima' : 'menolak';

            Notifikasi::create([
                'target_role'        => 'admin',
                'target_user_id'     => null,
                'target_ruangan_id'  => $distribusi->ruangan_tujuan_id,
                'tipe'               => 'konfirmasi_distribusi',
                'judul'              => "Konfirmasi BAST: {$namaBarang}",
                'pesan'              => "Wakapro {$user->nama_lengkap} ({$namaRuang}) telah {$statusText} distribusi aset \"{$namaBarang}\"." . (!empty($validated['catatan_penerimaan']) ? " Catatan: \"{$validated['catatan_penerimaan']}\"" : ""),
                'data'               => [
                    'distribusi_id' => $distribusi->id,
                    'aksi'          => $validated['aksi'],
                    'ruangan_id'    => $distribusi->ruangan_tujuan_id,
                    'link_url'      => '/dashboard/distribusi-aset',
                ],
                'is_read'            => false,
            ]);
        } catch (\Exception $e) {
            // Abaikan agar tidak menggagalkan response
        }

        $distribusi->load(['saranaPrasarana', 'ruanganTujuan.gedung', 'petugasPengirim', 'wakaproPenerima']);

        return response()->json([
            'message' => $message,
            'data'    => $distribusi,
        ]);
    }

    /**
     * Mengambil data terformat untuk cetak Surat Jalan (satu item)
     */
    public function cetakSuratJalan($id)
    {
        $distribusi = DistribusiAset::with([
            'saranaPrasarana.folder',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima',
        ])->findOrFail($id);

        return response()->json($distribusi);
    }

    /**
     * Mengambil data terformat untuk cetak Surat Jalan Bulk (seluruh batch nomor_pengiriman)
     */
    public function cetakSuratJalanBulk($nomorPengiriman)
    {
        $items = DistribusiAset::with([
            'saranaPrasarana.folder',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima',
        ])
        ->where('nomor_pengiriman', $nomorPengiriman)
        ->latest('id')
        ->get();

        if ($items->isEmpty()) {
            return response()->json(['message' => 'Nomor pengiriman tidak ditemukan.'], 404);
        }

        return response()->json([
            'nomor_pengiriman' => $nomorPengiriman,
            'items'            => $items,
        ]);
    }

    /**
     * Mengambil data terformat untuk cetak Berita Acara Serah Terima (BAST)
     */
    public function cetakBast($id)
    {
        $distribusi = DistribusiAset::with([
            'saranaPrasarana.folder',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima',
        ])->findOrFail($id);

        // Ambil data Wakasek Sarpras untuk tanda tangan mengetahui
        $wakasek = User::where('role', 'wakasek')->where('status', true)->first();

        return response()->json([
            'distribusi' => $distribusi,
            'wakasek'    => $wakasek,
        ]);
    }

    /**
     * Statistik Operasional Khusus Petugas Input (Dashboard KPI)
     */
    public function statsPetugas(Request $request)
    {
        $now = Carbon::now();

        $totalDiinput = SaranaPrasarana::count();
        $inputBulanIni = SaranaPrasarana::whereMonth('created_at', $now->month)
            ->whereYear('created_at', $now->year)
            ->count();

        $menungguKonfirmasi = DistribusiAset::where('status', 'menunggu_konfirmasi')->count();
        $selesaiSerahTerima = DistribusiAset::where('status', 'diterima')->count();

        // 5 Pengiriman Terakhir (Live Tracker)
        $distribusiTerbaru = DistribusiAset::with([
            'saranaPrasarana',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima'
        ])
        ->latest('tanggal_kirim')
        ->latest('id')
        ->take(5)
        ->get();

        // 5 Aset Terakhir yang Diinput
        $inputTerbaru = SaranaPrasarana::latest('id')
            ->take(5)
            ->get();

        // 5 Aset Termahal
        $inputTermahal = SaranaPrasarana::orderBy('nilai_harga_pembelian', 'desc')
            ->orderBy('id', 'desc')
            ->take(5)
            ->get();

        // Sebaran Aset per Bengkel / Ruangan
        $sebaranBengkel = Ruangan::where('jenis', 'workshop')
            ->orWhere('nama_ruangan', 'like', '%Bengkel%')
            ->orWhere('nama_ruangan', 'like', '%Lab%')
            ->take(6)
            ->get()
            ->map(function ($r) {
                $count = DistribusiAset::where('ruangan_tujuan_id', $r->id)->sum('jumlah');
                return [
                    'nama_ruangan' => $r->nama_ruangan,
                    'total_aset'   => (int) $count,
                ];
            });

        return response()->json([
            'total_diinput'        => $totalDiinput,
            'input_bulan_ini'      => $inputBulanIni,
            'menunggu_konfirmasi'  => $menungguKonfirmasi,
            'selesai_serah_terima' => $selesaiSerahTerima,
            'distribusi_terbaru'   => $distribusiTerbaru,
            'input_terbaru'        => $inputTerbaru,
            'input_termahal'       => $inputTermahal,
            'sebaran_bengkel'      => $sebaranBengkel,
        ]);
    }

    /**
     * Statistik Khusus Dashboard Wakapro (Kepala Workshop / Bengkel Jurusan)
     */
    public function statsWakapro(Request $request)
    {
        $user = $request->user();
        $ruanganId = $user ? $user->ruangan_id : null;

        // Jika ruangan belum diassign, kembalikan empty stats — jangan fallback ke workshop lain
        if (!$ruanganId) {
            return response()->json([
                'ruangan'             => null,
                'total_unit'          => 0,
                'total_item_jenis'    => 0,
                'kondisi_baik'        => 0,
                'kondisi_rusak'       => 0,
                'menunggu_konfirmasi' => 0,
                'menunggu_list'       => [],
                'aset_list'           => [],
                'distribusi_terbaru'  => [],
                'warning'             => 'Akun Anda belum terhubung ke ruangan manapun. Hubungi administrator.',
            ]);
        }

        $ruangan = Ruangan::with('gedung')->find($ruanganId);
        $semuaDistribusi = DistribusiAset::with([
            'saranaPrasarana',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima'
        ])
        ->where('ruangan_tujuan_id', $ruanganId)
        ->latest('tanggal_kirim')
        ->latest('id')
        ->get();

        // Distribusi yang sudah diterima (fisik aktif di bengkel)
        $diterima = $semuaDistribusi->where('status', 'diterima');
        
        // Distribusi yang masih menunggu verifikasi fisik Wakapro
        $menunggu = $semuaDistribusi->where('status', 'menunggu_konfirmasi');

        // Total unit fisik di bengkel
        $totalUnit = (int) $diterima->sum('jumlah');
        $totalItemJenis = $diterima->pluck('sarana_prasarana_id')->unique()->count();

        // Hitung total nilai aset dan kondisi berdasarkan sarana_prasarana yang diterima
        $totalNilaiAset = 0;
        $kondisiBaik = 0;
        $kondisiRusak = 0;
        foreach ($diterima as $dist) {
            $harga = (float) ($dist->total_harga ?: ($dist->jumlah * ($dist->harga_satuan ?: ($dist->saranaPrasarana?->nilai_harga_pembelian ?? 0))));
            $totalNilaiAset += $harga;

            $kondisi = $dist->saranaPrasarana?->kondisi ?? 'Baik';
            $isRusak = in_array($kondisi, ['Rusak Ringan', 'Rusak Berat', 'Tidak Layak Pakai'])
                || stripos($kondisi, 'rusak') !== false
                || stripos($kondisi, 'tidak layak') !== false;
            if ($isRusak) {
                $kondisiRusak += (int) $dist->jumlah;
            } else {
                $kondisiBaik += (int) $dist->jumlah;
            }
        }

        return response()->json([
            'ruangan'             => $ruangan,
            'total_unit'          => $totalUnit,
            'total_item_jenis'    => $totalItemJenis,
            'total_nilai_aset'    => $totalNilaiAset,
            'kondisi_baik'        => $kondisiBaik,
            'kondisi_rusak'       => $kondisiRusak,
            'menunggu_konfirmasi' => $menunggu->count(),
            'menunggu_list'       => $menunggu->values(),
            'aset_list'           => $diterima->values(),
            'distribusi_terbaru'  => $semuaDistribusi->take(6)->values(),
        ]);
    }

    /**
     * Inventaris lengkap workshop milik wakapro yang sedang login.
     * Hanya menampilkan aset yang sudah berstatus 'diterima' (sudah BAST)
     * dari distribusi ke ruangan wakapro ini.
     */
    public function inventarisWorkshop(Request $request)
    {
        $user = $request->user();

        $ruanganId = $request->query('ruangan_id');
        if (!$ruanganId || !in_array($user->role, ['super_admin', 'petugas', 'wakasek'])) {
            $ruanganId = $user->ruangan_id;
        }

        if (!$ruanganId) {
            return response()->json([
                'ruangan'  => null,
                'items'    => [],
                'summary'  => ['total_unit' => 0, 'total_jenis' => 0, 'total_nilai' => 0, 'kondisi_baik' => 0, 'kondisi_rusak' => 0],
                'warning'  => 'Ruangan belum dipilih atau akun Anda belum terhubung ke ruangan manapun.',
            ]);
        }

        $ruangan = Ruangan::with('gedung')->find($ruanganId);

        $query = DistribusiAset::with([
            'saranaPrasarana',
            'inventarisGudang',
            'petugasPengirim',
            'wakaproPenerima',
            'riwayatPemakaian.user',
        ])
        ->where('ruangan_tujuan_id', $ruanganId)
        ->where('status', 'diterima'); // Hanya yang sudah diterima via BAST

        // Sembunyikan aset yang sedang aktif dalam proses servis (Menunggu Persetujuan atau Proses).
        // Barang yang sedang diservis otomatis pindah ke modul Servis & Perbaikan Wakapro.
        if (!$request->boolean('include_servis')) {
            $inServisIds = \App\Models\Servis::whereIn('status', ['Menunggu Persetujuan', 'Proses'])
                ->whereNotNull('sarana_prasarana_id')
                ->pluck('sarana_prasarana_id')
                ->toArray();

            if (!empty($inServisIds)) {
                $query->whereNotIn('sarana_prasarana_id', $inServisIds);
            }
        }

        // Filter kondisi
        if ($request->filled('kondisi')) {
            $query->whereHas('saranaPrasarana', function ($q) use ($request) {
                $q->where('kondisi', $request->kondisi);
            });
        }

        // Pencarian
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('saranaPrasarana', function ($sq) use ($search) {
                    $sq->where('nama_barang', 'like', "%{$search}%")
                      ->orWhere('kode', 'like', "%{$search}%");
                })
                ->orWhereHas('inventarisGudang', function ($gq) use ($search) {
                    $gq->where('nama_barang', 'like', "%{$search}%")
                      ->orWhere('kode', 'like', "%{$search}%");
                });
            });
        }

        $items = $query->latest('tanggal_terima')->latest('id')->get();

        // Hitung summary
        $totalUnit   = 0;
        $totalJenis  = $items->pluck('sarana_prasarana_id')->unique()->count();
        $totalNilai  = 0;
        $kondisiBaik = 0;
        $kondisiRusak = 0;
        foreach ($items as $item) {
            $unit = $item->sisa_unit !== null ? (int) $item->sisa_unit : (int) $item->jumlah;
            $totalUnit += $unit;

            $harga = (float) ($item->total_harga ?: ($item->jumlah * ($item->harga_satuan ?: ($item->saranaPrasarana?->nilai_harga_pembelian ?? 0))));
            $totalNilai += $harga;

            $k = $item->saranaPrasarana?->kondisi ?? 'Baik';
            $isRusak = in_array($k, ['Rusak Ringan', 'Rusak Berat', 'Tidak Layak Pakai'])
                || stripos($k, 'rusak') !== false
                || stripos($k, 'tidak layak') !== false;
            if ($isRusak) {
                $kondisiRusak += $unit;
            } else {
                $kondisiBaik += $unit;
            }
        }

        return response()->json([
            'ruangan' => $ruangan,
            'items'   => $items->values(),
            'summary' => [
                'total_unit'   => $totalUnit,
                'total_jenis'  => $totalJenis,
                'total_nilai'  => $totalNilai,
                'kondisi_baik' => $kondisiBaik,
                'kondisi_rusak'=> $kondisiRusak,
            ],
        ]);
    }

    /**
     * Wakapro mencatat pemakaian barang habis pakai di workshop
     */
    public function pakaiBarang(Request $request, $id)
    {
        $user = $request->user();
        $distribusi = DistribusiAset::with(['saranaPrasarana', 'inventarisGudang'])->findOrFail($id);

        if ($user->role === 'wakapro') {
            if (!$user->ruangan_id || $distribusi->ruangan_tujuan_id != $user->ruangan_id) {
                return response()->json([
                    'message' => 'Anda tidak memiliki hak akses untuk mengubah unit di workshop ini.',
                ], 403);
            }
        } elseif (!in_array($user->role, ['super_admin', 'petugas'])) {
            return response()->json([
                'message' => 'Akses ditolak.',
            ], 403);
        }

        if ($distribusi->status !== 'diterima') {
            return response()->json([
                'message' => 'Barang belum diterima melalui BAST.',
            ], 422);
        }

        if ($distribusi->jenis_barang !== 'habis_pakai') {
            return response()->json([
                'message' => 'Hanya barang dengan tipe "Habis Pakai" yang unitnya dapat dikurangi/dipakai langsung.',
            ], 422);
        }

        $sisaSaatIni = $distribusi->sisa_unit !== null ? (int)$distribusi->sisa_unit : (int)$distribusi->jumlah;

        if ($sisaSaatIni <= 0) {
            return response()->json([
                'message' => 'Stok unit barang ini sudah habis (0).',
            ], 422);
        }

        $validated = $request->validate([
            'jumlah_pakai'      => "required|integer|min:1|max:{$sisaSaatIni}",
            'tanggal_pemakaian' => 'nullable|date',
            'keperluan'         => 'nullable|string|max:500',
        ], [
            'jumlah_pakai.max' => "Jumlah pemakaian tidak boleh melebihi sisa unit yang tersedia ({$sisaSaatIni}).",
        ]);

        $jumlahPakai = (int) $validated['jumlah_pakai'];
        $sisaSetelahnya = $sisaSaatIni - $jumlahPakai;
        $tanggalPemakaian = $validated['tanggal_pemakaian'] ?? Carbon::today();
        $keperluan = $validated['keperluan'] ?? 'Pemakaian workshop';

        DB::transaction(function () use ($distribusi, $user, $jumlahPakai, $sisaSaatIni, $sisaSetelahnya, $tanggalPemakaian, $keperluan) {
            $distribusi->update([
                'sisa_unit' => $sisaSetelahnya,
            ]);

            \App\Models\RiwayatPemakaianBarang::create([
                'distribusi_aset_id' => $distribusi->id,
                'user_id'            => $user->id,
                'jumlah_pakai'       => $jumlahPakai,
                'sisa_sebelumnya'    => $sisaSaatIni,
                'sisa_setelahnya'    => $sisaSetelahnya,
                'tanggal_pemakaian'  => $tanggalPemakaian,
                'keperluan'          => $keperluan,
            ]);
        });

        $namaBarang = $distribusi->inventarisGudang?->nama_barang 
            ?? $distribusi->saranaPrasarana?->nama_barang 
            ?? 'Barang';

        return response()->json([
            'message' => "Berhasil mencatat pemakaian {$jumlahPakai} unit {$namaBarang}. Sisa unit sekarang: {$sisaSetelahnya}.",
            'data'    => $distribusi->fresh(['saranaPrasarana', 'inventarisGudang', 'riwayatPemakaian.user']),
        ]);
    }

    /**
     * Tampilkan riwayat pemakaian barang habis pakai
     */
    public function getRiwayatPemakaian($id)
    {
        $distribusi = DistribusiAset::findOrFail($id);
        $riwayat = \App\Models\RiwayatPemakaianBarang::with('user')
            ->where('distribusi_aset_id', $distribusi->id)
            ->latest('tanggal_pemakaian')
            ->latest('id')
            ->get();

        return response()->json([
            'distribusi_id' => $distribusi->id,
            'riwayat'       => $riwayat,
        ]);
    }

    /**
     * Wakapro update kondisi aset di inventaris workshop mereka
     * (untuk laporan kerusakan/service)
     */
    public function updateKondisiInventaris(Request $request, $id)
    {
        $user = $request->user();
        
        // Cari distribusi item
        $distribusi = DistribusiAset::with(['saranaPrasarana', 'ruanganTujuan.gedung'])->findOrFail($id);
        
        // Validasi: Hanya wakapro yang punya ruangan ini yang bisa update
        if ($user->role === 'wakapro') {
            if (!$user->ruangan_id || $distribusi->ruangan_tujuan_id != $user->ruangan_id) {
                return response()->json([
                    'message' => 'Anda tidak memiliki akses untuk mengubah kondisi aset ini.'
                ], 403);
            }
        }
        
        $validated = $request->validate([
            'kondisi' => 'required|in:Baik,Cukup Baik,Rusak Ringan,Rusak Berat,Tidak Layak Pakai',
            'catatan' => 'nullable|string|max:500',
        ]);
        
        // Update kondisi di sarana_prasarana (sumber data)
        if ($distribusi->saranaPrasarana) {
            $oldKondisi = $distribusi->saranaPrasarana->kondisi;
            $distribusi->saranaPrasarana->update([
                'kondisi' => $validated['kondisi'],
                'keterangan' => $validated['catatan'] ?? $distribusi->saranaPrasarana->keterangan,
            ]);
            
            // Log history (using correct History model fields)
            try {
                History::create([
                    'id_user' => $user->id,
                    'aksi' => 'Update Kondisi Aset',
                    'keterangan' => "Wakapro {$user->nama_lengkap} mengubah kondisi aset {$distribusi->saranaPrasarana->nama_barang} dari {$oldKondisi} menjadi {$validated['kondisi']}",
                    'tanggal' => Carbon::now(),
                ]);
            } catch (\Exception $e) {
                // History logging is optional, don't fail the request if it errors
            }

            // Notifikasi ke Admin jika aset minimal mengalami Kerusakan Ringan
            $isDamaged = in_array($validated['kondisi'], ['Rusak Ringan', 'Rusak Berat', 'Tidak Layak Pakai'])
                || stripos($validated['kondisi'], 'rusak') !== false
                || stripos($validated['kondisi'], 'tidak layak') !== false;

            if ($isDamaged) {
                try {
                    $namaBarang  = $distribusi->saranaPrasarana->nama_barang ?? 'Barang Workshop';
                    $namaRuangan = $distribusi->ruanganTujuan?->nama_ruangan ?? 'Workshop';
                    $namaGedung  = $distribusi->ruanganTujuan?->gedung?->nama_gedung ?? null;
                    $pelapor     = $user ? $user->nama_lengkap : 'Wakapro';

                    // Cek apakah sudah ada notifikasi kerusakan yang belum dibaca untuk aset/distribusi ini agar tidak dobel / menumpuk
                    $existingNotif = Notifikasi::where('tipe', 'kerusakan_aset_workshop')
                        ->where('is_read', false)
                        ->where('target_role', 'admin')
                        ->where(function ($q) use ($distribusi) {
                            $q->where('data->distribusi_id', $distribusi->id)
                              ->orWhere('data->sarana_prasarana_id', $distribusi->sarana_prasarana_id);
                        })
                        ->first();

                    $notifPayload = [
                        'target_role'        => 'admin',
                        'target_user_id'     => null,
                        'target_ruangan_id'  => $distribusi->ruangan_tujuan_id,
                        'tipe'               => 'kerusakan_aset_workshop',
                        'judul'              => "Laporan Kerusakan Aset: {$namaBarang}",
                        'pesan'              => "Wakapro {$pelapor} melaporkan aset \"{$namaBarang}\" di {$namaRuangan} dalam kondisi \"{$validated['kondisi']}\"" . (!empty($validated['catatan']) ? ": \"{$validated['catatan']}\"" : "."),
                        'data'               => [
                            'distribusi_id'       => $distribusi->id,
                            'sarana_prasarana_id' => $distribusi->sarana_prasarana_id,
                            'nama_barang'         => $namaBarang,
                            'kode_barang'         => $distribusi->saranaPrasarana->kode ?? '-',
                            'kondisi'             => $validated['kondisi'],
                            'catatan'             => $validated['catatan'] ?? null,
                            'ruangan_id'          => $distribusi->ruangan_tujuan_id,
                            'nama_ruangan'        => $namaRuangan,
                            'nama_gedung'         => $namaGedung,
                            'wakapro_id'          => $user?->id,
                            'wakapro_nama'        => $pelapor,
                            'link_url'            => '/dashboard/kondisi',
                        ],
                        'is_read'            => false,
                    ];

                    if ($existingNotif) {
                        // Perbarui notifikasi lama agar tidak menumpuk dobel
                        $existingNotif->update($notifPayload);
                    } else {
                        Notifikasi::create($notifPayload);
                    }
                } catch (\Exception $e) {
                    // Jangan gagalkan request jika notifikasi gagal disimpan
                }
            } else {
                // Jika kondisi aset sudah kembali "Baik" / tidak rusak, tandai notifikasi kerusakan lama sebagai sudah dibaca / diselesaikan
                try {
                    Notifikasi::where('tipe', 'kerusakan_aset_workshop')
                        ->where('is_read', false)
                        ->where('target_role', 'admin')
                        ->where(function ($q) use ($distribusi) {
                            $q->where('data->distribusi_id', $distribusi->id)
                              ->orWhere('data->sarana_prasarana_id', $distribusi->sarana_prasarana_id);
                        })
                        ->update(['is_read' => true]);
                } catch (\Exception $e) {
                    // abaikan
                }
            }
        }
        
        return response()->json([
            'message' => 'Kondisi aset berhasil diperbarui',
            'data' => $distribusi->fresh(['saranaPrasarana']),
        ]);
    }

    /**
     * Daftar barang / aset yang berada di workshop milik wakapro tertentu (yang sedang login).
     * Digunakan untuk opsi "Pilih Barang" di modul Servis & Perbaikan Wakapro.
     */
    public function pilihBarangWorkshop(Request $request)
    {
        $user = $request->user();

        if (!$user || !$user->ruangan_id) {
            return response()->json([
                'ruangan' => null,
                'items'   => [],
                'warning' => 'Akun Anda belum terhubung ke ruangan workshop manapun. Hubungi administrator.',
            ]);
        }

        $ruangan = Ruangan::with('gedung')->find($user->ruangan_id);

        // Ambil ID sarana prasarana & aset yang sedang aktif dalam proses servis
        $inServisSaranaIds = \App\Models\Servis::whereIn('status', ['Menunggu Persetujuan', 'Proses'])
            ->whereNotNull('sarana_prasarana_id')
            ->pluck('sarana_prasarana_id')
            ->toArray();

        $inServisAsetIds = \App\Models\Servis::whereIn('status', ['Menunggu Persetujuan', 'Proses'])
            ->whereNotNull('id_aset')
            ->pluck('id_aset')
            ->toArray();

        // 1. Sarana Prasarana yang telah diterima via BAST di workshop wakapro ini (yang belum dalam servis)
        $distQuery = DistribusiAset::with(['saranaPrasarana'])
            ->where('ruangan_tujuan_id', $user->ruangan_id)
            ->where('status', 'diterima');

        if (!empty($inServisSaranaIds)) {
            $distQuery->whereNotIn('sarana_prasarana_id', $inServisSaranaIds);
        }

        $distribusiItems = $distQuery->get();

        $saranas = $distribusiItems
            ->pluck('saranaPrasarana')
            ->filter()
            ->unique('id')
            ->values()
            ->map(function ($s) use ($distribusiItems) {
                $totalUnit = (int) $distribusiItems->where('sarana_prasarana_id', $s->id)->sum('jumlah');
                return [
                    'id'                  => $s->id,
                    'sarana_prasarana_id' => $s->id,
                    'id_aset'             => null,
                    'tipe'                => 'sarana_prasarana',
                    'nama_barang'         => $s->nama_barang,
                    'kode'                => $s->kode,
                    'kondisi'             => $s->kondisi ?? 'Baik',
                    'jumlah'              => $totalUnit,
                    'satuan'              => $s->satuan ?? 'Unit',
                    'keterangan'          => $s->keterangan,
                ];
            });

        // 2. Aset fisik di tabel asets jika ada yang ditempatkan di ruangan workshop ini (yang belum dalam servis)
        $asetQuery = \App\Models\Aset::with('kondisi')
            ->where('id_ruangan', $user->ruangan_id);

        if (!empty($inServisAsetIds)) {
            $asetQuery->whereNotIn('id', $inServisAsetIds);
        }

        $asets = $asetQuery->get()
            ->map(function ($a) {
                return [
                    'id'                  => $a->id,
                    'sarana_prasarana_id' => null,
                    'id_aset'             => $a->id,
                    'tipe'                => 'aset',
                    'nama_barang'         => $a->nama_aset,
                    'kode'                => $a->kode_aset,
                    'kondisi'             => $a->kondisi?->nama_kondisi ?? 'Baik',
                    'jumlah'              => $a->jumlah,
                    'satuan'              => $a->satuan ?? 'Unit',
                    'keterangan'          => $a->deskripsi,
                ];
            });

        $items = $saranas->concat($asets)->values();

        return response()->json([
            'ruangan' => $ruangan,
            'items'   => $items,
        ]);
    }

    /**
     * Statistik Khusus Dashboard Wakasek (Monitoring Eksekutif Sarpras & 5 Bengkel)
     */
    public function statsWakasek(Request $request)
    {
        // Mengambil 5 Bengkel Workshop Utama
        $workshops = Ruangan::where('jenis', 'workshop')
            ->orWhere('nama_ruangan', 'like', '%Bengkel%')
            ->orWhere('nama_ruangan', 'like', '%Lab%')
            ->with('gedung')
            ->get();

        $bengkelData = [];
        $totalUnitSemuaBengkel = 0;
        $totalBaikSemua = 0;
        $totalRusakSemua = 0;

        foreach ($workshops as $ws) {
            $wakapro = User::where('ruangan_id', $ws->id)->where('role', 'wakapro')->first();
            $distDiterima = DistribusiAset::where('ruangan_tujuan_id', $ws->id)
                ->where('status', 'diterima')
                ->with('saranaPrasarana')
                ->get();

            $unitCount = (int) $distDiterima->sum('jumlah');
            $baikCount = 0;
            $rusakCount = 0;
            foreach ($distDiterima as $d) {
                $k = $d->saranaPrasarana?->kondisi ?? 'Baik';
                if ($k === 'Baik') $baikCount += (int) $d->jumlah;
                else $rusakCount += (int) $d->jumlah;
            }

            $totalUnitSemuaBengkel += $unitCount;
            $totalBaikSemua += $baikCount;
            $totalRusakSemua += $rusakCount;

            $persenKesiapan = $unitCount > 0 ? round(($baikCount / $unitCount) * 100) : 100;

            $bengkelData[] = [
                'id'              => $ws->id,
                'nama_ruangan'    => $ws->nama_ruangan,
                'kode_ruangan'    => $ws->kode_ruangan,
                'nama_gedung'     => $ws->gedung?->nama_gedung ?? 'Gedung Workshop',
                'wakapro'         => $wakapro ? $wakapro->nama_lengkap : 'Belum Ditugaskan',
                'total_unit'      => $unitCount,
                'kondisi_baik'    => $baikCount,
                'kondisi_rusak'   => $rusakCount,
                'kesiapan_persen' => $persenKesiapan,
            ];
        }

        $totalBastSah = DistribusiAset::where('status', 'diterima')->whereNotNull('nomor_bast')->count();
        $totalSuratJalan = DistribusiAset::count();
        $bastTerbaru = DistribusiAset::with([
            'saranaPrasarana',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima'
        ])
        ->where('status', 'diterima')
        ->whereNotNull('nomor_bast')
        ->latest('tanggal_terima')
        ->take(6)
        ->get();

        return response()->json([
            'total_unit_bengkel' => $totalUnitSemuaBengkel,
            'total_baik'         => $totalBaikSemua,
            'total_rusak'        => $totalRusakSemua,
            'rasio_kelaikan'     => $totalUnitSemuaBengkel > 0 ? round(($totalBaikSemua / $totalUnitSemuaBengkel) * 100) : 100,
            'total_bast_sah'     => $totalBastSah,
            'total_surat_jalan'  => $totalSuratJalan,
            'bengkel_list'       => $bengkelData,
            'bast_terbaru'       => $bastTerbaru,
        ]);
    }

    /**
     * Riwayat penerimaan barang oleh Wakapro (status: diterima atau ditolak).
     * Item dari distribusi bulk (nomor_pengiriman tidak null) dikembalikan
     * sebagai grup; item distribusi single dikembalikan flat seperti biasa.
     */
    public function riwayat(Request $request)
    {
        $user = $request->user();
        $query = DistribusiAset::with([
            'saranaPrasarana',
            'ruanganTujuan.gedung',
            'petugasPengirim',
            'wakaproPenerima',
        ])->whereIn('status', ['diterima', 'ditolak']);

        // Wakapro hanya melihat riwayat milik ruangannya sendiri
        if ($user->role === 'wakapro') {
            if ($user->ruangan_id) {
                $query->where('ruangan_tujuan_id', $user->ruangan_id);
            } else {
                return response()->json([]);
            }
        }

        // Filter opsional berdasarkan status tertentu
        if ($request->filled('status') && in_array($request->status, ['diterima', 'ditolak'])) {
            $query->where('status', $request->status);
        }

        // Filter pencarian — cari juga di nomor_pengiriman
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_surat_jalan', 'like', "%{$search}%")
                  ->orWhere('nomor_bast', 'like', "%{$search}%")
                  ->orWhere('nomor_pengiriman', 'like', "%{$search}%")
                  ->orWhereHas('saranaPrasarana', function ($sq) use ($search) {
                      $sq->where('nama_barang', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  })
                  ->orWhereHas('inventarisGudang', function ($gq) use ($search) {
                      $gq->where('nama_barang', 'like', "%{$search}%")
                         ->orWhere('kode', 'like', "%{$search}%");
                  });
            });
        }

        $items = $query->latest('tanggal_terima')->latest('id')->get();

        // ── Group item bulk, biarkan item single tetap flat ─────────────────
        $grouped = [];
        $seen    = [];   // nomor_pengiriman yang sudah dikumpulkan

        foreach ($items as $item) {
            $np = $item->nomor_pengiriman;

            if ($np) {
                // Item bulk — kumpulkan ke dalam grup
                if (!isset($seen[$np])) {
                    $seen[$np] = count($grouped);
                    $grouped[] = [
                        'type'              => 'bulk',
                        'nomor_pengiriman'  => $np,
                        'tanggal_kirim'     => $item->tanggal_kirim,
                        'tanggal_terima'    => $item->tanggal_terima,
                        'ruangan_tujuan'    => $item->ruanganTujuan,
                        'petugas_pengirim'  => $item->petugasPengirim,
                        'catatan_pengiriman'=> $item->catatan_pengiriman,
                        // Status grup: diterima jika semua diterima, ditolak jika semua ditolak,
                        // sebagian jika campuran
                        'status'            => $item->status,
                        'items'             => [],
                    ];
                }

                $idx = $seen[$np];
                $grouped[$idx]['items'][] = $item;

                // Perbarui status grup
                $statusList = collect($grouped[$idx]['items'])->pluck('status')->unique()->values()->all();
                if (count($statusList) > 1) {
                    $grouped[$idx]['status'] = 'sebagian';
                } else {
                    $grouped[$idx]['status'] = $statusList[0];
                }

                // Ambil tanggal_terima terbaru dalam grup
                if ($item->tanggal_terima && (!$grouped[$idx]['tanggal_terima'] ||
                    $item->tanggal_terima > $grouped[$idx]['tanggal_terima'])) {
                    $grouped[$idx]['tanggal_terima'] = $item->tanggal_terima;
                }
            } else {
                // Item single — masuk sebagai entri individual
                $grouped[] = [
                    'type'  => 'single',
                    'items' => [$item],
                    // convenience fields agar frontend bisa pakai struktur yang sama
                    'nomor_pengiriman'   => null,
                    'tanggal_kirim'      => $item->tanggal_kirim,
                    'tanggal_terima'     => $item->tanggal_terima,
                    'ruangan_tujuan'     => $item->ruanganTujuan,
                    'petugas_pengirim'   => $item->petugasPengirim,
                    'catatan_pengiriman' => $item->catatan_pengiriman,
                    'status'             => $item->status,
                ];
            }
        }

        return response()->json(array_values($grouped));
    }

    /**
     * Upload foto kerusakan ke local public storage.
     */
    private function uploadFotoKerusakan($file): string
    {
        return $file->store('distribusi/kerusakan', 'public');
    }

    /**
     * Hapus foto kerusakan dari local storage.
     */
    private function deleteFotoKerusakan(?string $path): void
    {
        if (empty($path) || filter_var($path, FILTER_VALIDATE_URL)) {
            return;
        }

        $localPath = str_replace('/storage/', '', $path);
        if (Storage::disk('public')->exists($localPath)) {
            Storage::disk('public')->delete($localPath);
        }
    }
}
