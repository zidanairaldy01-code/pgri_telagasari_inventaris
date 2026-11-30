<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use Illuminate\Http\Request;

class GuruController extends Controller
{
    /**
     * Display a listing of gurus with optional search.
     */
    public function index(Request $request)
    {
        $query = Guru::query()->withCount('peminjamans')->orderBy('nama_lengkap', 'asc');

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%")
                  ->orWhere('no_hp', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->query('all') === 'true' || $request->query('paginate') === 'false') {
            return response()->json($query->get());
        }

        return response()->json($query->paginate($request->input('per_page', 25)));
    }

    /**
     * Fast search endpoint for autocomplete in peminjaman form.
     */
    public function search(Request $request)
    {
        $q = $request->query('q', '');
        if (trim($q) === '') {
            return response()->json(Guru::orderBy('nama_lengkap')->limit(10)->get());
        }

        $results = Guru::where('nama_lengkap', 'like', "%{$q}%")
            ->orWhere('nip', 'like', "%{$q}%")
            ->orderBy('nama_lengkap')
            ->limit(15)
            ->get();

        return response()->json($results);
    }

    /**
     * Store a newly created guru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nip'          => 'nullable|string|max:50|unique:gurus,nip',
            'nama_lengkap' => 'required|string|max:255',
            'alamat'       => 'nullable|string',
            'no_hp'        => 'nullable|string|max:50',
            'email'        => 'nullable|email|max:100',
        ], [
            'nip.unique'            => 'NIP tersebut sudah terdaftar.',
            'nama_lengkap.required' => 'Nama lengkap guru wajib diisi.',
            'email.email'           => 'Format email tidak valid.',
        ]);

        $guru = Guru::create($validated);

        return response()->json([
            'message' => 'Data Guru berhasil ditambahkan.',
            'data'    => $guru,
        ], 201);
    }

    /**
     * Display the specified guru.
     */
    public function show($id)
    {
        $guru = Guru::with('peminjamans')->findOrFail($id);
        return response()->json($guru);
    }

    /**
     * Update the specified guru.
     */
    public function update(Request $request, $id)
    {
        $guru = Guru::findOrFail($id);

        $validated = $request->validate([
            'nip'          => 'nullable|string|max:50|unique:gurus,nip,' . $guru->id,
            'nama_lengkap' => 'required|string|max:255',
            'alamat'       => 'nullable|string',
            'no_hp'        => 'nullable|string|max:50',
            'email'        => 'nullable|email|max:100',
        ], [
            'nip.unique'            => 'NIP tersebut sudah terdaftar.',
            'nama_lengkap.required' => 'Nama lengkap guru wajib diisi.',
            'email.email'           => 'Format email tidak valid.',
        ]);

        $guru->update($validated);

        return response()->json([
            'message' => 'Data Guru berhasil diperbarui.',
            'data'    => $guru,
        ]);
    }

    /**
     * Remove the specified guru.
     */
    public function destroy($id)
    {
        $guru = Guru::findOrFail($id);
        $guru->delete();

        return response()->json([
            'message' => 'Data Guru berhasil dihapus.',
        ]);
    }
}
