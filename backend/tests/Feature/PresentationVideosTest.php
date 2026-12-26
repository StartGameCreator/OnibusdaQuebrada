<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PresentationVideosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/apresentacao';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_only_superadmin_changes_the_videos(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, ['slot' => 'abertura', 'url' => 'https://youtu.be/AAAAAAAAAAA'])->assertForbidden();
    }

    public function test_publish_replace_and_remove(): void
    {
        $this->assertSame('{"data":{}}', $this->getJson('/api/v1/presentation')->assertOk()->getContent());
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->getJson(self::URL)->assertOk()->assertJsonCount(11, 'data')->assertJsonPath('data.0.slot', 'abertura')->assertJsonPath('data.0.video', null);

        $this->putJson(self::URL, ['slot' => 'abertura', 'url' => 'https://www.youtube.com/watch?v=AAAAAAAAAAA&t=3', 'caption' => 'não usa'])->assertOk();
        $this->putJson(self::URL, ['slot' => 'historia-1', 'url' => 'https://youtube.com/shorts/BBBBBBBBBBB', 'caption' => 'Feirante, Luziânia'])->assertOk();
        $this->getJson('/api/v1/presentation')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.abertura.embed_url', 'https://www.youtube-nocookie.com/embed/AAAAAAAAAAA?rel=0&modestbranding=1&playsinline=1')
            ->assertJsonPath('data.abertura.caption', null)
            ->assertJsonPath('data.historia-1.caption', 'Feirante, Luziânia');
        $this->assertDatabaseHas('audit_logs', ['action' => 'presentation.video.updated']);

        $this->putJson(self::URL, ['slot' => 'abertura', 'url' => 'https://youtu.be/CCCCCCCCCCC'])->assertOk()->assertJsonPath('data.0.video.watch_url', 'https://www.youtube.com/watch?v=CCCCCCCCCCC');
        $this->putJson(self::URL, ['slot' => 'abertura', 'url' => null])->assertOk()->assertJsonPath('data.0.video', null);
        $this->getJson('/api/v1/presentation')->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'presentation.video.removed']);
    }

    public function test_accepts_only_youtube_and_known_slots(): void
    {
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        foreach (['https://vimeo.com/123456789', 'https://example.com/watch?v=AAAAAAAAAAA', 'javascript:alert(1)', 'https://www.youtube.com/@canal', 'https://www.youtube.com/playlist?list=PLAAAAAAAAAAAA'] as $url) {
            $this->putJson(self::URL, ['slot' => 'abertura', 'url' => $url])->assertStatus(422)->assertJsonValidationErrors('url');
        }
        $this->putJson(self::URL, ['slot' => 'outro', 'url' => 'https://youtu.be/AAAAAAAAAAA'])->assertStatus(422);
        $this->putJson(self::URL, ['slot' => 'abertura'])->assertStatus(422);
        $this->getJson('/api/v1/presentation')->assertJsonCount(0, 'data');
    }
}
