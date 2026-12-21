<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BrandSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
    }

    private function upload(array $data)
    {
        return $this->post('/api/v1/admin/brand', $data, ['Accept' => 'application/json']);
    }

    public function test_only_superadmin_changes_the_logo(): void
    {
        $this->getJson('/api/v1/admin/brand')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/brand')->assertForbidden();
        $this->upload(['logo' => UploadedFile::fake()->image('l.png', 300, 300)])->assertForbidden();
        $this->deleteJson('/api/v1/admin/brand/logo')->assertForbidden();
    }

    public function test_upload_replace_and_restore(): void
    {
        $this->getJson('/api/v1/brand')->assertOk()->assertExactJson(['data' => ['logo_url' => null, 'show_name' => true]]);
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());

        $first = $this->upload(['logo' => UploadedFile::fake()->image('l.png', 800, 400)])->assertOk()->json('data.logo_url');
        $this->assertStringEndsWith('.webp', $first);
        $this->assertCount(1, Storage::disk('public')->files('brand'));

        $second = $this->upload(['logo' => UploadedFile::fake()->image('n.jpg', 300, 300), 'show_name' => '0'])->assertOk()->json('data.logo_url');
        $this->assertNotSame($first, $second);
        $this->assertCount(1, Storage::disk('public')->files('brand')); // a antiga sai do disco
        $this->getJson('/api/v1/brand')->assertExactJson(['data' => ['logo_url' => $second, 'show_name' => false]]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'brand.updated']);

        $this->deleteJson('/api/v1/admin/brand/logo')->assertOk()->assertJsonPath('data.logo_url', null);
        $this->assertCount(0, Storage::disk('public')->files('brand'));
    }

    public function test_refuses_files_that_are_not_images(): void
    {
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->upload(['logo' => UploadedFile::fake()->create('l.svg', 5, 'image/svg+xml')])->assertStatus(422);
        $this->upload(['logo' => UploadedFile::fake()->image('p.png', 20, 20)])->assertStatus(422);
        $this->upload([])->assertStatus(422);
    }
}
