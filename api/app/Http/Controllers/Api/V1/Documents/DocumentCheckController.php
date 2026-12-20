<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Documents\DocumentRegister;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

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

        // 5c-S: staff of this academy who are signed in also see each signing record (IP, device, location, map).
        $user = auth('sanctum')->user();
        $full = $user instanceof User && $user->tenant_id === $tenant->id && $user->hasPermission('learners.view');

        return response()->json(['data' => DocumentRegister::publicView($doc, $tenant) + ['signatures' => DocumentRegister::signatures($doc, $full), 'full' => $full]], 200, ['Cache-Control' => 'no-store']);
    }

    /** 5c-S: check a copy: does this file match the document exactly as it was issued and signed? */
    public function file(Request $request, string $code): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:20480']]);
        $doc = IssuedDocument::query()->where('code', $code)->first();
        abort_if($doc === null, 404, 'We could not find this document.');
        /** @var UploadedFile $f */
        $f = $request->file('file');

        return response()->json(['data' => ['matches' => DocumentRegister::matches($doc, (string) file_get_contents($f->getRealPath()))]], 200, ['Cache-Control' => 'no-store']);
    }
}
