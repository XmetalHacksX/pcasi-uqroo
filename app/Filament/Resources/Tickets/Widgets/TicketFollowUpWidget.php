<?php

namespace App\Filament\Resources\Tickets\Widgets;

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketHistory;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class TicketFollowUpWidget extends Widget
{
    protected string $view = 'filament.resources.tickets.widgets.ticket-follow-up-widget';

    protected int | string | array $columnSpan = 'full';

    public ?Model $record = null;

    public string $message = '';

    public bool $isInternal = false;

    public string $activeTab = 'chat';

    /**
     * Respuestas rápidas para agilizar la atención de los responsables.
     *
     * @return array<string, string>
     */
    public function getQuickReplies(): array
    {
        return [
            'En revisión' => 'Su reporte ha sido recibido y actualmente se encuentra en revisión por el área responsable.',
            'En proceso' => 'Le informamos que ya estamos trabajando en la atención de su reporte. Le notificaremos cualquier avance por este medio.',
            'Más información' => 'Para continuar con la atención de su reporte, ¿podría proporcionarnos información adicional o detalles complementarios por este medio?',
            'Seguimiento' => 'Hemos registrado un avance en su caso y continuamos dando seguimiento puntual.',
        ];
    }

    public function canComment(): bool
    {
        return auth()->check()
            && $this->record instanceof Ticket
            && Gate::forUser(auth()->user())->allows('view', $this->record);
    }

    public function canManage(): bool
    {
        return auth()->check()
            && $this->record instanceof Ticket
            && Gate::forUser(auth()->user())->allows('addInternalNote', $this->record);
    }

    /**
     * @return Collection<int, TicketComment>
     */
    public function getComments(): Collection
    {
        if (! $this->canComment()) {
            return collect();
        }

        $query = $this->record->ticketComments()
            ->with('user')
            ->oldest();

        if (! $this->canManage()) {
            $query->where('is_internal', false);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, TicketHistory>
     */
    public function getHistories(): Collection
    {
        if (! $this->canComment()) {
            return collect();
        }

        $query = $this->record->ticketHistories()
            ->with('user')
            ->latest();

        if (! $this->canManage()) {
            $query->whereNotIn('action', ['Nota interna', 'Consulta de Expediente']);
        }

        return $query->get();
    }

    public function applyQuickReply(string $text): void
    {
        if (! $this->canManage()) {
            return;
        }

        $this->message = $text;
    }

    public function sendMessage(): void
    {
        abort_unless($this->canComment(), 403);

        $validated = $this->validate([
            'message' => ['required', 'string', 'min:2', 'max:3000'],
        ], [
            'message.required' => 'Escribe un mensaje antes de enviar.',
            'message.min' => 'El mensaje debe contener al menos 2 caracteres.',
            'message.max' => 'El mensaje no puede exceder los 3000 caracteres.',
        ]);

        // Un usuario reportador jamás puede marcar un comentario como nota interna
        $isInternal = $this->canManage() ? (bool) $this->isInternal : false;

        $this->record->ticketComments()->create([
            'user_id' => auth()->id(),
            'body' => trim($validated['message']),
            'is_internal' => $isInternal,
        ]);

        $this->record->recordAudit(
            action: $isInternal ? 'Nota interna' : 'Seguimiento',
            newValue: $isInternal
                ? 'Nota interna registrada por responsable'
                : ($this->canManage() ? 'Respuesta enviada al usuario' : 'Mensaje enviado por el reportador'),
        );

        $this->message = '';
        $this->isInternal = false;

        Notification::make()
            ->title($isInternal ? 'Nota interna guardada' : 'Mensaje enviado')
            ->body($isInternal
                ? 'Solo visible para el personal responsable autorizado.'
                : 'El mensaje se registró en el hilo de seguimiento.')
            ->success()
            ->send();
    }
}
