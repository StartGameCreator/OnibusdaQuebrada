<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\RadioAudience\Models\RadioListenSession;
use App\Domains\RadioAudience\Services\RadioAudienceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RadioAudienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function start(array $extra = []): string
    {
        $id = (string) Str::uuid();
        $this->postJson('/api/v1/radio/listen', ['session_id' => $id, 'source' => 'onibus_app', 'platform' => 'android', 'device' => 'mobile', ...$extra])->assertCreated();

        return $id;
    }

    public function test_geohash_matches_reference_value(): void
    {
        $this->assertSame('u4pruydqqvj', Geo::geohash(57.64911, 10.40744, 11));
        [$lat, $lng] = Geo::geohashCenter('u4pruydqqvj');
        $this->assertEqualsWithDelta(57.64911, $lat, 0.0001);
        $this->assertEqualsWithDelta(10.40744, $lng, 0.0001);
    }

    public function test_session_without_consent_has_no_location_and_is_anonymous(): void
    {
        $id = $this->start(['via' => 'whatsapp']);
        $s = RadioListenSession::findOrFail($id);
        $this->assertFalse($s->geo_consent);
        $this->assertNull($s->geo_cell);
        $this->assertNull($s->municipality_id);
        $this->assertSame('whatsapp', $s->via);
        $this->assertFalse($s->logged_in);
        $this->assertArrayNotHasKey('user_id', $s->getAttributes());
        $this->assertArrayNotHasKey('ip', $s->getAttributes());
    }

    public function test_consented_location_is_stored_only_as_cell_and_municipality(): void
    {
        $id = $this->start(['source' => 'radio_site', 'platform' => 'web', 'device' => 'desktop', 'lat' => -15.7941, 'lng' => -47.8825]);
        $s = RadioListenSession::findOrFail($id);
        $this->assertTrue($s->geo_consent);
        $this->assertSame(Geo::geohash(-15.79, -47.88, 6), $s->geo_cell);   // arredondado antes da célula
        $this->assertSame(Municipality::where('slug', 'brasilia-df')->value('id'), $s->municipality_id);
        $this->assertStringNotContainsString('-15.7941', json_encode($s->getAttributes()));
    }

    public function test_beat_counts_time_on_server_and_caps_sleeping_devices(): void
    {
        $id = $this->start();
        $this->travel(60)->seconds();
        $this->postJson("/api/v1/radio/listen/{$id}/beat")->assertNoContent();
        $this->assertSame(60, RadioListenSession::find($id)->listened_seconds);

        $this->travel(2)->hours();   // aparelho "dormiu": não conta 2 horas
        $this->postJson("/api/v1/radio/listen/{$id}/beat")->assertNoContent();
        $this->assertSame(150, RadioListenSession::find($id)->listened_seconds);

        $this->post("/api/v1/radio/listen/{$id}/end")->assertNoContent();
        $this->assertNotNull(RadioListenSession::find($id)->ended_at);
    }

    public function test_own_site_is_not_counted_as_origin_and_unknown_origins_are_bucketed(): void
    {
        $a = $this->start(['source' => 'news_site', 'platform' => 'web', 'device' => 'mobile', 'via' => 'noticias']);
        $b = $this->start(['source' => 'radio_site', 'platform' => 'web', 'device' => 'mobile', 'via' => 'https://algum-site.example']);
        $this->assertSame('direct', RadioListenSession::find($a)->via);
        $this->assertSame('other', RadioListenSession::find($b)->via);
    }

    public function test_logged_in_is_flag_only(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $id = $this->start();
        $this->assertTrue(RadioListenSession::find($id)->logged_in);
    }

    public function test_report_by_source_with_small_cells_hidden(): void
    {
        $this->start(['lat' => -15.79, 'lng' => -47.88]);
        $this->start(['source' => 'radio_site', 'platform' => 'web', 'device' => 'desktop']);
        $this->start(['source' => 'news_site', 'platform' => 'web', 'device' => 'mobile']);

        $admin = User::factory()->withRole('radio_admin')->create();
        Sanctum::actingAs($admin);
        $r = $this->getJson('/api/v1/admin/radio/audience')->assertOk()->json('data');

        $this->assertSame(3, $r['totals']['sessions']);
        $this->assertSame(3, $r['live']['total']);
        $this->assertEqualsCanonicalizing(['onibus_app', 'radio_site', 'news_site'], array_column($r['by_source'], 'key'));
        $this->assertSame([], $r['cells']);                 // 1 sessão < mínimo de 3: célula escondida
        $this->assertSame(1, $r['municipalities'][0]['sessions']);
    }

    public function test_report_requires_radio_or_commercial_role(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/radio/audience')->assertForbidden();
    }

    public function test_housekeeping_closes_idle_and_purges_old_raw_sessions(): void
    {
        $id = $this->start();
        $this->travel(10)->minutes();
        app(RadioAudienceService::class)->housekeeping();
        $this->assertNotNull(RadioListenSession::find($id)->ended_at);

        $this->travel(31)->days();
        app(RadioAudienceService::class)->rollupHour(CarbonImmutable::now());
        app(RadioAudienceService::class)->housekeeping();
        $this->assertNull(RadioListenSession::find($id));
    }
}
