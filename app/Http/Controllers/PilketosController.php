<?php

namespace App\Http\Controllers;

use App\Models\Pilketos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PilketosController extends Controller
{
    // =====================================================
    // BAGIAN SISWA
    // =====================================================

    // Halaman input kode
    public function formkode(): View
    {
        return view('pilketos.form-kode');
    }

    // Cek kode yang diketik siswa
    public function cekKode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:20'],
        ]);

        // Cek status pemilu DULU sebelum hapus kode.
        // Kalau urutannya terbalik, kode hangus padahal siswa belum sempat memilih.
        if (! $this->pemiluTerbuka()) {
            return back()->withErrors(['kode' => 'Pemilu belum dibuka atau sudah ditutup.']);
        }

        // Huruf kecil dan besar dianggap sama
        $kode = strtoupper(trim($validated['kode']));

        // Langsung hapus, lalu lihat berapa baris yang terhapus.
        // Kalau dua orang kirim kode yang sama bersamaan, hanya satu yang dapat angka 1.
        $terhapus = DB::table('pilketos_kode')->where('kode', $kode)->delete();

        if ($terhapus !== 1) {
            // Pesan sengaja dibuat sama untuk "salah" dan "sudah dipakai",
            // supaya orang tidak bisa menebak kode mana yang masih aktif.
            return back()->withErrors(['kode' => 'Kode salah atau sudah dipakai.']);
        }

        // Ganti ID sesi supaya sesi lama tidak bisa dipakai orang lain
        $request->session()->regenerate();
        $request->session()->put('boleh_memilih', true);

        return redirect()->route('pilketos.form-pilih');
    }

    // Halaman pilih paslon
    public function formPilih(Request $request): View|RedirectResponse
    {
        // Tanpa tanda "boleh_memilih", tidak boleh masuk lewat URL langsung
        if (! $request->session()->get('boleh_memilih')) {
            return redirect()->route('pilketos.form-kode');
        }

        // total_vote sengaja tidak diambil, supaya hasil tidak kelihatan oleh pemilih
        $paslon = Pilketos::query()
            ->orderBy('nomor')
            ->get([
                'id', 'nomor',
                'nama_ketos', 'kelas_ketos',
                'nama_waketos', 'kelas_waketos',
                'visi', 'misi',
                'foto_ketos', 'foto_waketos',
            ]);

        return view('pilketos.form-pilih', compact('paslon'));
    }

    // Simpan pilihan siswa
    public function submitPilih(Request $request): RedirectResponse
    {
        // pull = ambil tanda sekaligus menghapusnya.
        // Jadi kalau tombol diklik dua kali, suara kedua ditolak.
        if (! $request->session()->pull('boleh_memilih')) {
            abort(403);
        }

        $validated = $request->validate([
            'paslon_id' => ['required', 'exists:pilketos,id'],
        ]);

        // increment dikerjakan langsung oleh database (total_vote + 1),
        // jadi aman walau banyak siswa memilih di waktu yang sama.
        Pilketos::whereKey($validated['paslon_id'])->increment('total_vote');

        // Bersihkan sesi supaya siswa berikutnya di komputer yang sama mulai dari nol
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('pilketos.form-kode')
            ->with('success', 'Terima kasih, suara Anda sudah tercatat.');
    }

    // =====================================================
    // BAGIAN ADMIN (prefix /staf)
    // =====================================================

    public function adminIndex(): View
    {
        $paslon = Pilketos::query()->orderBy('nomor')->get();

        return view('pilketos.admin', [
            'paslon'          => $paslon,
            'jumlahKode'      => DB::table('pilketos_kode')->count(),
            'pemiluTerbuka'   => $this->pemiluTerbuka(),
            'kodeBaru'        => session('kode_baru', []),
            // Dua angka ini untuk cek: kode terbit harus = kode sisa + suara masuk
            // (selisihnya = kode yang hangus karena sesi siswa hilang)
            'totalSuara'      => $paslon->sum('total_vote'),
            'totalKodeTerbit' => (int) Cache::get('pilketos_total_kode_terbit', 0),
        ]);
    }

    public function storePaslon(Request $request): RedirectResponse
    {
        if ($this->pemiluTerbuka()) {
            return $this->tolakSaatPemiluBuka();
        }

        $data = $request->validate($this->aturanPaslon());

        // total_vote tidak pernah diambil dari form, jadi admin tidak bisa mengisi suara
        $data['foto_ketos'] = $request->hasFile('foto_ketos')
            ? $this->simpanFoto($request->file('foto_ketos'))
            : null;
        $data['foto_waketos'] = $request->hasFile('foto_waketos')
            ? $this->simpanFoto($request->file('foto_waketos'))
            : null;

        Pilketos::create($data);

        return redirect()
            ->route('staf.pilketos.index')
            ->with('success', 'Paslon berhasil ditambahkan.');
    }

    public function updatePaslon(Request $request, Pilketos $pilketos): RedirectResponse
    {
        if ($this->pemiluTerbuka()) {
            return $this->tolakSaatPemiluBuka();
        }

        $data = $request->validate($this->aturanPaslon($pilketos->id));

        // Kalau tidak upload foto baru, foto lama dibiarkan
        foreach (['foto_ketos', 'foto_waketos'] as $kolom) {
            unset($data[$kolom]);

            if ($request->hasFile($kolom)) {
                $fotoBaru = $this->simpanFoto($request->file($kolom));
                $this->hapusFotoJikaAda($pilketos->{$kolom}); // hapus yang lama
                $data[$kolom] = $fotoBaru;
            }
        }

        $pilketos->update($data);

        return redirect()
            ->route('staf.pilketos.index')
            ->with('success', 'Paslon berhasil diperbarui.');
    }

    public function destroyPaslon(Pilketos $pilketos): RedirectResponse
    {
        // Paslon yang sudah punya suara tidak boleh dihapus, nanti hasil pemilu hilang
        if ($this->pemiluTerbuka() || $pilketos->total_vote > 0) {
            return back()->withErrors([
                'pemilu' => 'Paslon tidak bisa dihapus saat pemilu dibuka atau jika sudah punya suara.',
            ]);
        }

        $this->hapusFotoJikaAda($pilketos->foto_ketos);
        $this->hapusFotoJikaAda($pilketos->foto_waketos);
        $pilketos->delete();

        return redirect()
            ->route('staf.pilketos.index')
            ->with('success', 'Paslon berhasil dihapus.');
    }

    // Buat kode dalam jumlah banyak
    public function generateKodes(Request $request): RedirectResponse
    {
        $jumlah = (int) $request->validate([
            'jumlah' => ['required', 'integer', 'min:1', 'max:500'],
        ])['jumlah'];

        // Kode yang sudah ada dicatat dulu supaya tidak ada yang kembar
        $sudahAda = array_flip(DB::table('pilketos_kode')->pluck('kode')->all());

        $kodeBaru = [];
        $baris = [];
        $sekarang = now();
        $batasPercobaan = $jumlah * 20; // jaga-jaga supaya tidak loop selamanya

        for ($i = 0; $i < $batasPercobaan && count($kodeBaru) < $jumlah; $i++) {
            $kode = $this->generatorKode();

            if (isset($sudahAda[$kode])) {
                continue; // kembar, coba lagi
            }

            $sudahAda[$kode] = true;
            $kodeBaru[] = $kode;
            $baris[] = ['kode' => $kode, 'created_at' => $sekarang, 'updated_at' => $sekarang];
        }

        // Kalau sampai batas percobaan jumlahnya belum cukup, batalkan semua
        if (count($kodeBaru) < $jumlah) {
            return back()->withErrors(['jumlah' => 'Gagal membuat kode unik. Coba jumlah yang lebih kecil.']);
        }

        // Simpan semua sekaligus, di luar loop
        DB::table('pilketos_kode')->insert($baris);

        $this->tambahCounter('pilketos_total_kode_terbit', $jumlah);

        // Dikirim lewat flash supaya adminIndex bisa menampilkan kodenya SEKALI
        return redirect()
            ->route('staf.pilketos.index')
            ->with('kode_baru', $kodeBaru)
            ->with('success', $jumlah . ' kode berhasil dibuat.');
    }

    // Buat 1 kode pengganti (misalnya kertas kode siswa hilang)
    public function terbitkanKodePengganti(): RedirectResponse
    {
        $sudahAda = array_flip(DB::table('pilketos_kode')->pluck('kode')->all());

        $kode = null;
        for ($i = 0; $i < 20; $i++) {
            $calon = $this->generatorKode();
            if (! isset($sudahAda[$calon])) {
                $kode = $calon;
                break;
            }
        }

        if ($kode === null) {
            return back()->withErrors(['kode' => 'Gagal membuat kode pengganti. Coba lagi.']);
        }

        DB::table('pilketos_kode')->insert([
            'kode'       => $kode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->tambahCounter('pilketos_total_kode_terbit', 1);
        $this->tambahCounter('pilketos_kode_pengganti', 1);

        return redirect()
            ->route('staf.pilketos.index')
            ->with('kode_baru', [$kode])
            ->with('success', 'Kode pengganti berhasil dibuat.');
    }

    // Buka/tutup pemilu
    public function togglePemilu(): RedirectResponse
    {
        $sekarangTerbuka = $this->pemiluTerbuka();

        // Mau membuka tapi belum ada paslon? Tolak.
        if (! $sekarangTerbuka && Pilketos::count() === 0) {
            return back()->withErrors(['pemilu' => 'Belum ada paslon. Tambahkan paslon dulu sebelum membuka pemilu.']);
        }

        // forever = status bertahan sampai diganti lagi
        Cache::forever('pilketos_terbuka', ! $sekarangTerbuka);

        return redirect()
            ->route('staf.pilketos.index')
            ->with('success', $sekarangTerbuka ? 'Pemilu ditutup.' : 'Pemilu dibuka.');
    }

    // Unduh kode yang masih tersisa dalam bentuk Excel
    public function exportKode(): StreamedResponse
    {
        // Hanya kode yang masih ada di tabel (belum dipakai siswa)
        return response()->streamDownload(function () {
            $writer = new Writer();
            $writer->openToFile('php://output');

            $writer->addRow(Row::fromValues(['Kode']));

            // cursor = baca satu-satu, hemat memori
            foreach (DB::table('pilketos_kode')->orderBy('kode')->cursor() as $baris) {
                $writer->addRow(Row::fromValues([$baris->kode]));
            }

            $writer->close();
        }, 'kode-pilketos.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // =====================================================
    // FUNGSI BANTU (private)
    // =====================================================

    // Status pemilu. Kalau belum pernah diatur, dianggap TUTUP (lebih aman).
    private function pemiluTerbuka(): bool
    {
        return (bool) Cache::get('pilketos_terbuka', false);
    }

    private function tolakSaatPemiluBuka(): RedirectResponse
    {
        return back()->withErrors([
            'pemilu' => 'Pemilu sedang dibuka, data paslon tidak bisa diubah. Tutup dulu pemilunya.',
        ]);
    }

    // Aturan validasi paslon dipakai di tambah dan ubah, jadi cukup ditulis sekali.
    // $idDiabaikan dipakai saat ubah, supaya nomor milik paslon itu sendiri tidak dianggap kembar.
    private function aturanPaslon(?int $idDiabaikan = null): array
    {
        return [
            'nomor'         => ['required', 'integer', 'min:1', Rule::unique('pilketos', 'nomor')->ignore($idDiabaikan)],
            'nama_ketos'    => ['required', 'string', 'max:100'],
            'kelas_ketos'   => ['required', 'string', 'max:50'],
            'nama_waketos'  => ['required', 'string', 'max:100'],
            'kelas_waketos' => ['required', 'string', 'max:50'],
            'visi'          => ['nullable', 'string', 'max:2000'],
            'misi'          => ['nullable', 'string', 'max:3000'],
            'foto_ketos'    => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'foto_waketos'  => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    // Counter harus dibuat dulu (nilai 0) baru ditambah.
    // Kalau cache memakai database, increment pada key yang belum ada tidak melakukan apa-apa.
    private function tambahCounter(string $key, int $jumlah): void
    {
        Cache::add($key, 0);
        Cache::increment($key, $jumlah);
    }

    // Format kode: XXXX-XXXX.
    // Huruf/angka yang mirip (0, O, 1, I, L) sengaja dibuang supaya tidak salah baca di kertas.
    // Format ingin diganti? Cukup ubah di sini.
    private function generatorKode(): string
    {
        $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($chars) - 1;

        $bagian = function () use ($chars, $max): string {
            $hasil = '';
            // random_int aman untuk kode akses, jangan ganti dengan rand() atau mt_rand()
            for ($i = 0; $i < 4; $i++) {
                $hasil .= $chars[random_int(0, $max)];
            }
            return $hasil;
        };

        return $bagian() . '-' . $bagian();
    }

    // Simpan foto ke storage/app/public/pilketos. Butuh: php artisan storage:link
    private function simpanFoto(UploadedFile $file): string
    {
        return $file->store('pilketos', 'public');
    }

    private function hapusFotoJikaAda(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
