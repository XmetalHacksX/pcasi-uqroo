<?php

namespace App\Filament\Resources\Tickets\Tables;

use App\Enums\StatusEnum;
use App\Models\Ticket;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class TicketsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('folio')
                    ->label('Folio')
                    ->searchable(),

                TextColumn::make('reporter.name')
                    ->label('Reportado por')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('ticket_group')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'SGC'             => 'warning',
                        'GENERO'          => 'danger',
                        'INFRAESTRUCTURA' => 'info',
                        default           => 'gray',
                    }),

                TextColumn::make('assignedTo.name')
                    ->label('Asignado a')
                    ->default('Sin asignar')
                    ->badge()
                    ->color(fn ($record): string => $record->assigned_to_id ? 'success' : 'gray')
                    ->searchable(),

                TextColumn::make('status.name')
                    ->label('Estatus')
                    ->badge(),

                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label('Última actualización')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('year')
                    ->label('Año')
                    ->options(fn () => Ticket::availableYears())
                    ->query(function ($query, array $data) {
                        if (filled($data['value'] ?? null)) {
                            $query->forYear((int) $data['value']);
                        }
                    }),

                SelectFilter::make('ticket_group')
                    ->label('Área / Tipo')
                    ->options([
                        'SGC'             => 'SGC',
                        'GENERO'          => 'Género',
                        'INFRAESTRUCTURA' => 'Infraestructura',
                    ]),

                SelectFilter::make('status_id')
                    ->label('Estatus')
                    ->relationship('status', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),

                ActionGroup::make([
                    // --- BOTÓN 1: ATENDER / AUTOASIGNARSE (estilo SAU) ---
                    Action::make('tomar_ticket')
                        ->label('Atender (Asignarme)')
                        ->icon('heroicon-m-hand-raised')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('¿Atender este ticket?')
                        ->modalDescription('El ticket será asignado a ti y su estado cambiará a "Asignado".')
                        ->visible(
                            fn (Ticket $record) => is_null($record->assigned_to_id)
                                && ! in_array($record->status_id, StatusEnum::closedIds())
                                && Gate::forUser(auth()->user())->allows('assign', $record)
                        )
                        ->action(function (Ticket $record) {
                            abort_unless(Gate::forUser(auth()->user())->allows('assign', $record), 403);

                            $record->update([
                                'assigned_to_id' => auth()->id(),
                                'status_id'      => StatusEnum::ASIGNADO->id(),
                            ]);

                            Notification::make()
                                ->title('Ticket asignado a ti')
                                ->body("Ahora estás atendiendo el folio {$record->folio}.")
                                ->success()
                                ->send();
                        }),

                    // --- BOTÓN 2: ASIGNAR / REASIGNAR A OTRO RESPONSABLE (estilo SAU) ---
                    Action::make('asignar_responsable')
                        ->label(fn (Ticket $record) => $record->assigned_to_id ? 'Reasignar responsable' : 'Asignar a responsable')
                        ->icon('heroicon-m-user-plus')
                        ->color('primary')
                        ->modalHeading('Asignar responsable de atención')
                        ->modalDescription('Selecciona al responsable autorizado de esta área y campus para atender el reporte.')
                        ->form([
                            Select::make('assigned_to_id')
                                ->label('Responsable')
                                ->options(fn (Ticket $record) => $record->eligibleAssignees()->pluck('name', 'id')->all())
                                ->default(fn (Ticket $record) => $record->assigned_to_id)
                                ->searchable()
                                ->required()
                                ->helperText('Solo se listan responsables activos del área y campus correspondientes.'),
                        ])
                        ->visible(
                            fn (Ticket $record) => ! in_array($record->status_id, StatusEnum::closedIds())
                                && Gate::forUser(auth()->user())->allows('assign', $record)
                        )
                        ->action(function (Ticket $record, array $data) {
                            abort_unless(Gate::forUser(auth()->user())->allows('assign', $record), 403);

                            $assigneeId = (int) ($data['assigned_to_id'] ?? 0);
                            $eligibleIds = $record->eligibleAssignees()->pluck('id')->all();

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

                            if ($record->status_id === StatusEnum::NUEVO->id()) {
                                $updates['status_id'] = StatusEnum::ASIGNADO->id();
                            }

                            $record->update($updates);

                            Notification::make()
                                ->title('Ticket asignado correctamente')
                                ->body("El folio {$record->folio} fue asignado a {$assignee?->name}.")
                                ->success()
                                ->send();
                        }),

                    // --- BOTÓN 3: INICIAR PROCESO (Pasa a estado 3) ---
                    Action::make('iniciar_proceso')
                        ->label('Iniciar Proceso')
                        ->icon('heroicon-m-play-circle')
                        ->color('info')
                        ->requiresConfirmation()
                        ->modalHeading('¿Iniciar atención del ticket?')
                        ->modalDescription('El estatus cambiará a "En Proceso" indicando que ya estás trabajando en la solución.')
                        ->visible(
                            fn (Ticket $record) => ! is_null($record->assigned_to_id)
                                && ($record->assigned_to_id === auth()->id() || Gate::forUser(auth()->user())->allows('assign', $record))
                                && $record->status_id === StatusEnum::ASIGNADO->id()
                        )
                        ->action(function (Ticket $record) {
                            $record->update([
                                'status_id' => StatusEnum::EN_PROCESO->id(),
                            ]);

                            Notification::make()
                                ->title('Ticket En Proceso')
                                ->success()
                                ->send();
                        }),

                    // --- BOTÓN 4: RESOLVER (Pasa a estado 4) ---
                    Action::make('resolver_ticket')
                        ->label('Resolver')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('¿Marcar como Resuelto?')
                        ->modalDescription('El ticket se marcará como resuelto y pasará a tu historial.')
                        ->visible(
                            fn (Ticket $record) => ! is_null($record->assigned_to_id)
                                && ($record->assigned_to_id === auth()->id() || Gate::forUser(auth()->user())->allows('assign', $record))
                                && in_array($record->status_id, [StatusEnum::ASIGNADO->id(), StatusEnum::EN_PROCESO->id()])
                        )
                        ->action(function (Ticket $record) {
                            $record->update([
                                'status_id' => StatusEnum::RESUELTO->id(),
                            ]);

                            Notification::make()
                                ->title('Ticket marcado como Resuelto')
                                ->success()
                                ->send();
                        }),

                    // --- BOTÓN 5: DESCARGAR PDF ---
                    Action::make('descargar_pdf')
                        ->label('PDF')
                        ->icon('heroicon-m-document-arrow-down')
                        ->color('gray')
                        ->visible(fn (Ticket $record) => Gate::forUser(auth()->user())->allows('view', $record))
                        ->action(function (Ticket $record) {
                            abort_unless(Gate::forUser(auth()->user())->allows('view', $record), 403);

                            $record->recordAudit('Descarga de PDF', null, 'Comprobante descargado');

                            return response()->streamDownload(function () use ($record) {
                                echo \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.ticket', ['ticket' => $record])->output();
                            }, 'Ticket_' . $record->folio . '.pdf');
                        }),

                    // --- BOTÓN 6: ENVIAR POR CORREO ---
                    Action::make('enviar_por_correo')
                        ->label('Enviar Email')
                        ->icon('heroicon-m-envelope')
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalHeading('¿Enviar notificación por correo?')
                        ->modalDescription(fn (Ticket $record) => $record->ticket_group === 'GENERO'
                            ? 'Por confidencialidad, en reportes de Género se enviará únicamente el acuse con el folio (sin adjuntar narrativas sensibles).'
                            : 'Se generará un PDF de inmediato y se despachará al correo del reportador de este folio.')
                        ->visible(fn (Ticket $record) => Gate::forUser(auth()->user())->allows('assign', $record))
                        ->action(function (Ticket $record) {
                            abort_unless(Gate::forUser(auth()->user())->allows('assign', $record), 403);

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
                                    ->body('El usuario que reportó no tiene un correo registrado en el sistema.')
                                    ->danger()
                                    ->send();
                            }
                        }),

                    EditAction::make(),
                ])
                    ->label('Acciones')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->color('gray'),
            ]);
    }
}
