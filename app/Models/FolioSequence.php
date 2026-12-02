<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FolioSequence extends Model
{
    protected $fillable = [
        'year',
        'ticket_group',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }

    public static function prefixForGroup(?string $group): string
    {
        return match ($group) {
            'SGC' => 'SGC',
            'GENERO' => 'GEN',
            'INFRAESTRUCTURA' => 'INFRA',
            default => 'TKT',
        };
    }

    /**
     * Genera el siguiente folio anual de forma atómica y segura ante concurrencia.
     * Al cambiar de año, la secuencia inicia automáticamente en 0001 por cada grupo.
     */
    public static function nextFolio(string $ticketGroup, ?int $year = null): string
    {
        $year ??= now()->year;
        $prefix = static::prefixForGroup($ticketGroup);

        return DB::transaction(function () use ($ticketGroup, $year, $prefix) {
            $sequence = static::where('year', $year)
                ->where('ticket_group', $ticketGroup)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                $existingMax = static::maxExistingNumberForYearAndGroup($ticketGroup, $year, $prefix);

                try {
                    $sequence = static::create([
                        'year' => $year,
                        'ticket_group' => $ticketGroup,
                        'last_number' => $existingMax,
                    ]);
                } catch (QueryException) {
                    $sequence = static::where('year', $year)
                        ->where('ticket_group', $ticketGroup)
                        ->lockForUpdate()
                        ->firstOrFail();
                }
            }

            $sequence->last_number = $sequence->last_number + 1;
            $sequence->save();

            return "{$prefix}-{$year}-" . str_pad((string) $sequence->last_number, 4, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Obtiene el número consecutivo máximo ya existente en tickets para ese año y grupo,
     * garantizando continuidad sin colisiones al migrar o iniciar un año.
     */
    protected static function maxExistingNumberForYearAndGroup(string $ticketGroup, int $year, string $prefix): int
    {
        $pattern = "{$prefix}-{$year}-%";

        $folios = Ticket::where('ticket_group', $ticketGroup)
            ->where('folio', 'like', $pattern)
            ->pluck('folio');

        $max = 0;
        foreach ($folios as $folio) {
            $num = (int) Str::afterLast((string) $folio, '-');
            if ($num > $max) {
                $max = $num;
            }
        }

        return $max;
    }
}
