<?php

namespace App\Filament\Widgets;

use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Models\Ticket;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class TicketStatsOverview extends BaseWidget
{
    /**
     * Construye la query base filtrada por rol Y por campus asignado.
     */
    protected function getBaseQuery(): Builder
    {
        return Ticket::query()->visibleTo(auth()->user());
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $currentYear = now()->year;

        $tituloTotal = $user->hasAnyRole([
            RolesEnum::SUPER_ADMIN->value,
            RolesEnum::ADMIN->value,
            RolesEnum::RESPONSABLE_SGC->value,
            RolesEnum::RESPONSABLE_GENERO->value,
            RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value,
        ]) ? 'Total de Tickets' : 'Mis Reportes';

        $currentYearCount = $this->getBaseQuery()->forYear($currentYear)->count();

        return [
            Stat::make($tituloTotal, $this->getBaseQuery()->count())
                ->description("En {$currentYear}: {$currentYearCount} registrados")
                ->descriptionIcon('heroicon-m-rectangle-stack')
                ->color('primary'),

            Stat::make('Requieren Atención', $this->getBaseQuery()->whereIn('status_id', StatusEnum::openIds())->count())
                ->description('Nuevos, Asignados o En Proceso')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),

            Stat::make('Casos Cerrados', $this->getBaseQuery()->whereIn('status_id', StatusEnum::closedIds())->count())
                ->description('Resueltos o Cancelados')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),
        ];
    }
}
