<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Audit\AuditLogger;
use App\Documents\DocumentRegister;
use App\Documents\Induction;
use App\Documents\Letterhead;
use App\Documents\PdfDocument;
use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** SF-3a: the academy's letterhead (signatory, SETA line, logo, signature, centre contacts) and its issued documents. */
final class LetterheadController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly DocumentRegister $register) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'signatory_name' => ['sometimes', 'nullable', 'string', 'max:120'], 'signatory_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'seta' => ['sometimes', 'nullable', 'string', 'max:120'], 'footer_note' => ['sometimes', 'nullable', 'string', 'max:240'],
            'acceptance_auto' => ['sometimes', 'boolean'],
        ]);
        /** @var array{signatory_name?: string|null, signatory_title?: string|null, seta?: string|null, footer_note?: string|null, acceptance_auto?: bool} $data */
        Letterhead::save($this->tenant(), $data);
        $this->audit->record('letterhead.updated', $this->tenant(), null, ['fields' => array_keys($data)], $this->actor($request));

        return response()->json(['data' => $this->present()]);
    }

    /** The uploaded logo or signature, so the page can show a preview (20 Dec 2026). */
    public function image(string $which): Response
    {
        abort_unless(in_array($which, Letterhead::IMAGES, true), 404);
        $f = Letterhead::file($this->tenant(), $which);
        abort_if($f === null, 404);

        return response($f['bytes'], 200, ['Content-Type' => $f['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function upload(Request $request, string $which): JsonResponse
    {
        abort_unless(in_array($which, Letterhead::IMAGES, true), 404);
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        Letterhead::upload($this->tenant(), $which, $file);
        $this->audit->record("letterhead.{$which}_uploaded", $this->tenant(), null, [], $this->actor($request));

        return response()->json(['data' => $this->present()]);
    }

    public function removeImage(Request $request, string $which): JsonResponse
    {
        abort_unless(in_array($which, Letterhead::IMAGES, true), 404);
        Letterhead::remove($this->tenant(), $which);
        $this->audit->record("letterhead.{$which}_removed", $this->tenant(), null, [], $this->actor($request));

        return response()->json(['data' => $this->present()]);
    }

    /** SF-3c: the academy's own induction checklist items (null: back to the defaults). */
    public function inductionItems(Request $request): JsonResponse
    {
        $data = $request->validate(['items' => ['present', 'nullable', 'array', 'min:3', 'max:30'], 'items.*' => ['nullable', 'string', 'max:300']]);
        $items = $data['items'] === null ? null : array_values(array_filter($data['items'], 'is_string')); // blank lines arrive as null
        if ($items !== null && count(array_filter($items, fn (string $i) => trim($i) !== '')) < 3) {
            throw ValidationException::withMessages(['items' => 'Keep at least three items.']);
        }
        Induction::setItems($this->tenant(), $items);
        $this->audit->record('induction.items_changed', $this->tenant(), null, ['count' => $items === null ? 'default' : count($items)], $this->actor($request));

        return response()->json(['data' => $this->present()]);
    }

    public function centre(Request $request, Centre $centre): JsonResponse
    {
        $centre->fill($request->validate([
            'address' => ['nullable', 'string', 'max:250'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email:rfc', 'max:190'],
        ]))->save();

        return response()->json(['data' => $this->present()]);
    }

    /** A sample page on the letterhead (not registered). */
    public function preview(): Response
    {
        $tenant = $this->tenant();
        $sample = new IssuedDocument(['number' => 'DOC-SAMPLE', 'issued_at' => Carbon::now()]);
        $pdf = PdfDocument::render('documents.sample', ['lh' => Letterhead::for($tenant), 'doc' => $sample, 'qr' => DocumentRegister::qr('https://example.invalid/verify/sample')]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="letterhead-preview.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function withdraw(Request $request, IssuedDocument $document): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        abort_if($document->withdrawn_at !== null, 422, 'This document was already withdrawn.');
        $this->register->withdraw($document, $data['reason'], $this->actor($request));

        return response()->json(['data' => $this->present()]);
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $t = $this->tenant();

        return [
            'settings' => Letterhead::settings($t),
            'induction_items' => Induction::items($t), 'induction_default' => Induction::items($t) === Induction::DEFAULT_ITEMS,
            'academy' => ['name' => $t->legal_name ?: $t->name, 'registration' => $t->registration_number, 'accreditation' => $t->accreditation_number, 'sdp' => $t->qcto_sdp_code,
                'has_address' => collect($t->address)->filter()->isNotEmpty(), 'phone' => $t->contact_phone, 'email' => $t->contact_email],
            'centres' => Centre::query()->orderBy('created_at')->get()->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name, 'address' => $c->address, 'phone' => $c->phone, 'email' => $c->email])->values()->all(),
            'issued' => IssuedDocument::query()->latest('issued_at')->limit(30)->get()->map(fn (IssuedDocument $d) => [
                'id' => $d->id, 'number' => $d->number, 'title' => $d->title, 'issued_at' => $d->issued_at->toIso8601String(),
                'withdrawn_at' => $d->withdrawn_at?->toIso8601String(), 'withdrawn_reason' => $d->withdrawn_reason, 'check_url' => DocumentRegister::checkUrl($t, $d),
            ])->values()->all(),
        ];
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
