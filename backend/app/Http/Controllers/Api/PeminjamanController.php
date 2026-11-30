<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Peminjaman;
use App\Models\PeminjamanItem;
use App\Models\PengembalianPeminjaman;
use App\Models\Aset;
use App\Models\SaranaPrasarana;
use App\Models\InventarisGudang;
use App\Models\DistribusiAset;
use App\Models\History;
use App\Models\Guru;
use App\Models\Siswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PeminjamanController extends Controller
{
    private function withRelations()
    {
        return ['items.saranaPrasarana.folder', 'items.inventarisGudang.folder', 'items.aset.ruangan', 'items.pengembalians.user:id,nama_lengkap,role', 'pengembalians.user:id,nama_lengkap,role', 'guru', 'siswa'];
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $query = Peminjaman::with($this->withRelations())
            ->orderBy('created_at', 'desc');

        if ($user && $user->role === 'wakapro') {
            if ($user->ruangan_id) {
                $query->where(function ($q) use ($user) {
                    $q->whereHas('items.aset', function ($qa) use ($user) {
                        $qa->where('id_ruangan', $user->ruangan_id);
                    })->orWhereHas('items.saranaPrasarana.distribusiAset', function ($qd) use ($user) {
                        $qd->where('ruangan_tujuan_id', $user->ruangan_id)
                           ->where('status', 'diterima');
                    });
                });
            } else {
                return response()->json([]);
            }
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_peminjam'           => 'required|string|max:255',
            'identitas_peminjam'      => 'nullable|string|max:50',
            'kelas'                   => 'nullable|string|max:100',
            'no_hp'                   => 'nullable|string|max:50',
            'alamat'                  => 'nullable|string',
            'email'                   => 'nullable|email|max:100',
            'guru_id'                 => 'nullable|exists:gurus,id',
            'siswa_id'                => 'nullable|exists:siswas,id',
            'simpan_ke_master'        => 'nullable|boolean',
            'role_peminjam'           => 'required|string|max:100',
            'tanggal_pinjam'          => 'required|date',
            'tanggal_kembali_rencana' => 'nullable|date',
            'keperluan'               => 'nullable|string',
            'status'                  => 'nullable|in:Dipinjam,Dikembalikan Sebagian,Dikembalikan,Terlambat',
            // Items array
            'items'                   => 'required|array|min:1',
            'items.*.sarana_prasarana_id' => 'nullable|exists:sarana_prasaranas,id',
            'items.*.inventaris_gudang_id'=> 'nullable|exists:inventaris_gudangs,id',
            'items.*.id_aset'         => 'nullable|exists:asets,id',
            'items.*.jumlah'          => 'required|integer|min:1',
        ]);

        // Validasi: tiap item harus punya setidaknya satu barang
        foreach ($validated['items'] as $i => $item) {
            if (empty($item['sarana_prasarana_id']) && empty($item['inventaris_gudang_id']) && empty($item['id_aset'])) {
                return response()->json(['message' => "Item ke-" . ($i + 1) . ": barang wajib dipilih."], 422);
            }
        }

        // Auto-simpan ke Master Data jika dicentang
        if (!empty($validated['simpan_ke_master'])) {
            if ($validated['role_peminjam'] === 'Guru') {
                if (empty($validated['guru_id'])) {
                    $guruData = [
                        'nama_lengkap' => $validated['nama_peminjam'],
                        'no_hp'        => $validated['no_hp'] ?? null,
                        'alamat'       => $validated['alamat'] ?? null,
                        'email'        => $validated['email'] ?? null,
                    ];
                    if (!empty($validated['identitas_peminjam'])) {
                        $guru = Guru::firstOrCreate(['nip' => $validated['identitas_peminjam']], $guruData);
                    } else {
                        $guru = Guru::create($guruData);
                    }
                    $validated['guru_id'] = $guru->id;
                }
            } elseif ($validated['role_peminjam'] === 'Siswa') {
                if (empty($validated['siswa_id']) && !empty($validated['identitas_peminjam'])) {
                    $siswa = Siswa::firstOrCreate(
                        ['nis' => $validated['identitas_peminjam']],
                        [
                            'nama_lengkap' => $validated['nama_peminjam'],
                            'kelas'        => $validated['kelas'] ?? null,
                            'no_hp'        => $validated['no_hp'] ?? null,
                            'alamat'       => $validated['alamat'] ?? null,
                            'email'        => $validated['email'] ?? null,
                        ]
                    );
                    $validated['siswa_id'] = $siswa->id;
                }
            }
        }

        $itemsData = $validated['items'];
        unset($validated['simpan_ke_master'], $validated['items']);

        // Wakapro validation (at least one item must be from their workshop)
        $user = $request->user();
        if ($user && $user->role === 'wakapro' && $user->ruangan_id) {
            $valid = false;
            foreach ($itemsData as $item) {
                if (!empty($item['id_aset'])) {
                    $aset = Aset::find($item['id_aset']);
                    if ($aset && (int) $aset->id_ruangan === (int) $user->ruangan_id) {
                        $valid = true; break;
                    }
                } elseif (!empty($item['sarana_prasarana_id'])) {
                    $exists = DistribusiAset::where('sarana_prasarana_id', $item['sarana_prasarana_id'])
                        ->where('ruangan_tujuan_id', $user->ruangan_id)->where('status', 'diterima')->exists();
                    if ($exists) { $valid = true; break; }
                } elseif (!empty($item['inventaris_gudang_id'])) {
                    $exists = DistribusiAset::where('inventaris_gudang_id', $item['inventaris_gudang_id'])
                        ->where('ruangan_tujuan_id', $user->ruangan_id)->where('status', 'diterima')->exists();
                    if ($exists) { $valid = true; break; }
                }
            }
            if (!$valid) {
                return response()->json(['message' => 'Anda hanya dapat meminjamkan barang yang berada di workshop Anda.'], 403);
            }
        }

        $peminjaman = DB::transaction(function () use ($validated, $itemsData, $request) {
            $peminjaman = Peminjaman::create(array_merge($validated, ['status' => $validated['status'] ?? 'Dipinjam']));

            foreach ($itemsData as $item) {
                PeminjamanItem::create([
                    'peminjaman_id'       => $peminjaman->id,
                    'sarana_prasarana_id' => $item['sarana_prasarana_id'] ?? null,
                    'inventaris_gudang_id'=> $item['inventaris_gudang_id'] ?? null,
                    'id_aset'             => $item['id_aset'] ?? null,
                    'jumlah'              => $item['jumlah'],
                    'status'              => 'Dipinjam',
                ]);
            }

            // History: list nama barang
            $namaBarangs = collect($itemsData)->map(function ($item) {
                if (!empty($item['sarana_prasarana_id'])) {
                    return SaranaPrasarana::find($item['sarana_prasarana_id'])?->nama_barang;
                } elseif (!empty($item['inventaris_gudang_id'])) {
                    return InventarisGudang::find($item['inventaris_gudang_id'])?->nama_barang;
                } elseif (!empty($item['id_aset'])) {
                    return Aset::find($item['id_aset'])?->nama_aset;
                }
                return 'Barang';
            })->filter()->implode(', ');

            History::create([
                'id_aset'    => null,
                'id_user'    => $request->user()?->id,
                'aksi'       => 'PEMINJAMAN',
                'keterangan' => "{$namaBarangs} dipinjam oleh {$validated['nama_peminjam']} ({$validated['role_peminjam']}). Keperluan: " . ($validated['keperluan'] ?? '-'),
                'tanggal'    => now(),
            ]);

            return $peminjaman;
        });

        $peminjaman->load($this->withRelations());
        return response()->json($peminjaman, 201);
    }

    public function show($id)
    {
        $peminjaman = Peminjaman::with($this->withRelations())->findOrFail($id);
        return response()->json($peminjaman);
    }

    public function update(Request $request, $id)
    {
        $peminjaman = Peminjaman::findOrFail($id);

        $validated = $request->validate([
            'nama_peminjam'           => 'sometimes|required|string|max:255',
            'identitas_peminjam'      => 'nullable|string|max:50',
            'kelas'                   => 'nullable|string|max:100',
            'no_hp'                   => 'nullable|string|max:50',
            'alamat'                  => 'nullable|string',
            'email'                   => 'nullable|email|max:100',
            'guru_id'                 => 'nullable|exists:gurus,id',
            'siswa_id'                => 'nullable|exists:siswas,id',
            'role_peminjam'           => 'sometimes|required|string|max:100',
            'tanggal_pinjam'          => 'sometimes|required|date',
            'tanggal_kembali_rencana' => 'nullable|date',
            'tanggal_kembali_aktual'  => 'nullable|date',
            'keperluan'               => 'nullable|string',
            'status'                  => 'sometimes|required|in:Dipinjam,Dikembalikan Sebagian,Dikembalikan,Terlambat',
            // Items array (optional on update)
            'items'                   => 'sometimes|array|min:1',
            'items.*.id'              => 'nullable|exists:peminjaman_items,id',
            'items.*.sarana_prasarana_id' => 'nullable|exists:sarana_prasaranas,id',
            'items.*.inventaris_gudang_id'=> 'nullable|exists:inventaris_gudangs,id',
            'items.*.id_aset'         => 'nullable|exists:asets,id',
            'items.*.jumlah'          => 'required_with:items|integer|min:1',
        ]);

        $itemsData = $validated['items'] ?? null;
        unset($validated['items']);

        $statusBerubah = isset($validated['status']) &&
                        $validated['status'] === 'Dikembalikan' &&
                        $peminjaman->status !== 'Dikembalikan';

        if (isset($validated['status']) && $validated['status'] === 'Dikembalikan' && !$peminjaman->tanggal_kembali_aktual) {
            $validated['tanggal_kembali_aktual'] = now()->toDateString();
        }

        DB::transaction(function () use ($peminjaman, $validated, $itemsData, $request, $statusBerubah) {
            $peminjaman->update($validated);

            if ($itemsData !== null) {
                // Sync items: update existing, create new, delete removed
                $existingIds = collect($itemsData)->pluck('id')->filter()->toArray();

                // Delete items not in the new list (but only if they haven't been partially returned)
                PeminjamanItem::where('peminjaman_id', $peminjaman->id)
                    ->whereNotIn('id', $existingIds)
                    ->where('status', 'Dipinjam') // safe to delete only if no returns yet
                    ->whereDoesntHave('pengembalians')
                    ->delete();

                foreach ($itemsData as $item) {
                    if (!empty($item['id'])) {
                        PeminjamanItem::where('id', $item['id'])
                            ->where('peminjaman_id', $peminjaman->id)
                            ->update([
                                'sarana_prasarana_id'  => $item['sarana_prasarana_id'] ?? null,
                                'inventaris_gudang_id' => $item['inventaris_gudang_id'] ?? null,
                                'id_aset'              => $item['id_aset'] ?? null,
                                'jumlah'               => $item['jumlah'],
                            ]);
                    } else {
                        PeminjamanItem::create([
                            'peminjaman_id'       => $peminjaman->id,
                            'sarana_prasarana_id' => $item['sarana_prasarana_id'] ?? null,
                            'inventaris_gudang_id'=> $item['inventaris_gudang_id'] ?? null,
                            'id_aset'             => $item['id_aset'] ?? null,
                            'jumlah'              => $item['jumlah'],
                            'status'              => 'Dipinjam',
                        ]);
                    }
                }
            }

            if ($statusBerubah) {
                History::create([
                    'id_aset'    => null,
                    'id_user'    => $request->user()?->id,
                    'aksi'       => 'PENGEMBALIAN',
                    'keterangan' => "Semua barang dikembalikan oleh {$peminjaman->nama_peminjam} pada " . ($validated['tanggal_kembali_aktual'] ?? now()->toDateString()),
                    'tanggal'    => now(),
                ]);
            }
        });

        $peminjaman->load($this->withRelations());
        return response()->json($peminjaman);
    }

    /**
     * Catat pengembalian barang untuk item tertentu.
     */
    public function kembalikan(Request $request, $id)
    {
        $peminjaman = Peminjaman::with('items.pengembalians')->findOrFail($id);

        $validated = $request->validate([
            'peminjaman_item_id' => 'required|exists:peminjaman_items,id',
            'jumlah_kembali'     => 'required|integer|min:1',
            'tanggal_kembali'    => 'required|date',
            'kondisi'            => 'required|string|in:Baik,Rusak Ringan,Rusak Berat,Hilang',
            'keterangan'         => 'nullable|string',
        ]);

        $item = PeminjamanItem::with('pengembalians', 'saranaPrasarana', 'inventarisGudang', 'aset')
            ->where('peminjaman_id', $peminjaman->id)
            ->findOrFail($validated['peminjaman_item_id']);

        $sudahKembali = (int) $item->pengembalians->sum('jumlah_kembali');
        $sisaPinjam   = max(0, (int) $item->jumlah - $sudahKembali);

        if ($validated['jumlah_kembali'] > $sisaPinjam) {
            return response()->json([
                'message' => "Jumlah yang dikembalikan ({$validated['jumlah_kembali']}) melebihi sisa pinjaman ({$sisaPinjam})."
            ], 422);
        }

        $namaBarang = $item->saranaPrasarana?->nama_barang
            ?? $item->inventarisGudang?->nama_barang
            ?? $item->aset?->nama_aset
            ?? 'Barang';

        DB::transaction(function () use ($peminjaman, $item, $validated, $request, $namaBarang, $sisaPinjam, $sudahKembali) {
            // 1. Simpan pengembalian
            PengembalianPeminjaman::create([
                'peminjaman_id'      => $peminjaman->id,
                'peminjaman_item_id' => $item->id,
                'jumlah_kembali'     => $validated['jumlah_kembali'],
                'tanggal_kembali'    => $validated['tanggal_kembali'],
                'kondisi'            => $validated['kondisi'],
                'keterangan'         => $validated['keterangan'] ?? null,
                'id_user'            => $request->user()?->id,
            ]);

            // 2. Update status item
            $totalKembaliBaru = $sudahKembali + (int) $validated['jumlah_kembali'];
            $itemStatus = $totalKembaliBaru >= (int) $item->jumlah ? 'Dikembalikan' : 'Dikembalikan Sebagian';
            $item->update(['status' => $itemStatus]);

            // 3. Update status peminjaman (berdasarkan semua items)
            $peminjaman->load('items');
            $allDone = $peminjaman->items->every(fn($i) => $i->status === 'Dikembalikan');
            $anyPartial = $peminjaman->items->contains(fn($i) => in_array($i->status, ['Dikembalikan Sebagian', 'Dikembalikan']));
            
            if ($allDone) {
                $peminjaman->status = 'Dikembalikan';
                $peminjaman->tanggal_kembali_aktual = $validated['tanggal_kembali'];
            } elseif ($anyPartial) {
                $peminjaman->status = 'Dikembalikan Sebagian';
            }
            $peminjaman->save();

            // 4. Jika HILANG: kurangi stok
            if ($validated['kondisi'] === 'Hilang') {
                if ($item->sarana_prasarana_id) {
                    $sarana = SaranaPrasarana::find($item->sarana_prasarana_id);
                    if ($sarana) { $sarana->stok_keluar += (int) $validated['jumlah_kembali']; $sarana->save(); }
                } elseif ($item->inventaris_gudang_id) {
                    $gudang = InventarisGudang::find($item->inventaris_gudang_id);
                    if ($gudang) { $gudang->stok_keluar += (int) $validated['jumlah_kembali']; $gudang->save(); }
                } elseif ($item->id_aset) {
                    $aset = Aset::find($item->id_aset);
                    if ($aset) { $aset->jumlah = max(0, (int) $aset->jumlah - (int) $validated['jumlah_kembali']); $aset->save(); }
                }
                History::create([
                    'id_aset'    => $item->id_aset,
                    'id_user'    => $request->user()?->id,
                    'aksi'       => 'BARANG_HILANG',
                    'keterangan' => "{$namaBarang} dinyatakan HILANG saat pengembalian oleh {$peminjaman->nama_peminjam} sejumlah {$validated['jumlah_kembali']} unit.",
                    'tanggal'    => now(),
                ]);
            } else {
                History::create([
                    'id_aset'    => $item->id_aset,
                    'id_user'    => $request->user()?->id,
                    'aksi'       => 'PENGEMBALIAN',
                    'keterangan' => "{$namaBarang} dikembalikan oleh {$peminjaman->nama_peminjam} sejumlah {$validated['jumlah_kembali']} unit dengan kondisi '{$validated['kondisi']}'." . ($validated['keterangan'] ? " Catatan: {$validated['keterangan']}" : ''),
                    'tanggal'    => now(),
                ]);
            }
        });

        $peminjaman->load($this->withRelations());

        return response()->json([
            'status'  => 'success',
            'message' => 'Pengembalian barang berhasil dicatat.',
            'data'    => $peminjaman,
        ]);
    }

    public function destroy($id)
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $peminjaman->delete();
        return response()->json(['message' => 'Data peminjaman berhasil dihapus']);
    }
}
