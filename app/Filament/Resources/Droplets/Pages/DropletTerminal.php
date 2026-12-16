<?php

namespace App\Filament\Resources\Droplets\Pages;

use App\Filament\Resources\Droplets\DropletResource;
use App\Incus\TerminalTicket;
use App\Models\Droplet;
use App\Models\TerminalSession;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Terminal no navegador: a página pede um bilhete de uso único e o xterm.js
 * se conecta ao serviço terminal/ (atrás do mesmo endereço do painel).
 */
class DropletTerminal extends Page
{
    use InteractsWithRecord;

    protected static string $resource = DropletResource::class;

    protected string $view = 'filament.resources.droplets.pages.droplet-terminal';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return "Terminal · {$this->droplet()->name}";
    }

    public function getBreadcrumb(): string
    {
        return 'Terminal';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Voltar ao droplet')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(DropletResource::getUrl('view', ['record' => $this->droplet()])),
        ];
    }

    /**
     * Motivo pelo qual o terminal não pode abrir agora, ou null.
     */
    public function unavailableReason(): ?string
    {
        if (config('doca.incus.driver') !== 'socket') {
            return 'O terminal só funciona com o Incus de verdade (DOCA_INCUS_DRIVER=socket). No modo simulado não há máquina para conectar.';
        }

        if (! TerminalTicket::isConfigured()) {
            return 'Defina DOCA_TERMINAL_SECRET no .env do servidor (openssl rand -hex 32) e reinicie os serviços.';
        }

        if (! $this->droplet()->refresh()->canOpenTerminal()) {
            return 'O droplet precisa estar ligado e sem operação em andamento.';
        }

        return null;
    }

    /**
     * Chamado pelo navegador a cada conexão: devolve um bilhete novo e
     * registra a sessão. Limitado para não virar uma fábrica de bilhetes.
     *
     * @return array{ticket?: string, path?: string, error?: string}
     */
    public function ticket(): array
    {
        $reason = $this->unavailableReason();

        if ($reason !== null) {
            return ['error' => $reason];
        }

        $user = auth()->user();
        $key = 'terminal-ticket:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 20)) {
            return ['error' => 'Muitas conexões seguidas. Aguarde um minuto.'];
        }

        RateLimiter::hit($key, 60);

        $droplet = $this->droplet();

        TerminalSession::query()->create([
            'user_id' => $user->getKey(),
            'droplet_id' => $droplet->getKey(),
            'droplet_name' => $droplet->name,
            'ip_address' => request()->ip(),
        ]);

        return [
            'ticket' => TerminalTicket::issue($droplet, $user),
            'path' => (string) config('doca.terminal.path'),
        ];
    }

    private function droplet(): Droplet
    {
        /** @var Droplet */
        return $this->getRecord();
    }
}
