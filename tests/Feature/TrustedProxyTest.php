<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_proxy-probe', fn () => response()->json([
            'secure' => request()->isSecure(),
            'ip' => request()->ip(),
        ]));
    }

    public function test_https_do_tunel_e_reconhecido_vindo_do_proxy_local(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7'])
            ->get('/_proxy-probe')
            ->assertJson(['secure' => true, 'ip' => '203.0.113.7']);
    }

    public function test_cabecalhos_de_proxy_vindos_de_fora_sao_ignorados(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '198.51.100.1'])
            ->get('/_proxy-probe')
            ->assertJson(['secure' => false, 'ip' => '203.0.113.50']);
    }
}
