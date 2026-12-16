<?php

namespace Tests\Feature;

use App\Filament\Resources\Images\Pages\ManageImages;
use App\Filament\Resources\Sizes\Pages\ManageSizes;
use App\Filament\Resources\SshKeys\Pages\ManageSshKeys;
use App\Models\Image;
use App\Models\Size;
use App\Models\SshKey;
use Database\Factories\SshKeyFactory;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->owner());
    }

    public function test_catalog_pages_load(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->get('/admin/tamanhos')->assertOk()->assertSee('Pequeno');
        $this->get('/admin/imagens')->assertOk()->assertSee('ubuntu/24.04/cloud');
        $this->get('/admin/chaves-ssh')->assertOk();
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(CatalogSeeder::class);

        $this->assertSame(4, Size::query()->count());
        $this->assertSame(4, Image::query()->count());
    }

    public function test_creates_a_size(): void
    {
        Livewire::test(ManageSizes::class)
            ->callAction('create', ['name' => 'Micro', 'vcpus' => 1, 'memory_mb' => 256, 'disk_gb' => 5, 'is_active' => true])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('sizes', ['name' => 'Micro', 'memory_mb' => 256]);
    }

    public function test_image_alias_must_be_a_cloud_variant(): void
    {
        Livewire::test(ManageImages::class)
            ->callAction('create', ['name' => 'Alpine', 'distribution' => 'alpine', 'alias' => 'alpine/3.20', 'is_active' => true])
            ->assertHasFormErrors(['alias']);

        Livewire::test(ManageImages::class)
            ->callAction('create', ['name' => 'Alpine', 'distribution' => 'alpine', 'alias' => 'alpine/3.20/cloud', 'is_active' => true])
            ->assertHasNoFormErrors();
    }

    public function test_adds_an_ssh_key_and_stores_its_fingerprint(): void
    {
        Livewire::test(ManageSshKeys::class)
            ->callAction('create', ['name' => 'notebook', 'public_key' => SshKeyFactory::ed25519('arthur@notebook')])
            ->assertHasNoFormErrors();

        $key = SshKey::query()->sole();
        $this->assertStringStartsWith('SHA256:', $key->fingerprint);
        $this->assertStringEndsWith('arthur@notebook', $key->public_key);
    }

    public function test_rejects_private_keys_and_duplicates(): void
    {
        Livewire::test(ManageSshKeys::class)
            ->callAction('create', ['name' => 'privada', 'public_key' => "-----BEGIN OPENSSH PRIVATE KEY-----\nabc\n-----END OPENSSH PRIVATE KEY-----"])
            ->assertHasFormErrors(['public_key']);

        $existing = SshKey::factory()->create();

        Livewire::test(ManageSshKeys::class)
            ->callAction('create', ['name' => 'repetida', 'public_key' => $existing->public_key])
            ->assertHasFormErrors(['public_key']);

        $this->assertSame(1, SshKey::query()->count());
    }
}
