<?php

namespace Tests\Feature;

use App\Domains\Culture\Models\CulturePost;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureServicePlan;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CulturaTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        Storage::fake('local');
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function member(string $name = 'Zé', string $age = '18+'): User
    {
        $u = User::factory()->withRole('passenger')->create();
        $this->as($u)->putJson('/api/v1/cultura/me/member', ['display_name' => $name, 'age_band' => $age, 'municipality_id' => $this->bsb, 'accept_terms' => true])->assertOk();

        return $u;
    }

    private function artist(array $over = [], string $age = '18+'): User
    {
        $u = $this->member('Artista', $age);
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'band', 'name' => 'Banda Ácida da Ceilândia', 'headline' => 'Rap e rock da quebrada', 'tags' => ['rap', 'rock', 'inexistente'],
            'members' => [['name' => 'Dani', 'role' => 'voz'], ['name' => '', 'role' => 'x']], 'municipality_id' => $this->bsb, 'available_for_hire' => true, 'fee_from_cents' => 150000, 'fee_notes' => 'Som próprio, 1h30', ...$over])->assertOk();

        return $u;
    }

    public function test_membership_age_rules_and_profile_with_links_and_player(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'band', 'name' => 'X'])->assertStatus(422);
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'band', 'name' => 'Banda X'])->assertStatus(409)->assertJsonPath('error', 'member_required');
        $this->putJson('/api/v1/cultura/me/member', ['display_name' => 'Ana', 'age_band' => '18+'])->assertStatus(403)->assertJsonPath('error', 'terms_required');

        // 16-17: tem perfil, mas não mostra cachê nem recebe pedido de show
        $this->member('Teen', '16-17');
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'singer', 'name' => 'Teen Voz', 'available_for_hire' => true, 'fee_from_cents' => 50000])->assertStatus(422)->assertJsonPath('error', 'hire_not_allowed');
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'singer', 'name' => 'Teen Voz'])->assertOk()->assertJsonPath('data.hireable', false);
        $this->postJson('/api/v1/cultura/me/projects', ['title' => 'Projeto teen', 'program' => 'pnab', 'area' => 'musica'])->assertStatus(403)->assertJsonPath('error', 'adult_required');

        $this->artist();
        $this->putJson('/api/v1/cultura/me/profile/links', ['links' => [['platform' => 'instagram', 'url' => 'https://evil.com/instagram.com']]])->assertStatus(422)->assertJsonPath('error', 'invalid_link');
        $this->putJson('/api/v1/cultura/me/profile/links', ['links' => [
            ['platform' => 'instagram', 'url' => 'instagram.com/bandaacida'], ['platform' => 'spotify', 'url' => 'https://open.spotify.com/artist/4Z8W4fKeB5YxbusRsdQVPb', 'featured' => true],
            ['platform' => 'youtube', 'url' => 'https://youtu.be/dQw4w9WgXcQ'], ['platform' => 'tiktok', 'url' => 'https://www.tiktok.com/@bandaacida'], ['platform' => 'site', 'url' => 'https://bandaacida.com.br'],
        ]])->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.1.embed.src', 'https://open.spotify.com/embed/artist/4Z8W4fKeB5YxbusRsdQVPb');

        $p = $this->getJson('/api/v1/cultura/artists/banda-acida-da-ceilandia')->assertOk();
        $p->assertJsonPath('data.featured_player.platform', 'spotify')->assertJsonPath('data.fee_from_cents', 150000)->assertJsonPath('data.hireable', true)
            ->assertJsonPath('data.tags.0.key', 'rap')->assertJsonCount(2, 'data.tags')->assertJsonCount(1, 'data.members');

        $this->getJson('/api/v1/cultura/artists?hire=1&fee_max=2000&tag=rap')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/cultura/artists?fee_max=1000')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/cultura/artists?platform=spotify')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get('/api/v1/cultura/og/banda-acida-da-ceilandia')->assertOk()->assertSee('Banda Ácida da Ceilândia · Banda', false);
    }

    public function test_posts_feed_likes_comments_and_link_rules(): void
    {
        Event::fake([MessengerEvent::class]);
        $artist = $this->artist();
        $fan = $this->member('Fã');
        $artistProfile = CultureProfile::where('user_id', $artist->id)->first();
        $this->as($fan)->postJson("/api/v1/cultura/me/follow/{$artistProfile->id}")->assertOk()->assertJsonPath('data.followers_count', 1);

        $this->as($artist)->postJson('/api/v1/cultura/me/posts', ['body' => 'Compra em http://golpe.com'])->assertStatus(422)->assertJsonPath('error', 'link_not_allowed');
        $id = $this->postJson('/api/v1/cultura/me/posts', ['kind' => 'release', 'body' => 'Single novo no ar!', 'work_title' => 'Quebrada Viva', 'link_url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertCreated()->assertJsonPath('data.link.embed.src', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')->json('data.id');
        Event::assertDispatched(MessengerEvent::class, fn ($e) => $e->name === 'cultura.post' && in_array($fan->id, $e->userIds, true));

        $this->as($fan)->getJson('/api/v1/cultura/me/feed')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.following', 1);
        $this->postJson("/api/v1/cultura/me/posts/$id/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $cid = $this->postJson("/api/v1/cultura/me/posts/$id/comments", ['body' => 'Que pedrada!'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/cultura/posts/$id")->assertOk()->assertJsonPath('data.liked', true)->assertJsonPath('data.comments.0.body', 'Que pedrada!');

        // Bloqueio do ecossistema: o artista não vê mais o comentário de quem bloqueou
        DB::table('user_blocks')->insert(['blocker_id' => $artist->id, 'blocked_id' => $fan->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->as($artist)->getJson("/api/v1/cultura/posts/$id")->assertOk()->assertJsonCount(0, 'data.comments');
        // Dono da publicação pode apagar comentário
        $this->deleteJson("/api/v1/cultura/me/comments/$cid")->assertNoContent();
    }

    public function test_closed_groups_need_approval_and_group_moderation(): void
    {
        $owner = $this->member('Dona do grupo');
        $gid = $this->postJson('/api/v1/cultura/me/groups', ['name' => 'Produtores do Sol Nascente', 'description' => 'Grupo para quem produz música no Sol Nascente.', 'visibility' => 'closed', 'tags' => ['rap']])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/cultura/me/posts', ['body' => 'Bem-vindos!', 'group_id' => $gid])->assertCreated();

        $guest = $this->member('Visitante');
        $this->getJson("/api/v1/cultura/posts?group_id=$gid")->assertForbidden();
        $this->postJson("/api/v1/cultura/me/groups/$gid/join")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson('/api/v1/cultura/me/posts', ['body' => 'Oi', 'group_id' => $gid])->assertStatus(403);

        $this->as($owner)->getJson("/api/v1/cultura/me/groups/$gid/members")->assertOk()->assertJsonPath('data.0.status', 'pending');
        $this->postJson("/api/v1/cultura/me/groups/$gid/members/{$guest->id}", ['action' => 'approve'])->assertNoContent();
        $this->as($guest)->getJson("/api/v1/cultura/posts?group_id=$gid")->assertOk()->assertJsonCount(1, 'data');
        $pid = $this->postJson('/api/v1/cultura/me/posts', ['body' => 'Valeu por aceitar!', 'group_id' => $gid])->assertCreated()->json('data.id');
        // Moderação do grupo apaga e bane
        $this->as($owner)->deleteJson("/api/v1/cultura/me/posts/$pid")->assertNoContent();
        $this->postJson("/api/v1/cultura/me/groups/$gid/members/{$guest->id}", ['action' => 'ban'])->assertNoContent();
        $this->as($guest)->postJson("/api/v1/cultura/me/groups/$gid/join")->assertStatus(403)->assertJsonPath('error', 'banned_from_group');
        $this->as($owner)->deleteJson("/api/v1/cultura/me/groups/$gid/join")->assertStatus(422)->assertJsonPath('error', 'owner_cannot_leave');
    }

    public function test_bookings_show_contact_only_to_artist_and_reply_flow(): void
    {
        Event::fake([MessengerEvent::class]);
        $artist = $this->artist();
        $pid = CultureProfile::where('user_id', $artist->id)->value('id');
        $teen = $this->member('Teen', '16-17');
        $payload = ['event_type' => 'bar', 'event_date' => now()->addDays(20)->toDateString(), 'municipality_id' => $this->bsb, 'venue' => 'Bar do Zé', 'audience' => 80, 'duration_min' => 90,
            'budget_cents' => 120000, 'message' => 'Queremos show de sexta no bar.', 'contact_name' => 'Zé do Bar', 'contact_phone' => '(61) 98888-7777', 'accept_privacy' => true];
        $this->postJson("/api/v1/cultura/me/artists/$pid/bookings", $payload)->assertStatus(403)->assertJsonPath('error', 'adult_required');

        $client = $this->member('Contratante');
        $bid = $this->postJson("/api/v1/cultura/me/artists/$pid/bookings", $payload)->assertCreated()->assertJsonPath('data.contact', null)->json('data.id');
        Event::assertDispatched(MessengerEvent::class, fn ($e) => $e->name === 'cultura.booking' && $e->userIds === [$artist->id]);

        $this->as($artist)->getJson('/api/v1/cultura/me/bookings/received')->assertOk()->assertJsonPath('data.0.contact.phone', '61988887777');
        $this->assertNotSame('61988887777', DB::table('culture_bookings')->value('contact_phone'));
        $this->getJson('/api/v1/cultura/me')->assertOk()->assertJsonPath('data.counts.new_bookings', 1);
        $this->postJson("/api/v1/cultura/me/bookings/$bid/reply", ['status' => 'accepted', 'reply' => 'Fechado! Levo o som.', 'quote_cents' => 140000])->assertOk();
        $this->as($client)->getJson('/api/v1/cultura/me/bookings/sent')->assertOk()->assertJsonPath('data.0.status', 'accepted')->assertJsonPath('data.0.quote_cents', 140000)->assertJsonPath('data.0.contact', null);

        // Show na agenda, "vou" e cancelamento avisa quem vai
        $sid = $this->as($artist)->postJson('/api/v1/cultura/me/shows', ['title' => 'Lançamento do EP', 'starts_at' => now()->addDays(15)->toDateTimeString(), 'venue' => 'Praça do Cidadão', 'municipality_id' => $this->bsb, 'free' => true])
            ->assertCreated()->json('data.id');
        $this->as($client)->postJson("/api/v1/cultura/me/shows/$sid/rsvp", ['going' => true])->assertOk()->assertJsonPath('data.going_count', 1);
        $this->getJson('/api/v1/cultura/shows')->assertOk()->assertJsonPath('data.0.title', 'Lançamento do EP');
        $this->as($artist)->postJson("/api/v1/cultura/me/shows/$sid/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        Event::assertDispatched(MessengerEvent::class, fn ($e) => $e->name === 'cultura.show_cancelled' && in_array($client->id, $e->userIds, true));
    }

    public function test_reports_moderation_ban_and_verify(): void
    {
        $artist = $this->artist();
        $pid = $this->postJson('/api/v1/cultura/me/posts', ['body' => 'Post problemático'])->assertCreated()->json('data.id');
        $this->as($this->member('Denunciante'))->postJson('/api/v1/cultura/me/reports', ['target_type' => 'post', 'target_id' => $pid, 'reason' => 'hate', 'details' => 'Ofensa'])->assertNoContent();

        $mod = User::factory()->withRole('moderator')->create();
        $rep = $this->as($mod)->getJson('/api/v1/admin/cultura/reports')->assertOk()->assertJsonPath('data.0.snapshot.body', 'Post problemático');
        $this->postJson('/api/v1/admin/cultura/reports/'.$rep->json('data.0.id').'/resolve', ['action' => 'hide', 'reason' => 'Discurso de ódio'])->assertNoContent();
        $this->assertSame('hidden', CulturePost::find($pid)->status);
        $this->getJson("/api/v1/cultura/posts/$pid")->assertNotFound();

        $profileId = CultureProfile::where('user_id', $artist->id)->value('id');
        $this->postJson("/api/v1/admin/cultura/profiles/$profileId/verify", ['verified' => true])->assertOk()->assertJsonPath('data.verified', true);
        $this->postJson("/api/v1/admin/cultura/members/{$artist->id}/ban", ['banned' => true, 'reason' => 'Reincidência'])->assertNoContent();
        $this->getJson('/api/v1/cultura/artists/banda-acida-da-ceilandia')->assertNotFound();
        $this->as($artist)->postJson('/api/v1/cultura/me/posts', ['body' => 'Voltei'])->assertStatus(403)->assertJsonPath('error', 'banned');
        $this->as(User::factory()->withRole('passenger')->create())->getJson('/api/v1/admin/cultura/reports')->assertForbidden();
    }

    public function test_incentive_project_budget_advisory_and_notes(): void
    {
        Event::fake([MessengerEvent::class]);
        $commercial = User::factory()->withRole('commercial_manager')->create();
        $planId = $this->as($commercial)->postJson('/api/v1/admin/cultura/plans', ['name' => 'Assessoria completa', 'description' => 'Da escrita à prestação de contas.', 'price_cents' => null, 'is_active' => true])
            ->assertOk()->assertJsonPath('data.price_cents', null)->json('data.id');
        $this->getJson('/api/v1/cultura/plans')->assertOk()->assertJsonPath('data.0.name', 'Assessoria completa');

        $artist = $this->artist();
        $id = $this->postJson('/api/v1/cultura/me/projects', [
            'title' => 'Circulação da Banda Ácida nas RAs', 'program' => 'fac_df', 'area' => 'musica', 'call_name' => 'FAC — edital de circulação',
            'budget' => [['category' => 'production', 'description' => 'Cachê dos músicos', 'unit' => 'show', 'qty' => 5, 'unit_cents' => 200000], ['category' => 'accessibility', 'description' => 'Intérprete de Libras', 'unit' => 'show', 'qty' => 5, 'unit_cents' => 50000], ['category' => 'xxx', 'description' => 'Transporte', 'qty' => 1, 'unit_cents' => 80000]],
            'checklist' => ['portfolio', 'id', 'nada'],
        ])->assertCreated()->assertJsonPath('data.total_cents', 1330000)->assertJsonPath('data.checklist', ['portfolio', 'id'])->assertJsonPath('data.budget.2.category', 'other')->json('data.id');
        $this->getJson("/api/v1/cultura/me/projects/$id")->assertOk()->assertJsonPath('data.missing.0', 'Resumo')->assertJsonPath('data.totals.0.key', 'production');

        $this->postJson("/api/v1/cultura/me/projects/$id/advisory", ['plan_id' => $planId, 'message' => 'Preciso de ajuda com o orçamento.', 'accept_terms' => true])->assertCreated()->assertJsonPath('data.status', 'requested');
        $this->postJson("/api/v1/cultura/me/projects/$id/advisory", ['accept_terms' => true])->assertStatus(422)->assertJsonPath('error', 'already_requested');

        $advisor = User::factory()->withRole('culture_advisor')->create();
        $adv = $this->as($advisor)->getJson('/api/v1/admin/cultura/advisories')->assertOk()->assertJsonPath('data.0.project.id', $id);
        $this->patchJson('/api/v1/admin/cultura/advisories/'.$adv->json('data.0.id'), ['status' => 'in_progress', 'stage' => 'budget', 'quote_cents' => 90000, 'assign_me' => true])->assertOk()->assertJsonPath('data.stage', 'budget');
        $this->postJson("/api/v1/cultura/me/projects/$id/notes", ['body' => 'Conferir teto por item no edital.', 'internal' => true])->assertCreated();
        $this->postJson("/api/v1/cultura/me/projects/$id/notes", ['body' => 'Mande o portfólio em PDF, por favor.'])->assertCreated();
        $this->getJson("/api/v1/cultura/me/projects/$id")->assertOk()->assertJsonCount(2, 'data.notes');

        $this->as($artist)->getJson("/api/v1/cultura/me/projects/$id")->assertOk()->assertJsonCount(1, 'data.notes')->assertJsonPath('data.notes.0.from_team', true)
            ->assertJsonPath('data.advisory.quote_cents', 90000)->assertJsonPath('data.status', 'advising');
        $this->as($this->member('Curioso'))->getJson("/api/v1/cultura/me/projects/$id")->assertNotFound();
    }

    public function test_profile_photo_becomes_webp_avatar(): void
    {
        $this->artist();
        $im = imagecreatetruecolor(800, 800);
        $p = tempnam(sys_get_temp_dir(), 'a').'.jpg';
        imagejpeg($im, $p, 90);
        $this->post('/api/v1/cultura/me/profile/photo', ['role' => 'avatar', 'photo' => new UploadedFile($p, 'foto.jpg', 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/api/v1/cultura/artists/banda-acida-da-ceilandia')->assertOk()->assertJsonPath('data.avatar.status', 'ready');
    }

    public function test_cascading_filter_by_segment_occupation_state_city_and_region(): void
    {
        $valparaiso = Municipality::where('slug', 'valparaiso-de-goias-go')->value('id');
        $ceilandia = DB::table('administrative_regions')->where('slug', 'df-ceilandia')->value('id');
        $this->assertSame('GO', Municipality::find($valparaiso)->uf);   // uf preenchida pelo model

        $this->artist(['administrative_region_id' => $ceilandia]);                                  // banda -> Música (DF, Ceilândia)
        $this->member('Artesã');
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'artisan', 'name' => 'Dona Lia Cerâmica', 'segments' => ['artesanato', 'trad_populares'], 'occupations' => ['ceramist'], 'municipality_id' => $valparaiso])
            ->assertOk()->assertJsonPath('data.segment', 'artesanato')->assertJsonPath('data.segments.1.label', 'Culturas Tradicionais e Populares');
        $this->member('MC');
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'mc', 'name' => 'MC Quebrada Viva', 'occupations' => ['composer'], 'municipality_id' => $valparaiso])->assertOk()->assertJsonPath('data.segment', 'hip_hop');

        $this->getJson('/api/v1/cultura/artists?segment=artesanato&uf=GO')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Dona Lia Cerâmica');
        $this->getJson('/api/v1/cultura/artists?kind=composer')->assertOk()->assertJsonPath('meta.total', 1);                 // atuação secundária conta
        $this->getJson('/api/v1/cultura/artists?uf=DF')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/cultura/artists?municipality_id={$this->bsb}&region_id={$ceilandia}")->assertOk()->assertJsonPath('meta.total', 1);

        $f = $this->getJson('/api/v1/cultura/artists/facets?uf=GO')->assertOk();
        $this->assertEqualsCanonicalizing(['artesanato', 'trad_populares', 'hip_hop'], collect($f->json('data.segments'))->pluck('key')->all());
        $this->assertSame([['uf' => 'DF', 'count' => 1], ['uf' => 'GO', 'count' => 2]], collect($f->json('data.ufs'))->map(fn ($x) => ['uf' => $x['uf'], 'count' => $x['count']])->sortBy('uf')->values()->all());
        $this->assertSame([$valparaiso], collect($f->json('data.municipalities'))->pluck('id')->all());
        $this->getJson("/api/v1/cultura/artists/facets?municipality_id={$this->bsb}")->assertOk()->assertJsonPath('data.regions.0.id', $ceilandia);
        $this->getJson('/api/v1/cultura/catalog')->assertOk()->assertJsonPath('data.segments.musica', 'Música')->assertJsonPath('data.kind_segment.artisan', 'artesanato');
    }

    public function test_agent_location_needs_consent_and_admin_map_shows_points_and_city_bubbles(): void
    {
        $valparaiso = Municipality::where('slug', 'valparaiso-de-goias-go')->first();
        $valparaiso->update(['center_lat' => -16.07, 'center_lng' => -47.98]);

        $this->artist(['geo_consent' => true, 'lat' => -15.812345, 'lng' => -48.109876, 'geo_source' => 'gps']);
        $this->getJson('/api/v1/cultura/me')->assertOk()->assertJsonPath('data.profile.lat', -15.81)->assertJsonPath('data.profile.geo_consent', true);
        $this->getJson('/api/v1/cultura/artists/banda-acida-da-ceilandia')->assertOk()->assertJsonMissingPath('data.lat');           // nunca público
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'band', 'name' => 'Banda Ácida da Ceilândia', 'lat' => 10, 'lng' => 10, 'geo_consent' => true])->assertStatus(422);   // fora do Brasil

        $this->member('Artesã');
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'artisan', 'name' => 'Dona Lia Cerâmica', 'municipality_id' => $valparaiso->id, 'geo_consent' => false, 'lat' => -16.0, 'lng' => -48.0])->assertOk();

        $this->as(User::factory()->withRole('passenger')->create())->getJson('/api/v1/admin/cultura/map')->assertForbidden();
        $map = $this->as(User::factory()->withRole('culture_advisor')->create())->getJson('/api/v1/admin/cultura/map')->assertOk();
        $map->assertJsonCount(1, 'data.points')->assertJsonPath('data.points.0.lat', -15.81)
            ->assertJsonPath('data.cities.0.name', 'Valparaíso de Goiás')->assertJsonPath('data.cities.0.count', 1)
            ->assertJsonPath('data.stats.total', 2)->assertJsonPath('data.stats.with_point', 1)->assertJsonPath('data.stats.city_only', 1);
        $this->getJson('/api/v1/admin/cultura/map?segment=artesanato&uf=GO')->assertOk()->assertJsonPath('data.stats.total', 1)->assertJsonCount(0, 'data.points');

        $csv = $this->get('/api/v1/admin/cultura/map.csv')->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Dona Lia Cerâmica;Artesão(ã)', $body);
        $this->assertStringNotContainsString('-15.81', $body);                                                                          // sem coordenada no CSV
    }
}
