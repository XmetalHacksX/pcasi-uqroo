<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
            <div>
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    Conteo de Reportes Anuales
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Desglose histórico por año, área y estatus (los folios se reinician automáticamente cada año).
                </p>
            </div>

            <x-filament::button
                wire:click="exportCsv"
                icon="heroicon-m-arrow-down-tray"
                size="sm"
                color="gray"
                outlined
            >
                Exportar CSV
            </x-filament::button>
        </div>

        @php
            $rows = $this->getAnnualSummary();
        @endphp

        @if ($rows->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400 py-4 text-center">
                Aún no hay reportes registrados.
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left divide-y divide-gray-200 dark:divide-white/10">
                    <thead>
                        <tr class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <th class="px-3 py-2">Año</th>
                            <th class="px-3 py-2 text-right">Total</th>
                            <th class="px-3 py-2 text-right">SGC</th>
                            <th class="px-3 py-2 text-right">Género</th>
                            <th class="px-3 py-2 text-right">Infraestructura</th>
                            <th class="px-3 py-2 text-right">Nuevos</th>
                            <th class="px-3 py-2 text-right">En Atención</th>
                            <th class="px-3 py-2 text-right">Cerrados</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($rows as $row)
                            <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="px-3 py-2.5 font-semibold text-gray-950 dark:text-white">
                                    {{ $row['year'] }}
                                </td>
                                <td class="px-3 py-2.5 text-right font-bold text-primary-600 dark:text-primary-400">
                                    {{ number_format($row['total']) }}
                                </td>
                                <td class="px-3 py-2.5 text-right">{{ number_format($row['sgc']) }}</td>
                                <td class="px-3 py-2.5 text-right">{{ number_format($row['genero']) }}</td>
                                <td class="px-3 py-2.5 text-right">{{ number_format($row['infraestructura']) }}</td>
                                <td class="px-3 py-2.5 text-right text-danger-600 dark:text-danger-400">{{ number_format($row['nuevos']) }}</td>
                                <td class="px-3 py-2.5 text-right text-warning-600 dark:text-warning-400">{{ number_format($row['en_atencion']) }}</td>
                                <td class="px-3 py-2.5 text-right text-success-600 dark:text-success-400">{{ number_format($row['cerrados']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
