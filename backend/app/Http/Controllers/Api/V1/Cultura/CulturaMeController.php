<?php

namespace App\Http\Controllers\Api\V1\Cultura;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Culture\Models\CultureActivity;
use App\Domains\Culture\Models\CultureBooking;
use App\Domains\Culture\Models\CultureCredential;
use App\Domains\Culture\Models\CultureComment;
use App\Domains\Culture\Models\CultureGroup;
use App\Domains\Culture\Models\CultureMedia;
use App\Domains\Culture\Models\CulturePost;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureShow;
use App\Domains\Culture\Services\CultureGigService;
use App\Domains\Culture\Services\CultureMediaService;
use App\Domains\Culture\Services\CultureProfileService;
use App\Domains\Culture\Services\CultureResumeService;
use App\Domains\Culture\Support\ResumeCatalog;
use App\Domains\Culture\Services\CultureSocialService;
use App\Domains\Culture\Support\CultureCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cultura da Quebrada — área logada: perfil, links, publicações, rede, grupos, shows e orçamentos. */
class CulturaMeController extends Controller
{
    public function __construct(
        private readonly CultureProfileService $profiles,
        private readonly CultureSocialService $social,
        private readonly CultureGigService $gigs,
        private readonly CultureMediaService $media,
    ) {}

