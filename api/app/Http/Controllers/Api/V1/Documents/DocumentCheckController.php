<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Documents\DocumentRegister;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** SF-3a: the public check behind each document's QR code. Shows no personal data. */
final class DocumentCheckController extends Controller
{
    public function __invoke(string $code, TenantContext $context): JsonResponse
    {
        $doc = IssuedDocument::query()->where('code', $code)->first();
        $tenant = $context->tenant();
        if ($doc === null || ! $tenant instanceof Tenant) {
            return response()->json(['message' => 'We could not find this document. Check that the whole code was scanned.'], 404);
        }

        return response()->json(['data' => DocumentRegister::publicView($doc, $tenant)], 200, ['Cache-Control' => 'no-store']);
    }
}
