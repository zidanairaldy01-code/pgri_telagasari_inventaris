<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ruangan;
use Illuminate\Http\Request;

class RuanganController extends Controller
{
    public function index(Request $request)
    {
        $query = Ruangan::with(['gedung'])
            ->withCount('asets')
            ->withSum('asets as total_harga_aset', \DB::raw('jumlah * COALESCE(harga_perolehan, 0)'));

        if ($request->filled('jenis')) {
            $jenis = $request->query('jenis');
            if ($jenis === 'workshop') {
                $query->where(function ($q) {
                    $q->whereIn('jenis', ['workshop', 'bengkel'])
                      ->where('nama_ruangan', 'not like', 'Kelas%')
                      ->whereNull('id_kelas');
                });
            } else {
                $query->where('jenis', $jenis);
            }
        }

        if ($request->filled('id_gedung')) {
            $query->where('id_gedung', $request->query('id_gedung'));
        }

        $query->orderBy('nama_ruangan', 'asc');

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_gedung' => 'nullable|exists:gedungs,id',
            'nama_ruangan' => 'required|string|max:255',
            'jenis' => 'nullable|in:gedung,workshop',
            'kode_ruangan' => 'nullable|string|max:50',
            'lantai' => 'nullable|string|max:50',
            'luas_ruangan' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string',
            'foto_ruangan' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);

        if (empty($validated['jenis'])) {
            $validated['jenis'] = !empty($validated['id_gedung']) ? 'gedung' : 'workshop';
        }

        if ($request->hasFile('foto_ruangan')) {
            $validated['foto_ruangan'] = $this->uploadFotoRuangan($request->file('foto_ruangan'));
        }

        $ruangan = Ruangan::create($validated);
        return response()->json($ruangan, 201);
    }

    public function show(string $id)
    {
        $ruangan = Ruangan::with(['gedung', 'asets'])
            ->withCount('asets')
            ->withSum('asets as total_harga_aset', \DB::raw('jumlah * COALESCE(harga_perolehan, 0)'))
            ->findOrFail($id);
        return response()->json($ruangan);
    }

    public function update(Request $request, string $id)
    {
        $ruangan = Ruangan::findOrFail($id);
        
        $validated = $request->validate([
            'id_gedung' => 'nullable|exists:gedungs,id',
            'nama_ruangan' => 'required|string|max:255',
            'jenis' => 'nullable|in:gedung,workshop',
            'kode_ruangan' => 'nullable|string|max:50',
            'lantai' => 'nullable|string|max:50',
            'luas_ruangan' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string',
            'foto_ruangan' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);

        if ($request->hasFile('foto_ruangan')) {
            // Hapus foto lama jika ada
            if ($ruangan->foto_ruangan) {
                $this->deleteFotoRuangan($ruangan->foto_ruangan);
            }
            $validated['foto_ruangan'] = $this->uploadFotoRuangan($request->file('foto_ruangan'));
        }

        $ruangan->update($validated);
        return response()->json($ruangan);
    }

    public function destroy(string $id)
    {
        $ruangan = Ruangan::findOrFail($id);
        if ($ruangan->foto_ruangan) {
            $this->deleteFotoRuangan($ruangan->foto_ruangan);
        }
        $ruangan->delete();
        return response()->json(['message' => 'Ruangan berhasil dihapus']);
    }

    /**
     * Upload foto ruangan ke local public storage.
     */
    private function uploadFotoRuangan($file): string
    {
        $path = $file->store('ruangan', 'public');
        return '/storage/' . $path;
    }

    /**
     * Hapus foto ruangan dari local storage.
     */
    private function deleteFotoRuangan(?string $path): void
    {
        if (empty($path) || filter_var($path, FILTER_VALIDATE_URL)) {
            return;
        }

        $localPath = str_replace('/storage/', '', $path);
        \Storage::disk('public')->delete($localPath);
    }
}
