<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Documents\DocumentRegister;
use App\Documents\Letterhead;
use App\Models\Centre;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/** SF-3a: the academy letterhead, numbered documents and the public QR check. */
final class LetterheadTest extends AccessTestCase
{
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
    }

    public function test_the_academy_sets_its_letterhead_once_and_previews_it(): void
    {
        $h = $this->bearer($this->admin);
        $this->fresh()->putJson($this->url('/letterhead'), ['signatory_name' => 'Muzi Ndlovu', 'signatory_title' => 'Managing Director', 'seta' => 'Services SETA accredited', 'footer_note' => ''], $h)
            ->assertOk()->assertJsonPath('data.settings.signatory_name', 'Muzi Ndlovu')->assertJsonPath('data.settings.footer_note', null);
        $this->fresh()->post($this->url('/letterhead/images/signature'), ['file' => UploadedFile::fake()->image('sig.png', 300, 90)], $h + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.settings.signature', true);
        $this->fresh()->post($this->url('/letterhead/images/logo'), ['file' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')], $h + ['Accept' => 'application/json'])
            ->assertUnprocessable();
        // 20 Dec 2026: the page previews what was uploaded.
        $this->fresh()->get($this->url('/letterhead/images/signature'), $h)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->fresh()->get($this->url('/letterhead/images/logo'), $h)->assertNotFound(); // none yet

        $centre = app(TenantContext::class)->runAs($this->ubuntu, fn () => Centre::query()->create(['name' => 'Soweto'])->id);
        $this->fresh()->putJson($this->url("/letterhead/centres/{$centre}"), ['address' => '12 Vilakazi St, Orlando West, Soweto', 'phone' => '011 555 0101', 'email' => 'soweto@ubuntu.test'], $h)
            ->assertOk();

        $lh = app(TenantContext::class)->runAs($this->ubuntu, fn () => Letterhead::for($this->ubuntu->refresh(), Centre::query()->findOrFail($centre)));
        $this->assertStringStartsWith('data:image/png;base64,', (string) $lh['signatory']['signature']);
        $this->assertSame('12 Vilakazi St, Orlando West, Soweto', $lh['centre']['address'] ?? null);
        $this->assertSame('Services SETA accredited', $lh['seta']);

        $pdf = $this->fresh()->get($this->url('/letterhead/preview'), $h)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', (string) $pdf);
        $this->assertAudited('letterhead.signature_uploaded');

        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->getJson($this->url('/letterhead'), $this->bearer($facilitator))->assertForbidden();
    }

    public function test_an_issued_document_is_numbered_checked_by_qr_and_can_be_withdrawn(): void
    {
        $register = app(DocumentRegister::class);
        [$first, $second] = app(TenantContext::class)->runAs($this->ubuntu, function () use ($register): array {
            $a = $register->seal($register->reserve($this->ubuntu, 'letter', 'Letter of acceptance'), '%PDF-a');
            $b = $register->reserve($this->ubuntu, 'letter', 'Letter of acceptance');

            return [$a, $b];
        });
        $year = now()->format('Y');
        $this->assertSame("DOC-{$year}-000001", $first->number);
        $this->assertSame("DOC-{$year}-000002", $second->number);
        $this->assertSame(hash('sha256', '%PDF-a'), $first->sha256);
        $this->assertStringContainsString('/verify/'.$first->code, DocumentRegister::checkUrl($this->ubuntu, $first));
        $this->assertStringStartsWith('data:image/png;base64,', DocumentRegister::qr(DocumentRegister::checkUrl($this->ubuntu, $first)));

        // Anyone can check it: no sign-in, no personal data.
        $check = $this->fresh()->getJson($this->url('/verify/'.$first->code))->assertOk()->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.number', $first->number)->json('data');
        $this->assertSame(['number', 'title', 'academy', 'issued_on', 'status', 'withdrawn_on', 'signatures', 'full'], array_keys($check));
        $this->fresh()->getJson($this->url('/verify/'.str_repeat('x', 24)))->assertNotFound();

        // Another academy's host doesn't find it.
        $this->fresh()->getJson($this->url('/verify/'.$first->code, 'lebone.simuwork.test'))->assertNotFound();

        $this->fresh()->postJson($this->url("/documents/issued/{$first->id}/withdraw"), ['reason' => 'Issued to the wrong learner'], $this->bearer($this->admin))->assertOk();
        $this->fresh()->getJson($this->url('/verify/'.$first->code))->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->assertAudited('documents.withdrawn');
    }
}
