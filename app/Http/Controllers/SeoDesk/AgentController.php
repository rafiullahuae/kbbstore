<?php

declare(strict_types=1);

namespace App\Http\Controllers\SeoDesk;

use App\Http\Controllers\Controller;
use App\Services\SeoDesk\SeoDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Claude's door to the SEO Desk (routes/seo-desk-api.php). The bearer key the
 * owner makes with "Connect Claude"; none set, or the wrong one, is a 401 with
 * nothing else said. Two things only: send a round (it WAITS for the owner,
 * through the same checks as a dropped file) and read the owner's decisions.
 */
final class AgentController extends Controller
{
    public function __construct(private SeoDesk $desk) {}

    public function round(Request $r): JsonResponse
    {
        if (! $this->desk->checkKey($r->bearerToken())) {
            return $this->denied();
        }

        $raw = (string) $r->getContent();
        $out = $this->desk->importText($raw, '');

        return response()->json($out, $out['saved'] === [] && $out['refused'] !== [] ? 422 : 200);
    }

    public function notes(Request $r): JsonResponse
    {
        if (! $this->desk->checkKey($r->bearerToken())) {
            return $this->denied();
        }

        return response()->json($this->desk->notes());
    }

    private function denied(): JsonResponse
    {
        return response()->json(['error' => 'Not authorised.'], 401);
    }
}
