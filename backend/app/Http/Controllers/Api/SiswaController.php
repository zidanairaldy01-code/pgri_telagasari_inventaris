<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use Illuminate\Http\Request;

class SiswaController extends Controller
{
    /**
     * Display a listing of siswas with optional search and class filter.
     */
    public function index(Request $request)
    {
        $query = Siswa::query()->withCount('peminjamans')->orderBy('nama_lengkap', 'asc');

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%")
                  ->orWhere('kelas', 'like', "%{$search}%")
                  ->orWhere('no_hp', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kelas')) {
            $query->where('kelas', $request->query('kelas'));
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
            return response()->json(Siswa::orderBy('nama_lengkap')->limit(10)->get());
        }

        $results = Siswa::where('nama_lengkap', 'like', "%{$q}%")
            ->orWhere('nis', 'like', "%{$q}%")
            ->orWhere('kelas', 'like', "%{$q}%")
            ->orderBy('nama_lengkap')
            ->limit(15)
            ->get();

        return response()->json($results);
    }

    /**
     * Store a newly created siswa.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nis'          => 'required|string|max:50|unique:siswas,nis',
            'nama_lengkap' => 'required|string|max:255',
            'kelas'        => 'nullable|string|max:100',
            'alamat'       => 'nullable|string',
            'no_hp'        => 'nullable|string|max:50',
            'email'        => 'nullable|email|max:100',
        ], [
            'nis.required'          => 'NIS siswa wajib diisi.',
            'nis.unique'            => 'NIS tersebut sudah terdaftar.',
            'nama_lengkap.required' => 'Nama lengkap siswa wajib diisi.',
            'email.email'           => 'Format email tidak valid.',
        ]);

        $siswa = Siswa::create($validated);

        return response()->json([
            'message' => 'Data Siswa berhasil ditambahkan.',
            'data'    => $siswa,
        ], 201);
    }

    /**
     * Display the specified siswa.
     */
    public function show($id)
    {
        $siswa = Siswa::with('peminjamans')->findOrFail($id);
        return response()->json($siswa);
    }

    /**
     * Update the specified siswa.
     */
    public function update(Request $request, $id)
    {
        $siswa = Siswa::findOrFail($id);

        $validated = $request->validate([
            'nis'          => 'required|string|max:50|unique:siswas,nis,' . $siswa->id,
            'nama_lengkap' => 'required|string|max:255',
            'kelas'        => 'nullable|string|max:100',
            'alamat'       => 'nullable|string',
            'no_hp'        => 'nullable|string|max:50',
            'email'        => 'nullable|email|max:100',
        ], [
            'nis.required'          => 'NIS siswa wajib diisi.',
            'nis.unique'            => 'NIS tersebut sudah terdaftar.',
            'nama_lengkap.required' => 'Nama lengkap siswa wajib diisi.',
            'email.email'           => 'Format email tidak valid.',
        ]);

        $siswa->update($validated);

        return response()->json([
            'message' => 'Data Siswa berhasil diperbarui.',
            'data'    => $siswa,
        ]);
    }

    /**
     * Remove the specified siswa.
     */
    public function destroy($id)
    {
        $siswa = Siswa::findOrFail($id);
        $siswa->delete();

        return response()->json([
            'message' => 'Data Siswa berhasil dihapus.',
        ]);
    }
}
