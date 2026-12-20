<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Identity\ConsentService;
use App\Models\Centre;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;

/** CS-1: an academy invites staff with a role in every centre or chosen centres, and changes it later. */
final class AcademyStaffTest extends AccessTestCase
{
    private string $admin;

    private string $soweto;

    private string $durban;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        [$this->soweto, $this->durban] = app(TenantContext::class)->runAs($this->ubuntu, fn () => [
            Centre::query()->create(['name' => 'Soweto'])->id, Centre::query()->create(['name' => 'Durban'])->id,
        ]);
    }

    public function test_an_admin_invites_a_facilitator_for_one_centre_who_joins_and_is_moved_to_every_centre(): void
    {
        $list = $this->fresh()->postJson($this->url('/team'), ['name' => 'Lerato Dube', 'email' => 'Lerato@Ubuntu.test', 'role' => 'facilitator', 'centres' => [$this->soweto]], $this->bearer($this->admin))
            ->assertCreated()->json('data');
        $this->assertSame([['id' => $this->soweto, 'name' => 'Soweto']], $list['invited'][0]['centres']);
        $this->assertNotNull($list['invited'][0]['mail']['sent_at']); // 20 Dec 2026: the email was handed over
        $this->assertContains('facilitator', array_column($list['roles'], 'key'));
        $this->assertNotContains('learner', array_column($list['roles'], 'key'));
        $this->assertSame(['Soweto', 'Durban'], array_slice(array_column($list['centres'], 'name'), -2));
        $this->assertAudited('staff.invited');
        $url = '';
        Notification::assertSentOnDemand(InvitationLink::class, function (InvitationLink $n) use (&$url): bool {
            $url = $n->url;

            return true;
        });

        $consents = array_fill_keys(array_keys(app(ConsentService::class)->current()), true);
        $this->fresh()->postJson($this->url('/invitations/'.basename($url).'/accept'), ['password' => 'a-long-password-2026', 'consents' => $consents])->assertSuccessful();
        $lerato = app(TenantContext::class)->runAs($this->ubuntu, fn () => User::query()->where('email', 'lerato@ubuntu.test')->firstOrFail());
        $this->assertSame([$this->soweto], app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('role_user')->where('user_id', $lerato->id)->pluck('centre_id')->all()));

        $row = collect($this->fresh()->getJson($this->url('/team'), $this->bearer($this->admin))->assertOk()->json('data.staff'))->firstWhere('id', $lerato->id);
        $this->assertSame([['key' => 'facilitator', 'name' => $row['roles'][0]['name']]], $row['roles']);
        $this->assertSame([['id' => $this->soweto, 'name' => 'Soweto']], $row['centres']);

        // Moved to both centres, then to every centre (including any added later).
        $this->fresh()->putJson($this->url("/team/{$lerato->id}"), ['role' => 'facilitator', 'centres' => [$this->soweto, $this->durban]], $this->bearer($this->admin))->assertOk();
        $this->assertEqualsCanonicalizing([$this->soweto, $this->durban], app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('role_user')->where('user_id', $lerato->id)->pluck('centre_id')->all()));
        $row = collect($this->fresh()->putJson($this->url("/team/{$lerato->id}"), ['role' => 'assessor', 'centres' => null], $this->bearer($this->admin))->assertOk()->json('data.staff'))->firstWhere('id', $lerato->id);
        $this->assertNull($row['centres']);
        $this->assertSame('assessor', $row['roles'][0]['key']);
    }

    /** Srini, 20 Dec 2026: "the invite email to staff didn't go". A failed email is shown with its reason and can be sent again. */
    public function test_an_invitation_email_that_could_not_be_sent_says_why_and_can_be_sent_again(): void
    {
        Notification::swap(new class extends NotificationFake
        {
            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new \RuntimeException('Unable to send an email: sender noreply@julocodesimulators.com is not valid (code 400). key xkeysib-abc123');
            }
        });
        $list = $this->fresh()->postJson($this->url('/team'), ['name' => 'Sipho Khumalo', 'email' => 'sipho@ubuntu.test', 'role' => 'assessor'], $this->bearer($this->admin))
            ->assertCreated()->json('data');
        $mail = $list['invited'][0]['mail'];
        $this->assertNull($mail['sent_at']);
        $this->assertStringContainsString('sender noreply@julocodesimulators.com is not valid', (string) $mail['error']);
        $this->assertStringNotContainsString('abc123', (string) $mail['error']); // no key in the reason

        Notification::fake();
        $old = $list['invited'][0]['id'];
        $res = $this->fresh()->postJson($this->url("/team/invitations/{$old}/resend"), [], $this->bearer($this->admin))->assertOk();
        $this->assertStringContainsString('/join/', (string) $res->json('invite.url')); // a link to copy and share
        $list = $res->json('data');
        $this->assertCount(1, $list['invited']);
        $this->assertNotSame($old, $list['invited'][0]['id']); // a new link; the old one stops working
        $this->assertNotNull($list['invited'][0]['mail']['sent_at']);
        Notification::assertSentOnDemand(InvitationLink::class);
        $this->fresh()->postJson($this->url("/team/invitations/{$old}/resend"), [], $this->bearer($this->admin))->assertUnprocessable();
    }

    public function test_staff_invitations_are_checked(): void
    {
        $base = ['name' => 'Someone', 'email' => 'x@ubuntu.test'];
        $this->fresh()->postJson($this->url('/team'), $base + ['role' => 'learner'], $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('role');
        $other = app(TenantContext::class)->runAs($this->lebone, fn () => Centre::query()->create(['name' => 'Elsewhere'])->id);
        $this->fresh()->postJson($this->url('/team'), $base + ['role' => 'facilitator', 'centres' => [$other]], $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('centres');
        [$existing] = $this->person($this->ubuntu, 'assessor', ['email' => 'taken@ubuntu.test']);
        $this->fresh()->postJson($this->url('/team'), ['name' => 'Again', 'email' => 'taken@ubuntu.test', 'role' => 'facilitator'], $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('email');
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->getJson($this->url('/team'), $this->bearer($facilitator))->assertForbidden();
        $this->assertInstanceOf(User::class, $existing);
    }
}
