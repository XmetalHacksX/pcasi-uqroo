<x-filament-widgets::widget>
    @php
        $comments = $this->getComments();
        $histories = $this->getHistories();
        $canManage = $this->canManage();
        $isGenderTicket = $this->record?->ticket_group === 'GENERO';
    @endphp

    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-200 dark:border-white/10 pb-4 mb-4">
            <div>
                <h2 class="text-base font-semibold text-gray-950 dark:text-white flex items-center gap-2">
                    <x-filament::icon icon="heroicon-m-chat-bubble-left-right" class="h-5 w-5 text-primary-500" />
                    Seguimiento y Bitácora del Reporte
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Comunicación directa dentro del sistema sin salir de la plataforma.
                    @if ($isGenderTicket)
                        <span class="font-medium text-danger-600 dark:text-danger-400">
                            Mensajes cifrados en reposo (AES-256).
                        </span>
                    @endif
                </p>
            </div>

            <div class="inline-flex rounded-lg bg-gray-100 dark:bg-white/5 p-1 gap-1">
                <button
                    type="button"
                    wire:click="$set('activeTab', 'chat')"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition {{ $activeTab === 'chat' ? 'bg-white dark:bg-gray-800 text-gray-950 dark:text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:text-gray-950 dark:hover:text-white' }}"
                >
                    Chat de Seguimiento ({{ $comments->count() }})
                </button>
                <button
                    type="button"
                    wire:click="$set('activeTab', 'history')"
                    class="px-3 py-1.5 text-sm font-medium rounded-md transition {{ $activeTab === 'history' ? 'bg-white dark:bg-gray-800 text-gray-950 dark:text-white shadow-sm' : 'text-gray-600 dark:text-gray-300 hover:text-gray-950 dark:hover:text-white' }}"
                >
                    Historial de Actividad ({{ $histories->count() }})
                </button>
            </div>
        </div>

        @if ($activeTab === 'chat')
            {{-- Hilo de conversación con actualización automática cada 15s --}}
            <div wire:poll.15s class="space-y-3 max-h-[28rem] overflow-y-auto pr-1 mb-5">
                @forelse ($comments as $comment)
                    @php
                        $isOwnMessage = $comment->user_id === auth()->id();
                        $isReporterAuthor = $comment->user_id === $this->record?->reporter_id;
                        $isInternalNote = (bool) $comment->is_internal;
                    @endphp

                    <div class="flex {{ $isOwnMessage ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-2xl w-full sm:w-auto sm:min-w-[20rem] rounded-xl border px-4 py-3 {{ $isInternalNote
                            ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-700/60'
                            : ($isOwnMessage
                                ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/60'
                                : 'bg-gray-50 dark:bg-white/5 border-gray-200 dark:border-white/10') }}">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-semibold text-gray-900 dark:text-white">
                                        {{ $comment->user?->name ?? 'Usuario' }}
                                    </span>

                                    @if ($isInternalNote)
                                        <span class="inline-flex items-center rounded-full bg-amber-100 dark:bg-amber-900/60 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-200">
                                            Nota interna (solo responsables)
                                        </span>
                                    @elseif ($isReporterAuthor)
                                        <span class="inline-flex items-center rounded-full bg-gray-200 dark:bg-white/10 px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:text-gray-200">
                                            Reportador
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 dark:bg-emerald-900/60 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:text-emerald-200">
                                            Responsable de Atención
                                        </span>
                                    @endif
                                </div>

                                <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                    {{ $comment->created_at?->format('d/m/Y h:i A') }}
                                </span>
                            </div>

                            <p class="text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line leading-relaxed">{{ $comment->body }}</p>
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-gray-300 dark:border-white/15 py-8 px-4 text-center">
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Aún no hay mensajes en este seguimiento.
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                            Escribe un mensaje abajo para comunicarte directamente sobre el avance de este reporte.
                        </p>
                    </div>
                @endforelse
            </div>

            {{-- Formulario para escribir nuevo mensaje --}}
            @if ($this->canComment())
                <form wire:submit="sendMessage" class="space-y-3 border-t border-gray-200 dark:border-white/10 pt-4">
                    @if ($canManage)
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                Respuestas rápidas:
                            </span>
                            @foreach ($this->getQuickReplies() as $label => $replyText)
                                <button
                                    type="button"
                                    wire:click="applyQuickReply(@js($replyText))"
                                    class="text-xs px-2.5 py-1 rounded-full border border-gray-300 dark:border-white/15 bg-white dark:bg-white/5 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/10 transition"
                                >
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div>
                        <label for="ticket-followup-message" class="sr-only">Mensaje de seguimiento</label>
                        <textarea
                            id="ticket-followup-message"
                            wire:model="message"
                            rows="3"
                            placeholder="{{ $canManage ? 'Escribe una actualización o respuesta para el usuario (ej. su reporte está en proceso)...' : 'Escribe un comentario o información adicional para el área responsable...' }}"
                            class="block w-full rounded-lg border-gray-300 dark:border-white/15 bg-white dark:bg-white/5 text-sm text-gray-950 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                        ></textarea>
                        @error('message')
                            <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            @if ($canManage)
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        wire:model="isInternal"
                                        class="rounded border-gray-300 dark:border-white/20 text-amber-600 focus:ring-amber-500"
                                    />
                                    <span>Guardar como <strong>nota interna</strong> (oculta para el usuario)</span>
                                </label>
                            @endif
                        </div>

                        <x-filament::button
                            type="submit"
                            icon="heroicon-m-paper-airplane"
                            color="success"
                            wire:loading.attr="disabled"
                        >
                            Enviar mensaje
                        </x-filament::button>
                    </div>
                </form>
            @endif
        @else
            {{-- Pestaña de Historial / Auditoría --}}
            <div class="space-y-3 max-h-[30rem] overflow-y-auto pr-1">
                @forelse ($histories as $history)
                    <div class="flex items-start justify-between gap-4 rounded-lg border border-gray-200 dark:border-white/10 bg-gray-50/70 dark:bg-white/5 px-4 py-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-md bg-primary-100 dark:bg-primary-900/40 px-2 py-0.5 text-xs font-semibold text-primary-800 dark:text-primary-200">
                                    {{ $history->action }}
                                </span>
                                <span class="text-xs text-gray-600 dark:text-gray-300">
                                    por <strong>{{ $history->user?->name ?? 'Sistema' }}</strong>
                                </span>
                            </div>

                            <p class="text-sm text-gray-800 dark:text-gray-200">
                                @if ($history->old_value && $history->new_value)
                                    <span class="text-gray-500 dark:text-gray-400">{{ $history->old_value }}</span>
                                    →
                                    <span class="font-medium">{{ $history->new_value }}</span>
                                @elseif ($history->new_value)
                                    {{ $history->new_value }}
                                @else
                                    Evento registrado
                                @endif
                            </p>
                        </div>

                        <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                            {{ $history->created_at?->format('d/m/Y h:i A') }}
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400 text-center py-6">
                        Aún no hay eventos registrados en el historial.
                    </p>
                @endforelse
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
