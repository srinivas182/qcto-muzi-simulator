<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Tenancy\TenantContext;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/** OPS-3: HQ corrects an academy staff member's email, and the email on an invitation that never arrived. */
final class StaffEmailsTest extends AccessTestCase
{
    public function test_ops3_hq_corrects_a_staff_email_and_an_invitation_goes_again_to_the_right_address(): void
    {
        Notification::fake();
        [, $super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $h = $this->bearer($super);
        $p = fn (string $path = '') => $this->url("/platform/providers/{$this->ubuntu->id}{$path}", self::HQ);
        [$admin] = $this->person($this->ubuntu, 'tp_admin', ['email' => 'thabo@ubuntu.test']);
        $this->person($this->ubuntu, 'facilitator', ['email' => 'lerato@ubuntu.test']);

        // An invitation to a mistyped address.
        $this->fresh()->postJson($p('/invitations'), ['name' => 'Ayanda Nkosi', 'email' => 'admin@mayura-acadmy.test'], $h)->assertCreated();
        $invited = $this->fresh()->getJson($p(), $h)->assertOk()->json('data.invited');
        $this->assertSame('admin@mayura-acadmy.test', $invited[0]['email']);

        $this->fresh()->putJson($p("/invitations/{$invited[0]['id']}/email"), ['email' => ' Ayanda@Mayura-Academy.test '], $h)->assertOk()
            ->assertJsonPath('data.invited.0.email', 'ayanda@mayura-academy.test')->assertJsonCount(1, 'data.invited');
        Notification::assertSentTo(new AnonymousNotifiable, InvitationLink::class, fn ($n, $ch, $to) => ($to->routes['mail'] ?? null) === 'ayanda@mayura-academy.test');
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($invited): void {
            $this->assertNotNull(Invitation::query()->findOrFail($invited[0]['id'])->revoked_at); // the old link stops working
        });

        // A staff member's address.
        $this->fresh()->putJson($p("/people/{$admin->id}/email"), ['email' => 'thabo.m@ubuntu.test'], $h)->assertOk();
        $this->assertSame('thabo.m@ubuntu.test', app(TenantContext::class)->runAs($this->ubuntu, fn () => User::query()->whereKey($admin->id)->value('email')));
        $this->fresh()->putJson($p("/people/{$admin->id}/email"), ['email' => 'LERATO@ubuntu.test'], $h)->assertStatus(422); // someone else's
        $this->fresh()->putJson($p("/people/{$admin->id}/email"), ['email' => 'not an email'], $h)->assertStatus(422);
        $this->assertAudited('staff.email_corrected');
        $this->assertAudited('staff.invitation_email_corrected');

        // Only HQ with providers.manage.
        [, $tp] = $this->person($this->ubuntu, 'tp_admin', ['email' => 'other@ubuntu.test']);
        $this->assertContains($this->fresh()->putJson($p("/people/{$admin->id}/email"), ['email' => 'x@ubuntu.test'], $this->bearer($tp))->status(), [401, 403, 404]);
    }
}
