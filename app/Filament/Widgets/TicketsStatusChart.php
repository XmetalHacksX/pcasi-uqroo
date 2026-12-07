<?php

namespace App\Filament\Widgets;

use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Models\Ticket;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class TicketsStatusChart extends ChartWidget
{
    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            ...RolesEnum::globalReportRoles(),
            ...RolesEnum::responsibleRoles(),
        ]);
    }

    public function getHeading(): string
    {
        return auth()->check() && auth()->user()->hasAnyRole(RolesEnum::globalReportRoles())
            ? 'Resumen Global de Estatus (UQROO)'
            : 'Resumen de Estatus (Mi Área)';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * Query base para informes filtrada por rol (y campus para responsables).
     */
    protected function getBaseQuery(): Builder
    {
        return Ticket::query()->forReports(auth()->user());
    }

    protected function getData(): array
    {
        $query = $this->getBaseQuery();

        return [
            'datasets' => [
                [
                    'label' => 'Cantidad de Tickets',
                    'data'  => [
                        (clone $query)->where('status_id', StatusEnum::NUEVO->id())->count(),
                        (clone $query)->whereIn('status_id', [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()])->count(),
                        (clone $query)->whereIn('status_id', StatusEnum::closedIds())->count(),
                    ],
                    'backgroundColor' => [
                        '#ef4444', // Rojo    (Nuevos)
                        '#eab308', // Amarillo (En Atención)
                        '#22c55e', // Verde   (Cerrados)
                    ],
                ],
            ],
            'labels' => ['Nuevos', 'En Atención', 'Cerrados'],
        ];
    }
}
