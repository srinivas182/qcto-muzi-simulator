<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Quality;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use App\Verification\VerificationDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** SF-4a-1: the academy's accreditation letter and its assessors' and moderators' SETA registrations and SLAs. */
final class VerificationDocumentController extends Controller
{
    public function __construct(private readonly VerificationDocuments $docs, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->docs->overview($this->tenant())]);
    }

    public function save(Request $request, string $user, string $role): JsonResponse
    {
        $data = $request->validate([
            'registration_number' => ['nullable', 'string', 'max:40'],
            'scope' => ['nullable', 'string', 'max:2000'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'sla_signed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $this->docs->save($this->staff($user), $role, $data, $this->actor($request));

        return $this->index();
    }

    public function upload(Request $request, string $user, string $role, string $kind): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || $this->docs->attach($this->staff($user), $role, $kind, $file, $this->actor($request)) === null) {
            throw ValidationException::withMessages(['file' => 'file_type']);
        }

        return $this->index();
    }

    public function download(Request $request, string $user, string $role, string $kind): Response
    {
        $reg = $this->docs->registration($this->staff($user), $role);

        return $this->file($this->docs->open($kind === 'sla' ? $reg?->sla_path : $reg?->letter_path, "{$role}_{$kind}", $this->actor($request)));
    }

    public function scope(Request $request): JsonResponse
    {
        $data = $request->validate(['scope' => ['nullable', 'string', 'max:2000']]);
        $this->docs->saveAccreditationScope($this->tenant(), $data['scope'] ?? null, $this->actor($request));

        return $this->index();
    }

    public function uploadLetter(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $this->docs->attachAccreditationLetter($this->tenant(), $file, $this->actor($request))) {
            throw ValidationException::withMessages(['file' => 'file_type']);
        }

        return $this->index();
    }

    public function letter(Request $request): Response
    {
        return $this->file($this->docs->open($this->tenant()->accreditation_letter_path, 'accreditation_letter', $this->actor($request)));
    }

    /** @param array{mime: string, name: string, data: string}|null $f */
    private function file(?array $f): Response
    {
        abort_if($f === null, 404);
        $name = preg_replace('/[^A-Za-z0-9 ._()-]+/', '', $f['name']) ?: 'document';

        return response($f['data'], 200, ['Content-Type' => $f['mime'], 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function staff(string $id): User
    {
        // RLS on role_user keeps this to people with a role at this academy; the service checks the role itself.
        abort_unless(Str::isUuid($id), 404);

        return User::query()->whereHas('roles')->findOrFail($id);
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
