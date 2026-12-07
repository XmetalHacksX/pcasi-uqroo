<?php

namespace App\Filament\Widgets;

use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Models\Ticket;
use Filament\Widgets\ChartWidget;

class TicketsByTypeChart extends ChartWidget
{
    protected static ?int $sort = 3; // Se mostrará a un lado o debajo de la primera gráfica

    // Filtro de seguridad: visible para Directivos (solo informes), Admin y Super Admin
    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(RolesEnum::globalReportRoles());
    }

    public function getHeading(): string
    {
        return 'Comparativa de Estatus por Área';
    }

    protected function getFilters(): ?array
    {
        return ['all' => 'Todos los años'] + Ticket::availableYears();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $baseQuery = Ticket::query();
        if ($this->filter && $this->filter !== 'all') {
            $baseQuery->forYear((int) $this->filter);
        }

        $countBy = fn (string $group, array $statusIds): int => (clone $baseQuery)
            ->where('ticket_group', $group)
            ->whereIn('status_id', $statusIds)
            ->count();

        return [
            'datasets' => [
                [
                    'label' => 'Nuevos',
                    'data' => [
                        $countBy('SGC', [StatusEnum::NUEVO->id()]),
                        $countBy('INFRAESTRUCTURA', [StatusEnum::NUEVO->id()]),
                        $countBy('GENERO', [StatusEnum::NUEVO->id()]),
                    ],
                    'backgroundColor' => '#ef4444', // Rojo
                ],
                [
                    'label' => 'En Atención',
                    'data' => [
                        $countBy('SGC', [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()]),
                        $countBy('INFRAESTRUCTURA', [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()]),
                        $countBy('GENERO', [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()]),
                    ],
                    'backgroundColor' => '#eab308', // Amarillo
                ],
                [
                    'label' => 'Cerrados',
                    'data' => [
                        $countBy('SGC', StatusEnum::closedIds()),
                        $countBy('INFRAESTRUCTURA', StatusEnum::closedIds()),
                        $countBy('GENERO', StatusEnum::closedIds()),
                    ],
                    'backgroundColor' => '#22c55e', // Verde
                ],
            ],
            // Estas son las categorías (X axis) basadas en los tipos de tu imagen
            'labels' => ['SGC', 'Infraestructura', 'Género'],
        ];
    }
}
