<x-filament-panels::page>
    @php($reason = $this->unavailableReason())

    @if ($reason)
        <x-filament::section>
            <p class="doca-terminal-unavailable">{{ $reason }}</p>
        </x-filament::section>
    @else
        <div class="doca-terminal" data-doca-terminal wire:ignore>
            <div class="doca-terminal-bar">
                <span data-status>Conectando…</span>
                <x-filament::button size="xs" color="gray" data-reconnect>
                    Reconectar
                </x-filament::button>
            </div>
            <div class="doca-terminal-frame" data-frame>
                <div class="doca-terminal-screen" data-screen></div>
            </div>
        </div>

        @vite('resources/js/terminal.js')
    @endif
</x-filament-panels::page>
