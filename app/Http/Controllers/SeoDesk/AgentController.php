<?php

declare(strict_types=1);

namespace App\Http\Controllers\SeoDesk;

use App\Http\Controllers\Controller;
use App\Services\SeoDesk\SeoDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The research agent's two doors (routes/seo-desk-api.php): read the shop, send
 * proposals. A bearer key the owner creates on Store -> SEO Desk; no key set,
 * or the wrong one, is a 401 with nothing else said. Proposals only ever wait
 * for the owner: nothing here changes the shop.
 */
final class AgentController extends Controller
{
    public function __construct(private SeoDesk $desk) {}

    public function feed(Request $r, string $part): JsonResponse
    {
        if (! $this->desk->checkToken($r->bearerToken())) {
            return $this->denied();
        }

        return response()->json($this->desk->feed($part, (int) $r->query('page', 1)));
    }

    public function propose(Request $r): JsonResponse
    {
        if (! $this->desk->checkToken($r->bearerToken())) {
            return $this->denied();
        }

        if (strlen((string) $r->getContent()) > 1_500_000) {
            return response()->json(['error' => 'Too large. Send fewer proposals per call.'], 413);
        }

        $out = $this->desk->ingest($r->input('proposals'), (string) $r->input('batch', ''));

        return response()->json($out, $out['saved'] === [] && $out['refused'] !== [] ? 422 : 200);
    }

    private function denied(): JsonResponse
    {
        return response()->json(['error' => 'Not authorised.'], 401);
    }
}
