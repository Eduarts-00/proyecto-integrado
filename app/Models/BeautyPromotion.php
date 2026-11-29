<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class BeautyPromotion extends Model
{
    public const DAYS = [
        1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
        5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo',
    ];

    protected $table = 'promocion_belleza';

    public $timestamps = false;

    protected $fillable = ['activa', 'dias'];

    protected function casts(): array
    {
        return ['activa' => 'boolean', 'dias' => 'array'];
    }

    public static function current(): self
    {
        return self::findOrFail(1);
    }

    public function activeOn(?CarbonInterface $date = null): bool
    {
        $day = ($date ?? now())->copy()->setTimezone('America/Santiago')->dayOfWeekIso;

        return $this->activa && in_array($day, $this->dias, true);
    }
}
