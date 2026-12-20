<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;

/** SF-4a-1: the accreditation letter and each assessor's and moderator's MICT registration, letter and SLA. */
final class VerificationDocumentsTest extends AccessTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    public function test_the_academy_keeps_registrations_letters_and_slas_with_expiry_warnings(): void
    {
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        [$assessor] = $this->person($this->ubuntu, 'assessor', ['name' => 'Lindiwe Assessor']);
        [$moderator] = $this->person($this->ubuntu, 'moderator', ['name' => 'Bongani Moderator']);
        DB::table('tenants')->where('id', $this->ubuntu->id)->update(['accreditation_number' => 'MICT/ACC/0042', 'accreditation_expires_at' => now()->addDays(30)->toDateString()]);
        $h = $this->bearer($admin) + ['Accept' => 'application/json'];

        $data = $this->fresh()->getJson($this->url('/verification/documents'), $h)->assertOk()->json('data');
        $this->assertSame(['expiring', false], [$data['accreditation']['state'], $data['accreditation']['letter']]);
        $people = collect($data['people'])->keyBy('name');
        $this->assertSame(['assessor'], array_keys($people['Lindiwe Assessor']['roles']));
        $this->assertSame(['missing', 'no_letter', 'no_sla'], $people['Bongani Moderator']['roles']['moderator']['problems']);

        $base = "/verification/registrations/{$assessor->id}/assessor";
        $this->fresh()->putJson($this->url($base), ['registration_number' => 'MICT-ASS-1234', 'scope' => 'Technical Support NQF 4', 'expires_on' => now()->addDays(45)->toDateString(), 'sla_signed_on' => now()->addDay()->toDateString()], $h)
            ->assertUnprocessable()->assertJsonValidationErrors('sla_signed_on'); // an SLA cannot be signed in the future
        $this->fresh()->putJson($this->url($base), ['registration_number' => 'MICT-ASS-1234', 'scope' => 'Technical Support NQF 4', 'expires_on' => now()->addDays(45)->toDateString(), 'sla_signed_on' => '2026-12-01'], $h)->assertOk();
        $this->fresh()->post($this->url("{$base}/letter"), ['file' => UploadedFile::fake()->createWithContent('letter.exe', 'MZ not a pdf')], $h)->assertUnprocessable();
        $this->fresh()->post($this->url("{$base}/letter"), ['file' => UploadedFile::fake()->createWithContent('MICT letter.pdf', self::PDF)], $h)->assertOk();
        $row = collect($this->fresh()->post($this->url("{$base}/sla"), ['file' => UploadedFile::fake()->createWithContent('SLA.pdf', self::PDF)], $h)->assertOk()->json('data.people'))
            ->firstWhere('name', 'Lindiwe Assessor')['roles']['assessor'];
        $this->assertSame(['MICT-ASS-1234', 'expiring', 45, ['expiring'], true, true], [$row['registration_number'], $row['state'], $row['days_left'], $row['problems'], $row['letter'], $row['sla']]);
        $file = $this->fresh()->get($this->url("{$base}/letter"), $h)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(self::PDF, $file->getContent());
        $this->assertStringNotContainsString('%PDF', (string) DB::table('practitioner_registrations')->value('letter_path')); // a path, not the file
        $this->assertAudited('verification.registration_saved');
        $this->assertAudited('verification.file_uploaded');
        $this->assertAudited('verification.file_viewed');

        // Only people who assess or moderate here get a registration.
        [$learner] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->putJson($this->url("/verification/registrations/{$learner->id}/assessor"), ['registration_number' => 'X'], $h)->assertNotFound();

        $this->fresh()->patchJson($this->url('/verification/accreditation'), ['scope' => 'Legacy qualification 78964 (NQF 5)'], $h)->assertOk()->assertJsonPath('data.accreditation.scope', 'Legacy qualification 78964 (NQF 5)');
        $this->fresh()->post($this->url('/verification/accreditation/letter'), ['file' => UploadedFile::fake()->createWithContent('accreditation.pdf', self::PDF)], $h)->assertOk()->assertJsonPath('data.accreditation.letter', true);
        $this->fresh()->get($this->url('/verification/accreditation/letter'), $h)->assertOk();

        // Another academy sees none of it.
        [, $other] = $this->person($this->lebone, 'tp_admin');
        $this->assertSame([], collect($this->fresh()->getJson($this->url('/verification/documents', 'lebone.simuwork.test'), $this->bearer($other))->assertOk()->json('data.people'))->where('name', 'Lindiwe Assessor')->all());
        $this->fresh()->get($this->url("{$base}/letter", 'lebone.simuwork.test'), $this->bearer($other))->assertNotFound();
        // An assessor cannot manage the academy's documents.
        [, $assessorToken] = $this->person($this->ubuntu, 'assessor');
        $this->fresh()->getJson($this->url('/verification/documents'), $this->bearer($assessorToken))->assertForbidden();
    }
}
