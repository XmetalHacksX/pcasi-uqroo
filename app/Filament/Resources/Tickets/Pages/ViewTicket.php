<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\StatusEnum;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Resources\Tickets\Widgets\TicketFollowUpWidget;
use App\Models\Ticket;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        // Auditoría automática cuando un responsable consulta un expediente confidencial de Género
        if (
            $this->record instanceof Ticket
            && $this->record->ticket_group === 'GENERO'
            && auth()->id() !== $this->record->reporter_id
        ) {
            $this->record->recordAudit(
                action: 'Consulta de Expediente',
                newValue: 'Expediente confidencial visualizado',
            );
        }
    }

    protected function getFooterWidgets(): array
    {
        return [
            TicketFollowUpWidget::class,
        ];
    }

    public function getFooterWidgetsColumns(): int | array
    {
        return 1;
    }

    public function getWidgetData(): array
    {
        return [
            'record' => $this->getRecord(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tomar_ticket')
                ->label('Atender (Asignarme)')
                ->icon('heroicon-m-hand-raised')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('¿Atender este ticket?')
                ->modalDescription('El ticket será asignado a ti y su estado cambiará a "Asignado".')
                ->visible(
                    fn () => is_null($this->record->assigned_to_id)
                        && ! in_array($this->record->status_id, StatusEnum::closedIds())
                        && Gate::forUser(auth()->user())->allows('assign', $this->record)
                )
                ->action(function () {
                    abort_unless(Gate::forUser(auth()->user())->allows('assign', $this->record), 403);

                    $this->record->update([
                        'assigned_to_id' => auth()->id(),
                        'status_id'      => StatusEnum::ASIGNADO->id(),
                    ]);

                    Notification::make()
                        ->title('Ticket asignado a ti')
                        ->success()
                        ->send();
                }),

            Action::make('asignar_responsable')
                ->label(fn () => $this->record->assigned_to_id ? 'Reasignar' : 'Asignar a responsable')
                ->icon('heroicon-m-user-plus')
                ->color('primary')
                ->modalHeading('Asignar responsable de atención')
                ->modalDescription('Selecciona al responsable autorizado de esta área y campus.')
                ->form([
                    Select::make('assigned_to_id')
                        ->label('Responsable')
                        ->options(fn () => $this->record->eligibleAssignees()->pluck('name', 'id')->all())
                        ->default(fn () => $this->record->assigned_to_id)
                        ->searchable()
                        ->required()
                        ->helperText('Solo se listan responsables activos del área y campus correspondientes.'),
                ])
                ->visible(
                    fn () => ! in_array($this->record->status_id, StatusEnum::closedIds())
                        && Gate::forUser(auth()->user())->allows('assign', $this->record)
                )
                ->action(function (array $data) {
                    abort_unless(Gate::forUser(auth()->user())->allows('assign', $this->record), 403);

                    $assigneeId = (int) ($data['assigned_to_id'] ?? 0);
                    $eligibleIds = $this->record->eligibleAssignees()->pluck('id')->all();

                    if (! in_array($assigneeId, $eligibleIds, true)) {
                        Notification::make()
                            ->title('Asignación no permitida')
                            ->body('El usuario seleccionado no es un responsable autorizado para esta área y campus.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $assignee = User::find($assigneeId);
                    $updates = ['assigned_to_id' => $assigneeId];

                    if ($this->record->status_id === StatusEnum::NUEVO->id()) {
                        $updates['status_id'] = StatusEnum::ASIGNADO->id();
                    }

                    $this->record->update($updates);

                    Notification::make()
                        ->title('Ticket asignado correctamente')
                        ->body("Asignado a {$assignee?->name}.")
                        ->success()
                        ->send();
                }),

            Action::make('iniciar_proceso')
                ->label('Iniciar Proceso')
                ->icon('heroicon-m-play-circle')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading('¿Iniciar atención del ticket?')
                ->modalDescription('El estatus cambiará a "En Proceso".')
                ->visible(
                    fn () => ! is_null($this->record->assigned_to_id)
                        && ($this->record->assigned_to_id === auth()->id() || Gate::forUser(auth()->user())->allows('assign', $this->record))
                        && $this->record->status_id === StatusEnum::ASIGNADO->id()
                )
                ->action(function () {
                    $this->record->update([
                        'status_id' => StatusEnum::EN_PROCESO->id(),
                    ]);

                    Notification::make()
                        ->title('Ticket En Proceso')
                        ->success()
                        ->send();
                }),

            Action::make('resolver_ticket')
                ->label('Resolver')
                ->icon('heroicon-m-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('¿Marcar como Resuelto?')
                ->modalDescription('El ticket se marcará como resuelto y se notificará al usuario.')
                ->visible(
                    fn () => ! is_null($this->record->assigned_to_id)
                        && ($this->record->assigned_to_id === auth()->id() || Gate::forUser(auth()->user())->allows('assign', $this->record))
                        && in_array($this->record->status_id, [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()])
                )
                ->action(function () {
                    $this->record->update([
                        'status_id' => StatusEnum::RESUELTO->id(),
                    ]);

                    Notification::make()
                        ->title('Ticket marcado como Resuelto')
                        ->success()
                        ->send();
                }),

            Action::make('descargar_pdf')
                ->label('Descargar PDF')
                ->icon('heroicon-m-document-arrow-down')
                ->color('gray')
                ->action(function () {
                    $record = $this->record;
                    $record->recordAudit('Descarga de PDF', null, 'Comprobante descargado');

                    return response()->streamDownload(function () use ($record) {
                        echo \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.ticket', ['ticket' => $record])->output();
                    }, 'Ticket_' . $record->folio . '.pdf');
                }),

            Action::make('enviar_por_correo')
                ->label('Enviar Email')
                ->icon('heroicon-m-envelope')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('¿Enviar notificación por correo?')
                ->modalDescription(fn () => $this->record->ticket_group === 'GENERO'
                    ? 'Por confidencialidad, en reportes de Género se enviará únicamente el acuse con el folio (sin adjuntar narrativas sensibles).'
                    : 'Se despachará el comprobante PDF al correo del usuario que levantó este reporte.')
                ->visible(fn () => Gate::forUser(auth()->user())->allows('assign', $this->record))
                ->action(function () {
                    $record = $this->record;
                    if ($record->reporter?->email) {
                        \Illuminate\Support\Facades\Mail::to($record->reporter->email)
                            ->send(new \App\Mail\TicketReportMail($record));

                        $record->recordAudit('Envío de Correo', null, 'Notificación enviada al reportador');

                        Notification::make()
                            ->title('Correo enviado exitosamente')
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('No se pudo enviar')
                            ->body('El usuario no tiene correo registrado.')
                            ->danger()
                            ->send();
                    }
                }),

            EditAction::make(),
        ];
    }
}
