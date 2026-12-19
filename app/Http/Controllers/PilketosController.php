<?php

namespace App\Http\Controllers;

use App\Models\Pilketos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PilketosController extends Controller
{
    /**
     * Tampilkan form input kode undangan.
     * Nama method: formkode (sesuai routes/web.php).
     */
    public function formkode(): View
    {
        return view('pilketos.form-kode');
    }

    /**
     * Cek & klaim kode undangan (satu kali pakai).
     */
    public function cekKode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:20'],
        ]);

        // Cek status pemilu DULU. Alasan: kalau pemilu tutup, kode tidak boleh ikut terhapus
        // (kalau dihapus dulu baru ditolak, siswa kehilangan hak suara tanpa sempat memilih).
        if (Cache::get('pilketos_terbuka', false) === false) {
            return back()
                ->withInput()
                ->withErrors(['kode' => 'Pemilu belum dibuka atau sudah ditutup.']);
        }

        // Normalisasi supaya input "ab-1" dan "AB-1" dianggap sama.
        $kode = strtoupper(trim($validated['kode']));

        // Klaim atomik: DELETE langsung, lolos hanya jika tepat 1 baris terhapus.
        // Alasan: pola "cari dulu lalu hapus" rawan race condition (2 request bisa lolos
        // dengan kode yang sama sebelum salah satunya sempat menghapus).
        $terhapus = DB::table('pilketos_kode')
            ->where('kode', $kode)
            ->delete();

        if ($terhapus !== 1) {
            // Pesan generik: jangan bedakan "salah" vs "sudah dipakai"
            // supaya penyerang tidak bisa enumerasi kode yang masih valid.
            return back()
                ->withInput()
                ->withErrors(['kode' => 'Kode salah atau sudah dipakai.']);
        }

        // Regenerasi session ID setelah autentikasi sukses.
        // Alasan: mitigasi session fixation (penyerang tidak bisa memakai session lama yang sudah disetel).
        $request->session()->regenerate();
        $request->session()->put('boleh_memilih', true);

        return redirect()->route('pilketos.form-pilih');
    }

    /**
     * Tampilkan form pemilihan paslon.
     */
    public function formPilih(Request $request): View|RedirectResponse
    {
        // Guard session: tanpa flag, user tidak boleh lihat halaman pilih.
        // Alasan: mencegah akses langsung lewat URL tanpa klaim kode.
        if (! $request->session()->get('boleh_memilih')) {
            return redirect()->route('pilketos.form-kode');
        }

        // total_vote sengaja tidak diambil ke view.
        // Alasan: hasil suara tidak boleh bocor ke pemilih sebelum/saat memilih.
        $paslon = Pilketos::query()
            ->orderBy('nomor')
            ->get([
                'id',
                'nomor',
                'nama_ketos',
                'kelas_ketos',
                'nama_waketos',
                'kelas_waketos',
                'visi',
                'misi',
                'foto_ketos',
                'foto_waketos',
            ]);

        return view('pilketos.form-pilih', compact('paslon'));
    }

    /**
     * Simpan pilihan suara.
     */
    public function submitPilih(Request $request): RedirectResponse
    {
        // pull() = ambil lalu hapus flag dalam satu langkah.
        // Alasan: satu session hanya boleh submit sekali; refresh/double-submit tidak menambah suara lagi.
        $boleh = $request->session()->pull('boleh_memilih');

        if (! $boleh) {
            abort(403);
        }

        $validated = $request->validate([
            'paslon_id' => ['required', 'exists:pilketos,id'],
        ]);

        // increment di DB, bukan baca-ubah-simpan di PHP.
        // Alasan: aman dari race condition saat banyak siswa memilih bersamaan.
        Pilketos::whereKey($validated['paslon_id'])->increment('total_vote');

        // invalidate() menghancurkan seluruh data session.
        // Alasan: setelah memilih, hak akses harus habis; session lama tidak bisa dipakai ulang.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('pilketos.form-kode')
            ->with('success', 'Terima kasih, suara Anda sudah tercatat.');
    }
}
