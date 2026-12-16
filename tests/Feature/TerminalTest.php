<?php

namespace Tests\Feature;

use App\Enums\DropletStatus;
use App\Enums\DropletTask;
use App\Filament\Resources\Droplets\Pages\DropletTerminal;
use App\Filament\Resources\Droplets\Pages\ListDroplets;
use App\Incus\TerminalTicket;
use App\Models\Droplet;
use App\Models\TerminalSession;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TerminalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->owner());
        config([
            'doca.incus.driver' => 'socket',
            'doca.terminal.secret' => str_repeat('s', 64),
        ]);
    }

    private function running(): Droplet
    {
        return Droplet::factory()->status(DropletStatus::Running)->create(['name' => 'farol', 'username' => 'harvox', 'ipv4' => '10.98.0.251']);
    }

    public function test_page_shows_the_terminal_for_a_running_droplet(): void
    {
        $droplet = $this->running();

        $this->get("/admin/droplets/{$droplet->id}/terminal")
            ->assertOk()
            ->assertSee('data-doca-terminal', escape: false)
            ->assertSee('Terminal · farol');
    }

    public function test_issues_a_signed_single_droplet_ticket_and_logs_the_session(): void
    {
        $droplet = $this->running();

        $response = Livewire::test(DropletTerminal::class, ['record' => $droplet->id])->instance()->ticket();

        $this->assertSame('/terminal/ws', $response['path']);
        $data = TerminalTicket::verify($response['ticket']);
        $this->assertSame('farol', $data['instance']);
        $this->assertSame('harvox', $data['user']);
        $this->assertSame(auth()->id(), $data['issued_to']);
        $this->assertGreaterThan(now()->getTimestamp(), $data['exp']);
        $this->assertLessThanOrEqual(now()->addSeconds(60)->getTimestamp(), $data['exp']);

        $session = TerminalSession::query()->sole();
        $this->assertSame($droplet->id, $session->droplet_id);
        $this->assertSame('farol', $session->droplet_name);
    }

    public function test_tickets_are_unique_and_tampering_breaks_them(): void
    {
        $droplet = $this->running();
        $page = Livewire::test(DropletTerminal::class, ['record' => $droplet->id])->instance();

        $first = $page->ticket()['ticket'];
        $second = $page->ticket()['ticket'];
        $this->assertNotSame($first, $second);

        [$payload, $signature] = explode('.', $first);
        $forged = rtrim(strtr(base64_encode(json_encode(['instance' => 'outra', 'user' => 'root', 'issued_to' => 1, 'exp' => 9999999999, 'nonce' => str_repeat('x', 32)])), '+/', '-_'), '=');
        $this->assertNull(TerminalTicket::verify("{$forged}.{$signature}"));

        config(['doca.terminal.secret' => str_repeat('t', 64)]);
        $this->assertNull(TerminalTicket::verify($first));
    }

    public function test_no_ticket_when_the_droplet_is_off_or_busy(): void
    {
        $stopped = Droplet::factory()->status(DropletStatus::Stopped)->create();
        $busy = Droplet::factory()->status(DropletStatus::Running)->create(['pending_action' => DropletTask::Restart]);

        foreach ([$stopped, $busy] as $droplet) {
            $response = Livewire::test(DropletTerminal::class, ['record' => $droplet->id])->instance()->ticket();
            $this->assertArrayNotHasKey('ticket', $response);
            $this->assertStringContainsString('ligado', $response['error']);
        }

        $this->assertSame(0, TerminalSession::query()->count());
    }

    public function test_unavailable_with_the_fake_incus_or_without_a_secret(): void
    {
        $droplet = $this->running();

        config(['doca.incus.driver' => 'fake']);
        $this->get("/admin/droplets/{$droplet->id}/terminal")->assertOk()->assertSee('só funciona com o Incus de verdade');

        config(['doca.incus.driver' => 'socket', 'doca.terminal.secret' => 'curto']);
        $this->get("/admin/droplets/{$droplet->id}/terminal")->assertOk()->assertSee('DOCA_TERMINAL_SECRET');
        $this->assertArrayHasKey('error', Livewire::test(DropletTerminal::class, ['record' => $droplet->id])->instance()->ticket());
    }

    public function test_ticket_requests_are_rate_limited(): void
    {
        $page = Livewire::test(DropletTerminal::class, ['record' => $this->running()->id])->instance();

        for ($i = 0; $i < 20; $i++) {
            $this->assertArrayHasKey('ticket', $page->ticket());
        }

        $this->assertStringContainsString('Aguarde', $page->ticket()['error']);
    }

    public function test_terminal_action_only_for_running_droplets(): void
    {
        $running = $this->running();
        $stopped = Droplet::factory()->status(DropletStatus::Stopped)->create();

        Livewire::test(ListDroplets::class)
            ->assertActionVisible(TestAction::make('terminal')->table($running))
            ->assertActionHidden(TestAction::make('terminal')->table($stopped));
    }

    public function test_guests_cannot_open_the_terminal_page(): void
    {
        $droplet = $this->running();
        auth()->logout();

        $this->get("/admin/droplets/{$droplet->id}/terminal")->assertRedirect('/admin/login');
    }
}