    private function photoRule(): array
    {
        return ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))];
    }

    // Participante e perfil

    public function me(Request $r): JsonResponse
    {
        $m = $this->profiles->member($r->user());
        $p = CultureProfile::with(['avatar', 'cover', 'links', 'municipality:id,name,uf', 'region:id,name', 'member'])->where('user_id', $r->user()->id)->first();

        return response()->json(['data' => [
            'member' => $m ? [...$m->only(['display_name', 'age_band', 'municipality_id']), 'municipality' => ($mm = $m->municipality_id ? Municipality::find($m->municipality_id, ['id', 'name', 'uf']) : null) ? ['name' => $mm->name, 'uf' => $mm->uf] : null, 'adult' => $m->adult(), 'banned' => (bool) $m->banned_at] : null,
            'profile' => $p ? [...$p->card(), ...$p->only(['bio', 'members', 'since_year', 'municipality_id', 'administrative_region_id', 'available_for_hire', 'fee_from_cents', 'fee_to_cents', 'fee_notes', 'status', 'lat', 'lng', 'geo_source']),
                'geo_consent' => (bool) $p->geo_consent_at,
                'tags' => $p->tags ?? [], 'segment_keys' => $p->segments ?? [], 'occupation_keys' => $p->occupations ?? [], 'links' => $p->links->map->toApiArray()->values()] : null,
            'counts' => $p ? [
                'new_bookings' => CultureBooking::where('culture_profile_id', $p->id)->where('status', 'new')->count(),
            ] : ['new_bookings' => 0],
        ]]);
    }

    public function saveMember(Request $r): JsonResponse
    {
        $d = $r->validate(['display_name' => ['required', 'string', 'min:2', 'max:60'], 'age_band' => ['nullable', Rule::in(['16-17', '18+'])], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'accept_terms' => ['nullable', 'boolean']]);
        $m = $this->profiles->saveMember($r->user(), $d);

        return response()->json(['data' => [...$m->only(['display_name', 'age_band', 'municipality_id']), 'adult' => $m->adult()]]);
    }

    public function saveProfile(Request $r): JsonResponse
    {
        $y = (int) now()->format('Y');
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(CultureCatalog::KINDS))], 'name' => ['required', 'string', 'min:2', 'max:80'], 'slug' => ['nullable', 'string', 'max:50'],
            'headline' => ['nullable', 'string', 'max:140'], 'bio' => ['nullable', 'string', 'max:3000'], 'tags' => ['nullable', 'array', 'max:8'], 'tags.*' => ['string'],
            'segments' => ['nullable', 'array', 'max:4'], 'segments.*' => [Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'occupations' => ['nullable', 'array', 'max:4'], 'occupations.*' => [Rule::in(array_keys(CultureCatalog::KINDS))],
            'members' => ['nullable', 'array', 'max:20'], 'members.*.name' => ['nullable', 'string', 'max:60'], 'members.*.role' => ['nullable', 'string', 'max:60'],
            'since_year' => ['nullable', 'integer', 'min:1900', "max:{$y}"], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'], 'available_for_hire' => ['nullable', 'boolean'],
            'geo_consent' => ['nullable', 'boolean'], 'lat' => ['nullable', 'numeric', 'between:-34,6', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-74.5,-28.5', 'required_with:lat'],
            'geo_source' => ['nullable', Rule::in(['gps', 'pin'])],
            'fee_from_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'fee_to_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'fee_notes' => ['nullable', 'string', 'max:200'],
        ]);
        $p = $this->profiles->saveProfile($r->user(), $d);

        return response()->json(['data' => $p->load(['avatar', 'cover', 'links', 'member'])->card()]);
    }

    public function saveLinks(Request $r): JsonResponse
    {
        $d = $r->validate(['links' => ['present', 'array'], 'links.*.platform' => ['required', Rule::in(array_keys(CultureCatalog::PLATFORMS))], 'links.*.url' => ['required', 'string', 'max:255'], 'links.*.featured' => ['nullable', 'boolean']]);
        $p = CultureProfile::where('user_id', $r->user()->id)->firstOrFail();

        return response()->json(['data' => $this->profiles->saveLinks($p, $d['links'])]);
    }

    /** POST /cultura/me/profile/photo  role=avatar|cover */
    public function profilePhoto(Request $r): JsonResponse
    {
        $d = $r->validate(['role' => ['required', Rule::in(['avatar', 'cover'])], 'photo' => $this->photoRule(), 'alt' => ['nullable', 'string', 'max:160']]);
        $p = CultureProfile::where('user_id', $r->user()->id)->firstOrFail();

        return response()->json(['data' => $this->media->upload('profile', $p->id, $d['role'], $r->file('photo'), $d['alt'] ?? null)->toApiArray()], 201);
    }

    public function mediaStatus(Request $r, int $id): JsonResponse
    {
        $m = CultureMedia::findOrFail($id);
        $ok = match ($m->owner_type) {
            'profile' => CultureProfile::whereKey($m->owner_id)->where('user_id', $r->user()->id)->exists(),
            'post' => CulturePost::whereKey($m->owner_id)->where('user_id', $r->user()->id)->exists(),
            default => false,
        };
        abort_unless($ok, 404);

        return response()->json(['data' => $m->toApiArray()]);
    }

    // Publicações

    public function createPost(Request $r): JsonResponse
    {
        $d = $r->validate([
            'body' => ['required', 'string', 'min:1', 'max:3000'], 'kind' => ['nullable', Rule::in(['post', 'work', 'release'])], 'work_title' => ['nullable', 'string', 'max:120'],
            'link_url' => ['nullable', 'string', 'max:255'], 'group_id' => ['nullable', 'integer'], 'as_profile' => ['nullable', 'boolean'], 'show_id' => ['nullable', 'integer'], 'comments_closed' => ['nullable', 'boolean'],
        ]);
        $p = $this->social->createPost($r->user(), $d);

        return response()->json(['data' => $this->social->serialize(collect([$p->load(CultureSocialService::POST_WITH)]), $r->user()->id)[0]], 201);
    }

    public function postPhoto(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['photo' => $this->photoRule(), 'alt' => ['nullable', 'string', 'max:160']]);
        $p = CulturePost::where('user_id', $r->user()->id)->findOrFail($id);

        return response()->json(['data' => $this->media->upload('post', $p->id, 'gallery', $r->file('photo'), $d['alt'] ?? null)->toApiArray()], 201);
    }

    public function deletePost(Request $r, int $id): Response
    {
        $this->social->deletePost($r->user(), CulturePost::findOrFail($id));

        return response()->noContent();
    }

    public function like(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->social->toggleLike($r->user(), $id)]);
    }

    public function comment(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);
        $c = $this->social->comment($r->user(), $id, $d['body']);

        return response()->json(['data' => $c->load('author')->toApiArray($r->user()->id)], 201);
    }

    public function deleteComment(Request $r, int $id): Response
    {
        $this->social->deleteComment($r->user(), CultureComment::findOrFail($id));

        return response()->noContent();
    }

    public function follow(Request $r, int $profileId): JsonResponse
    {
        return response()->json(['data' => $this->social->toggleFollow($r->user(), CultureProfile::active()->findOrFail($profileId))]);
    }

    public function following(Request $r): JsonResponse
    {
        $ids = DB::table('culture_follows')->where('user_id', $r->user()->id)->pluck('culture_profile_id');

        return response()->json(['data' => CultureProfile::active()->whereIn('id', $ids)->with(['avatar', 'cover', 'links', 'municipality:id,name,uf', 'region:id,name', 'member'])->orderBy('name')->get()->map->card()->values()]);
    }

    public function feed(Request $r): JsonResponse
    {
        $f = $r->validate(['before' => ['nullable', 'integer']]);
        $this->profiles->requireMember($r->user());
        $res = $this->social->feed($r->user(), $f['before'] ?? null);

        return response()->json(['data' => $res['data'], 'meta' => ['following' => $res['following']]]);
    }

    public function report(Request $r): Response
    {
        $d = $r->validate(['target_type' => ['required', Rule::in(['profile', 'post', 'comment', 'group', 'show'])], 'target_id' => ['required', 'integer'], 'reason' => ['required', Rule::in(array_keys(CultureCatalog::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        $this->social->report($r->user(), $d['target_type'], $d['target_id'], $d['reason'], $d['details'] ?? null);

        return response()->noContent();
    }

    // Grupos

    public function myGroups(Request $r): JsonResponse
    {
        $mine = DB::table('culture_group_members')->where('user_id', $r->user()->id)->get()->keyBy('culture_group_id');

        return response()->json(['data' => CultureGroup::whereIn('id', $mine->keys())->with('avatar')->get()->map(fn ($g) => $g->card($mine[$g->id]->status, $mine[$g->id]->role))->values()]);
    }

    public function createGroup(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:80'], 'description' => ['required', 'string', 'min:10', 'max:500'], 'rules' => ['nullable', 'string', 'max:3000'],
            'tags' => ['nullable', 'array', 'max:6'], 'tags.*' => ['string'], 'visibility' => ['required', Rule::in(['public', 'closed'])]]);
        $g = $this->social->createGroup($r->user(), $d);

        return response()->json(['data' => $g->card('active', 'owner')], 201);
    }

    public function updateGroup(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['name' => ['sometimes', 'string', 'min:3', 'max:80'], 'description' => ['sometimes', 'string', 'min:10', 'max:500'], 'rules' => ['nullable', 'string', 'max:3000'],
            'tags' => ['nullable', 'array', 'max:6'], 'tags.*' => ['string'], 'visibility' => ['sometimes', Rule::in(['public', 'closed'])]]);

        return response()->json(['data' => $this->social->updateGroup($r->user(), CultureGroup::findOrFail($id), $d)->card()]);
    }

    public function joinGroup(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => ['status' => $this->social->join($r->user(), CultureGroup::findOrFail($id))]]);
    }

    public function leaveGroup(Request $r, int $id): Response
    {
        $this->social->leave($r->user(), CultureGroup::findOrFail($id));

        return response()->noContent();
    }

    public function groupMembers(Request $r, int $id): JsonResponse
    {
        $g = CultureGroup::findOrFail($id);
        abort_unless($this->social->isGroupMod($g->id, $r->user()->id), 403);

        return response()->json(['data' => DB::table('culture_group_members')->join('culture_members', 'culture_members.user_id', '=', 'culture_group_members.user_id')
            ->where('culture_group_id', $g->id)->orderByRaw("case status when 'pending' then 0 when 'active' then 1 else 2 end")->orderBy('culture_group_members.created_at')
            ->limit(500)->get(['culture_group_members.user_id', 'culture_members.display_name as name', 'role', 'status', 'culture_group_members.created_at'])]);
    }

    public function manageMember(Request $r, int $id, int $userId): Response
    {
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject', 'ban', 'unban', 'promote', 'demote', 'transfer'])]]);
        $this->social->manageMember($r->user(), CultureGroup::findOrFail($id), $userId, $d['action']);

        return response()->noContent();
    }

    // Shows

    private function showRules(): array
    {
        return ['title' => ['required', 'string', 'min:3', 'max:120'], 'starts_at' => ['required', 'date'], 'venue' => ['required', 'string', 'min:2', 'max:120'], 'address' => ['nullable', 'string', 'max:160'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'], 'free' => ['nullable', 'boolean'],
            'ticket_info' => ['nullable', 'string', 'max:120'], 'ticket_url' => ['nullable', 'string', 'max:255']];
    }

    public function myShows(Request $r): JsonResponse
    {
        $p = $this->gigs->myProfile($r->user());

        return response()->json(['data' => CultureShow::where('culture_profile_id', $p->id)->with(['profile.avatar', 'municipality:id,name,uf', 'region:id,name'])->orderByDesc('starts_at')->limit(100)->get()->map->card()->values()]);
    }

    public function createShow(Request $r): JsonResponse
    {
        $s = $this->gigs->saveShow($r->user(), $r->validate($this->showRules()));

        return response()->json(['data' => $s->load(['profile.avatar', 'municipality', 'region'])->card()], 201);
    }

    public function updateShow(Request $r, int $id): JsonResponse
    {
        $s = $this->gigs->saveShow($r->user(), $r->validate($this->showRules()), CultureShow::findOrFail($id));

        return response()->json(['data' => $s->load(['profile.avatar', 'municipality', 'region'])->card()]);
    }

    public function cancelShow(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->gigs->cancelShow($r->user(), CultureShow::findOrFail($id))->card()]);
    }

    public function rsvp(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['going' => ['required', 'boolean']]);

        return response()->json(['data' => $this->gigs->rsvp($r->user(), CultureShow::findOrFail($id), (bool) $d['going'])]);
    }

    // Orçamentos

    public function requestBooking(Request $r, int $profileId): JsonResponse
    {
        $d = $r->validate([
            'event_type' => ['required', Rule::in(array_keys(CultureCatalog::EVENT_TYPES))], 'event_date' => ['required', 'date', 'after_or_equal:today'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'venue' => ['nullable', 'string', 'max:120'], 'audience' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'duration_min' => ['nullable', 'integer', 'min:10', 'max:1440'], 'budget_cents' => ['nullable', 'integer', 'min:0'], 'message' => ['required', 'string', 'min:10', 'max:2000'],
            'contact_name' => ['required', 'string', 'min:2', 'max:80'], 'contact_phone' => ['nullable', 'string', 'max:20', 'required_without:contact_email'],
            'contact_email' => ['nullable', 'email', 'max:120', 'required_without:contact_phone'], 'accept_privacy' => ['accepted'],
        ]);
        $b = $this->gigs->requestBooking($r->user(), CultureProfile::findOrFail($profileId), $d);

        return response()->json(['data' => $b->load('profile')->toApiArray(false)], 201);
    }

    public function sentBookings(Request $r): JsonResponse
    {
        return response()->json(['data' => CultureBooking::where('user_id', $r->user()->id)->with(['profile', 'municipality:id,name'])->latest()->limit(100)->get()->map(fn ($b) => $b->toApiArray(false))->values()]);
    }

    public function receivedBookings(Request $r): JsonResponse
    {
        $p = $this->gigs->myProfile($r->user());

        return response()->json(['data' => CultureBooking::where('culture_profile_id', $p->id)->with(['profile', 'municipality:id,name'])->latest()->limit(200)->get()->map(fn ($b) => $b->toApiArray(true))->values()]);
    }

    public function replyBooking(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['status' => ['required', Rule::in(['replied', 'accepted', 'declined'])], 'reply' => ['required', 'string', 'min:2', 'max:2000'], 'quote_cents' => ['nullable', 'integer', 'min:0']]);

        return response()->json(['data' => $this->gigs->reply($r->user(), CultureBooking::with(['profile', 'municipality'])->findOrFail($id), $d)->toApiArray(true)]);
    }

    public function readBooking(Request $r, int $id): Response
    {
        $p = $this->gigs->myProfile($r->user());
        CultureBooking::where('culture_profile_id', $p->id)->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function cancelBooking(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->gigs->cancelBooking($r->user(), CultureBooking::with(['profile', 'municipality'])->findOrFail($id))->toApiArray(false)]);
    }

    // Currículo (formação, certificados, prêmios, editais e trajetória)

    private function myProfile(Request $r): CultureProfile
    {
        return CultureProfile::where('user_id', $r->user()->id)->firstOrFail();
    }

    /** GET /cultura/me/resume */
    public function resume(Request $r, CultureResumeService $resume): JsonResponse
    {
        $p = $this->myProfile($r);

        return response()->json(['data' => [
            'credentials' => CultureCredential::where('culture_profile_id', $p->id)->with('media')->orderBy('sort')->get()->map->toApiArray()->values(),
            'activities' => CultureActivity::where('culture_profile_id', $p->id)->with('municipality:id,name,uf')->orderByDesc('current')->orderByDescNullsLast('start_year')->orderByDescNullsLast('start_month')->get()->map->toApiArray()->values(),
            'counts' => $resume->counts($p->id),
        ], 'meta' => ['credential_types' => ResumeCatalog::CREDENTIAL_TYPES, 'sections' => ResumeCatalog::SECTIONS, 'diploma_levels' => ResumeCatalog::DIPLOMA_LEVELS,
            'activity_kinds' => ResumeCatalog::ACTIVITY_KINDS, 'official_suffixes' => $resume->allowedSuffixes()]]);
    }

    private function credentialRules(): array
    {
        $y = (int) now()->year + 1;

        return ['type' => ['required', Rule::in(array_keys(ResumeCatalog::CREDENTIAL_TYPES))], 'title' => ['required', 'string', 'min:2', 'max:160'], 'issuer' => ['nullable', 'string', 'max:160'],
            'year' => ['nullable', 'integer', 'min:1900', "max:{$y}"], 'month' => ['nullable', 'integer', 'min:1', 'max:12'], 'level' => ['nullable', 'string', 'max:30'],
            'credential_code' => ['nullable', 'string', 'max:80'], 'url' => ['nullable', 'string', 'max:500'], 'description' => ['nullable', 'string', 'max:600']];
    }

    /** POST /cultura/me/credentials · PUT /cultura/me/credentials/{id} */
    public function saveCredential(Request $r, CultureResumeService $resume, ?int $id = null): JsonResponse
    {
        $p = $this->myProfile($r);
        $c = $id ? CultureCredential::where('culture_profile_id', $p->id)->findOrFail($id) : null;

        return response()->json(['data' => $resume->saveCredential($p, $r->validate($this->credentialRules()), $c)->toApiArray()], $c ? 200 : 201);
    }

    /** DELETE /cultura/me/credentials/{id} */
    public function deleteCredential(Request $r, CultureResumeService $resume, int $id): Response
    {
        $resume->deleteCredential(CultureCredential::where('culture_profile_id', $this->myProfile($r)->id)->findOrFail($id));

        return response()->noContent();
    }

    /** POST /cultura/me/credentials/{id}/photo — foto do certificado/diploma (substitui a anterior). */
    public function credentialPhoto(Request $r, int $id): JsonResponse
    {
        $c = CultureCredential::where('culture_profile_id', $this->myProfile($r)->id)->findOrFail($id);
        $d = $r->validate(['photo' => $this->photoRule()]);

        return response()->json(['data' => $this->media->upload('credential', $c->id, 'document', $r->file('photo'), "Documento: {$c->title}")->toApiArray()], 201);
    }

    /** POST /cultura/me/credentials/order  {ids: [...]} */
    public function reorderCredentials(Request $r, CultureResumeService $resume): Response
    {
        $d = $r->validate(['ids' => ['required', 'array', 'max:'.ResumeCatalog::MAX_CREDENTIALS], 'ids.*' => ['integer']]);
        $resume->reorderCredentials($this->myProfile($r), $d['ids']);

        return response()->noContent();
    }

    /** POST /cultura/me/activities · PUT /cultura/me/activities/{id} */
    public function saveActivity(Request $r, CultureResumeService $resume, ?int $id = null): JsonResponse
    {
        $p = $this->myProfile($r);
        $a = $id ? CultureActivity::where('culture_profile_id', $p->id)->findOrFail($id) : null;
        $y = (int) now()->year + 1;
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(ResumeCatalog::ACTIVITY_KINDS))], 'title' => ['required', 'string', 'min:2', 'max:160'],
            'organization' => ['nullable', 'string', 'max:160'], 'role' => ['nullable', 'string', 'max:120'], 'place' => ['nullable', 'string', 'max:120'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'start_year' => ['required', 'integer', 'min:1900', "max:{$y}"], 'start_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'end_year' => ['nullable', 'integer', 'min:1900', "max:{$y}"], 'end_month' => ['nullable', 'integer', 'min:1', 'max:12'], 'current' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'], 'url' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['data' => $resume->saveActivity($p, $d, $a)->toApiArray()], $a ? 200 : 201);
    }

    /** DELETE /cultura/me/activities/{id} */
    public function deleteActivity(Request $r, int $id): Response
    {
        CultureActivity::where('culture_profile_id', $this->myProfile($r)->id)->findOrFail($id)->delete();

        return response()->noContent();
    }
}
