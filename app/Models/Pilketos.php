<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
#[Fillable([
    'nomor',
    'nama_ketos',
    'kelas_ketos',
    'nama_waketos',
    'kelas_waketos',
    'visi',
    'misi',
    'foto_ketos',
    'foto_waketos',
])]
class Pilketos extends Model
{
    protected $table = 'pilketos';

    public const CACHE_STATUS_KEY = 'pilketos.pemilu_dibuka';
    public const SESSION_AKSES_KEY = 'pilketos.akses';

    protected function casts(): array
    {
        return [
            'nomor' => 'integer',
            'total_vote' => 'integer',
        ];
    }
    public static function GenerateKode(int $id): string
    {
        $chars ='ABCDEFGHIJKLMNOPQRSTUVWXYZ2345789';
        $max = strlen($chars) - 1;

        $random ='';
        for ($i = 0; $i < 3; $i++) {
            $random .= $chars[random_int(0, $max)];
        }

        $detik =time();

        return $id."-".$random."-".$detik;
    }
     public static function pemiluDibuka(): bool
    {
        return (bool) Cache::get(self::CACHE_STATUS_KEY, false);
    }

    public static function bukaPemilu(): void
    {
        Cache::forever(self::CACHE_STATUS_KEY, true);
    }

    public static function tutupPemilu(): void
    {
        Cache::forever(self::CACHE_STATUS_KEY, false);
    }
}
