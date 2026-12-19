<?php
use App\Http\Controllers\PilketosController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/pemilihan-ketua-osis', [PilketosController::class, 'formkode'])->name('pilketos.form-kode');

Route::post('/pemilihan-ketua-osis', [PilketosController::class, 'cekKode'])->middleware('throttle:10,1')->name('pilketos.proses-kode');

Route::get('/pemilihan-ketua-osis/pilih', [PilketosController::class, 'formPilih'])->name('pilketos.form-pilih');

Route::post('/pemilihan-ketua-osis/pilih', [PilketosController::class, 'submitPilih'])->name('pilketos.submit-pilih');

Route::prefix('staf')->middleware('auth')->group(function () {
    Route::get('/pilketos', [PilketosController::class, 'adminIndex'])
        ->name('staf.pilketos.index');

    Route::post('/pilketos', [PilketosController::class, 'storePaslon'])
        ->name('staf.pilketos.store');

    // Route statis dulu, baru {pilketos}, supaya "kode" tidak tertangkap sebagai id
    Route::post('/pilketos/kode', [PilketosController::class, 'generateKodes'])
        ->name('staf.pilketos.generate-kode');

    Route::post('/pilketos/kode-pengganti', [PilketosController::class, 'terbitkanKodePengganti'])
        ->name('staf.pilketos.kode-pengganti');

    Route::post('/pilketos/status', [PilketosController::class, 'togglePemilu'])
        ->name('staf.pilketos.status');

    Route::put('/pilketos/{pilketos}', [PilketosController::class, 'updatePaslon'])
        ->name('staf.pilketos.update');

    Route::delete('/pilketos/{pilketos}', [PilketosController::class, 'destroyPaslon'])
        ->name('staf.pilketos.destroy');

    Route::get('/export-kode', [PilketosController::class, 'exportKode'])
        ->name('staf.pilketos.export-kode');
}); 
