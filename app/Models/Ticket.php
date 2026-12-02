<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Enums\RolesEnum;
use App\Observers\TicketObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

#[ObservedBy(TicketObserver::class)]
class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'folio',
        'reporter_id',
        'ticket_group',
        'status_id',
        'assigned_to_id', // <--- Añadido para permitir la asignación
    ];

    // Lógica para generar el Folio Automático
    protected static function booted()
    {
        static::creating(function ($ticket) {
            if (empty($ticket->folio)) {
                $year = $ticket->created_at?->year ?? now()->year;
                $ticket->folio = FolioSequence::nextFolio(
                    (string) $ticket->ticket_group,
                    $year
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'id'             => 'integer',
            'reporter_id'    => 'integer',
            'status_id'      => 'integer',
            'assigned_to_id' => 'integer', // <--- Añadido al cast
        ];
    }

    /**
     * El Responsable del área que está atendiendo el ticket.
     * Se usa 'assigned_to_id' porque así se llama en tu migración.
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    // El usuario que reportó el ticket
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function ticketSgcDetail(): HasOne
    {
        return $this->hasOne(TicketSgcDetail::class);
    }

    public function ticketInfraDetail(): HasOne
    {
        return $this->hasOne(TicketInfraDetail::class);
    }

    public function ticketGenderDetail(): HasOne
    {
        return $this->hasOne(TicketGenderDetail::class);
    }

    public function ticketComments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function ticketAttachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function ticketHistories(): HasMany
    {
        return $this->hasMany(TicketHistory::class);
    }

    /**
     * Filtra tickets por año usando rango de fechas compatible con SQLite, MySQL, Postgres y Oracle.
     */
    public function scopeForYear(Builder $query, int $year): Builder
    {
        $start = Carbon::create($year, 1, 1)->startOfYear();
        $end = Carbon::create($year, 12, 31)->endOfYear();

        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * Filtra tickets según el rol y campus asignados al usuario.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RolesEnum::SUPER_ADMIN->value, RolesEnum::ADMIN->value])) {
            return $query;
        }

        $campusIds = $user->campuses->pluck('id');

        if ($user->hasRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value)) {
            return $query
                ->where('ticket_group', 'INFRAESTRUCTURA')
                ->whereHas('ticketInfraDetail', fn ($q) => $q->whereIn('campus_id', $campusIds));
        }

        if ($user->hasRole(RolesEnum::RESPONSABLE_SGC->value)) {
            return $query
                ->where('ticket_group', 'SGC')
                ->whereHas('ticketSgcDetail', function ($q) use ($campusIds) {
                    $q->where(function ($sub) use ($campusIds) {
                        $sub->whereHas('department', fn ($d) => $d->whereIn('campus_id', $campusIds))
                            ->orWhereHas('academicDivision', fn ($d) => $d->whereIn('campus_id', $campusIds));
                    });
                });
        }

        if ($user->hasRole(RolesEnum::RESPONSABLE_GENERO->value)) {
            return $query
                ->where('ticket_group', 'GENERO')
                ->whereHas('ticketGenderDetail', function ($q) use ($campusIds) {
                    $q->where(function ($sub) use ($campusIds) {
                        $sub->whereHas('department', fn ($d) => $d->whereIn('campus_id', $campusIds))
                            ->orWhereHas('academicDivision', fn ($d) => $d->whereIn('campus_id', $campusIds))
                            ->orWhereIn('campus_id', $campusIds);
                    });
                });
        }

        return $query->where('reporter_id', $user->id);
    }

    /**
     * Devuelve los años disponibles con tickets registrados (incluyendo el año actual), ordenados descendentemente.
     *
     * @return array<int, string>
     */
    public static function availableYears(): array
    {
        $years = static::query()
            ->select('created_at')
            ->get()
            ->map(fn ($ticket) => $ticket->created_at?->year)
            ->filter()
            ->push(now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        return $years->mapWithKeys(fn (int $year) => [$year => (string) $year])->all();
    }
}
