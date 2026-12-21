<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Marketing\Services\MarketingTags;
use App\Domains\Marketing\Support\MarketingCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Tags de marketing de cada site (só IDs públicos) e arquivos de verificação de propriedade (ADR-089). */
class MarketingPublicController extends Controller
{
    public function __construct(private readonly MarketingTags $tags) {}

    /** GET /api/v1/marketing/tags/{site} — o site só carrega cada tag depois do consentimento da pessoa. */
    public function tags(string $site): JsonResponse
    {
        abort_unless(isset(MarketingCatalog::SITES[$site]), 404);

        return response()->json(['data' => $this->tags->forSite($site)])
            ->header('Cache-Control', 'public, max-age=300');
    }

    /** GET /api/v1/marketing/verification/{file} — google…html e BingSiteAuth.xml, servidos pelo nginx em cada site. */
    public function verification(string $file): Response
    {
        $hit = $this->tags->verificationFile($file);
        abort_unless($hit !== null, 404);

        return response($hit[1], 200, ['Content-Type' => $hit[0], 'Cache-Control' => 'public, max-age=3600', 'X-Robots-Tag' => 'noindex']);
    }
}
