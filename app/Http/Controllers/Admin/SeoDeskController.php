<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SeoDesk\SeoDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Store -> SEO Desk: the owner's approvals (routes/seo-desk-admin.php, capability seo.desk). */
final class SeoDeskController extends Controller
{
    public function __construct(private SeoDesk $desk) {}

    public function index(Request $r): JsonResponse
    {
        return response()->json($this->desk->screen((string) $r->query('status', 'pending')));
    }

    public function approve(Request $r, int $id): JsonResponse
    {
        $data = $r->validate([
            'publish' => ['sometimes', 'boolean'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:70'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:170'],
        ]);
        $out = $this->desk->apply($id, $data, $r->user('admin')?->id);

        return response()->json($out, $out['ok'] ? 200 : 422);
    }

    public function reject(Request $r, int $id): JsonResponse
    {
        $data = $r->validate(['note' => ['sometimes', 'nullable', 'string', 'max:1000']]);

        return $this->desk->reject($id, (string) ($data['note'] ?? ''), $r->user('admin')?->id)
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false, 'message' => 'This proposal has already been decided.'], 422);
    }

    /** "Connect Claude": a new key, shown once. Any older key stops working. */
    public function newKey(): JsonResponse
    {
        return response()->json(['key' => $this->desk->newKey()])->header('Cache-Control', 'no-store');
    }

    /** "Turn off": Claude can no longer send anything. */
    public function revokeKey(): JsonResponse
    {
        $this->desk->revokeKey();

        return response()->json(['ok' => true]);
    }

    /** The researcher's weekly file, dropped on the desk (its text, read in the browser). */
    public function import(Request $r): JsonResponse
    {
        $data = $r->validate([
            'text' => ['required', 'string', 'max:'.SeoDesk::MAX_FILE],
            'name' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $out = $this->desk->importText($data['text'], (string) ($data['name'] ?? ''));

        return response()->json($out, $out['saved'] === [] && $out['refused'] !== [] ? 422 : 200);
    }
}
