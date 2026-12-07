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
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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
     * Filtra tickets para informes/estadísticas agregadas (sin exponer expedientes individuales).
     * Super Admin, Admin y Directivo acceden a los totales globales del sistema.
     */
    public function scopeForReports(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(RolesEnum::globalReportRoles())) {
            return $query;
        }

        return $this->scopeVisibleTo($query, $user);
    }

    /**
     * Filtra expedientes visibles según el rol, el campus asignado y el aislamiento
     * estricto de confidencialidad para denuncias de Género.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $campusIds = $user->campuses()->pluck('campuses.id');
        $isSuperAdmin = $user->hasRole(RolesEnum::SUPER_ADMIN->value);
        $isRespInfra = $user->hasRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value);
        $isRespSgc = $user->hasRole(RolesEnum::RESPONSABLE_SGC->value);
        $isRespGenero = $user->hasRole(RolesEnum::RESPONSABLE_GENERO->value);

        return $query->where(function (Builder $visibility) use (
            $user,
            $campusIds,
            $isSuperAdmin,
            $isRespInfra,
            $isRespSgc,
            $isRespGenero,
        ) {
            // Todo usuario puede ver sus propios reportes levantados
            $visibility->where('reporter_id', $user->id);

            // Super Admin puede supervisar expedientes operativos no confidenciales (SGC e Infraestructura).
            // Los casos de GÉNERO requieren explícitamente el rol responsable_genero + campus.
            if ($isSuperAdmin) {
                $visibility->orWhereIn('ticket_group', ['SGC', 'INFRAESTRUCTURA']);
            }

            if ($isRespInfra && $campusIds->isNotEmpty()) {
                $visibility->orWhere(function (Builder $q) use ($campusIds) {
                    $q->where('ticket_group', 'INFRAESTRUCTURA')
                        ->whereHas('ticketInfraDetail', fn ($d) => $d->whereIn('campus_id', $campusIds));
                });
            }

            if ($isRespSgc && $campusIds->isNotEmpty()) {
                $visibility->orWhere(function (Builder $q) use ($campusIds) {
                    $q->where('ticket_group', 'SGC')
                        ->whereHas('ticketSgcDetail', function ($d) use ($campusIds) {
                            $d->where(function ($sub) use ($campusIds) {
                                $sub->whereHas('department', fn ($dep) => $dep->whereIn('campus_id', $campusIds))
                                    ->orWhereHas('academicDivision', fn ($div) => $div->whereIn('campus_id', $campusIds));
                            });
                        });
                });
            }

            if ($isRespGenero && $campusIds->isNotEmpty()) {
                $visibility->orWhere(function (Builder $q) use ($campusIds) {
                    $q->where('ticket_group', 'GENERO')
                        ->whereHas('ticketGenderDetail', function ($d) use ($campusIds) {
                            $d->where(function ($sub) use ($campusIds) {
                                $sub->whereHas('department', fn ($dep) => $dep->whereIn('campus_id', $campusIds))
                                    ->orWhereHas('academicDivision', fn ($div) => $div->whereIn('campus_id', $campusIds))
                                    ->orWhereIn('campus_id', $campusIds);
                            });
                        });
                });
            }
        });
    }

    /**
     * Resuelve el campus principal al que pertenece este ticket según su detalle.
     */
    public function resolveCampusId(): ?int
    {
        return match ($this->ticket_group) {
            'INFRAESTRUCTURA' => $this->ticketInfraDetail?->campus_id,
            'GENERO' => $this->ticketGenderDetail?->campus_id
                ?? $this->ticketGenderDetail?->department?->campus_id
                ?? $this->ticketGenderDetail?->academicDivision?->campus_id,
            'SGC' => $this->ticketSgcDetail?->department?->campus_id
                ?? $this->ticketSgcDetail?->academicDivision?->campus_id,
            default => null,
        };
    }

    /**
     * Devuelve únicamente los responsables activos elegibles para atender o recibir
     * la asignación de este ticket (misma área y mismo campus).
     *
     * @return EloquentCollection<int, User>
     */
    public function eligibleAssignees(): EloquentCollection
    {
        $requiredRole = RolesEnum::forTicketGroup((string) $this->ticket_group);

        if (! $requiredRole) {
            return new EloquentCollection();
        }

        $query = User::query()
            ->where('is_active', true)
            ->role($requiredRole->value)
            ->orderBy('name');

        $campusId = $this->resolveCampusId();

        if ($campusId !== null) {
            $query->whereHas('campuses', fn (Builder $q) => $q->where('campuses.id', $campusId));
        }

        return $query->get();
    }

    /**
     * Registra un evento de auditoría en el historial del ticket.
     */
    public function recordAudit(
        string $action,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?int $userId = null,
    ): TicketHistory {
        return $this->ticketHistories()->create([
            'user_id' => $userId ?? auth()->id() ?? $this->reporter_id,
            'action' => $action,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);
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
