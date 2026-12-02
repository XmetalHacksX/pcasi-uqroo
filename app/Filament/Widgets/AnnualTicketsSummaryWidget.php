<?php

namespace App\Filament\Widgets;

use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Models\Ticket;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualTicketsSummaryWidget extends Widget
{
    protected string $view = 'filament.widgets.annual-tickets-summary-widget';

    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            RolesEnum::SUPER_ADMIN->value,
            RolesEnum::ADMIN->value,
            RolesEnum::RESPONSABLE_SGC->value,
            RolesEnum::RESPONSABLE_GENERO->value,
            RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value,
        ]);
    }

    /**
     * Genera el resumen anual de reportes visibles para el usuario autenticado.
     *
     * @return Collection<int, array<string, int>>
     */
    public function getAnnualSummary(): Collection
    {
        $user = auth()->user();
        $tickets = Ticket::query()
            ->visibleTo($user)
            ->select(['id', 'ticket_group', 'status_id', 'created_at'])
            ->get();

        $closedIds = StatusEnum::closedIds();
        $inProgressIds = [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()];

        return $tickets
            ->groupBy(fn (Ticket $ticket) => $ticket->created_at?->year ?? now()->year)
            ->sortKeysDesc()
            ->map(function (Collection $yearTickets, int $year) use ($closedIds, $inProgressIds): array {
                return [
                    'year' => $year,
                    'total' => $yearTickets->count(),
                    'sgc' => $yearTickets->where('ticket_group', 'SGC')->count(),
                    'genero' => $yearTickets->where('ticket_group', 'GENERO')->count(),
                    'infraestructura' => $yearTickets->where('ticket_group', 'INFRAESTRUCTURA')->count(),
                    'nuevos' => $yearTickets->where('status_id', StatusEnum::NUEVO->id())->count(),
                    'en_atencion' => $yearTickets->whereIn('status_id', $inProgressIds)->count(),
                    'cerrados' => $yearTickets->whereIn('status_id', $closedIds)->count(),
                ];
            })
            ->values();
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->getAnnualSummary();
        $filename = 'conteo_anual_reportes_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            // BOM UTF-8 para compatibilidad con Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Año',
                'Total Reportes',
                'SGC',
                'Género',
                'Infraestructura',
                'Nuevos',
                'En Atención',
                'Cerrados',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['year'],
                    $row['total'],
                    $row['sgc'],
                    $row['genero'],
                    $row['infraestructura'],
                    $row['nuevos'],
                    $row['en_atencion'],
                    $row['cerrados'],
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
