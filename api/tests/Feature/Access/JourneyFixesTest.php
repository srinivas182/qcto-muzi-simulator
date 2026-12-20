<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Models\Centre;
use App\Notifications\InvitationLink;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

/** Fixes found while walking the provider journey end to end (20 Dec 2026). */
final class JourneyFixesTest extends AccessTestCase
{
    private string $admin;

    private string $soweto;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->soweto = app(TenantContext::class)->runAs($this->ubuntu, fn () => Centre::query()->create(['name' => 'Soweto', 'address' => 'Soweto'])->id);
    }

    public function test_the_menu_has_one_staff_page_a_centres_page_and_no_unbuilt_pages(): void
    {
        $nav = $this->fresh()->getJson($this->url('/session'), $this->bearer($this->admin))->assertOk()->json('data.navigation');
        $ids = array_column($nav, 'id');
        $this->assertContains('admin.team', $ids);
        $this->assertContains('admin.centres', $ids);
        $this->assertNotContains('admin.staff', $ids); // replaced by admin.team (CS-1); its page no longer exists
        $this->assertNotContains('teach.live', $ids); // the live class runs from each class's page
        $this->assertSame('Classes', collect($nav)->firstWhere('id', 'admin.cohorts')['label']);
    }

    public function test_the_centres_page_lists_and_edits_each_centre(): void
    {
        $h = $this->bearer($this->admin);
        $this->person($this->ubuntu, 'learner'); // learners are not counted as staff
        $list = $this->fresh()->getJson($this->url('/centres/directory'), $h)->assertOk()->json('data');
        $this->assertSame(1, $list['all_centre_staff']); // the admin
        $row = collect($list['centres'])->firstWhere('id', $this->soweto);
        $this->assertSame(['name' => 'Soweto', 'staff' => 0, 'classes' => 0, 'learners' => 0, 'seats' => 0], array_intersect_key($row, array_flip(['name', 'staff', 'classes', 'learners', 'seats'])));

        $this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), ['name' => 'Soweto campus', 'email' => 'not-an-email'], $h)->assertUnprocessable()->assertJsonValidationErrors('email');
        // Srini, 20 Dec 2026: an address with no ".co.za"/".com" is refused; the map point must be in South Africa.
        $this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), ['name' => 'Soweto campus', 'email' => 'kaiwara-center@mayura-academy'], $h)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), ['name' => 'Soweto campus', 'latitude' => 51.5, 'longitude' => -0.12], $h)->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        $this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), ['name' => 'Soweto campus', 'geofence_radius_m' => 10], $h)->assertUnprocessable()->assertJsonValidationErrors('geofence_radius_m');
        $row = collect($this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), [
            'name' => ' Soweto campus ', 'address' => '12 Vilakazi Street, Soweto', 'phone' => '011 555 0101', 'email' => 'soweto@ubuntu.test', 'geofence_radius_m' => 200,
            'latitude' => -26.238, 'longitude' => 27.908,
        ], $h)->assertOk()->json('data.centres'))->firstWhere('id', $this->soweto);
        $this->assertSame([-26.238, 27.908], [$row['latitude'], $row['longitude']]);
        $this->assertSame(['Soweto campus', '12 Vilakazi Street, Soweto', '011 555 0101', 'soweto@ubuntu.test', 200], [$row['name'], $row['address'], $row['phone'], $row['email'], $row['geofence_radius_m']]);
        $this->assertAudited('centres.changed');

        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->getJson($this->url('/centres/directory'), $this->bearer($facilitator))->assertForbidden();
        $this->fresh()->patchJson($this->url("/centres/{$this->soweto}"), ['name' => 'X campus'], $this->bearer($facilitator))->assertForbidden();
    }

    public function test_inviting_the_same_email_again_replaces_the_earlier_invitation_and_staff_see_staff_consent(): void
    {
        $h = $this->bearer($this->admin);
        $body = ['name' => 'Sipho Khumalo', 'email' => 'sipho@ubuntu.test', 'role' => 'facilitator', 'centres' => null];
        $this->fresh()->postJson($this->url('/team'), $body, $h)->assertCreated();
        $invited = $this->fresh()->postJson($this->url('/team'), $body, $h)->assertCreated()->json('data.invited');
        $this->assertCount(1, array_filter($invited, fn (array $i) => $i['email'] === 'sipho@ubuntu.test'));

        $urls = [];
        Notification::assertSentOnDemand(InvitationLink::class, function (InvitationLink $n) use (&$urls): bool {
            $urls[] = $n->url;

            return true;
        });
        $this->assertCount(2, $urls);
        $this->fresh()->getJson($this->url('/invitations/'.basename($urls[0])))->assertUnprocessable(); // the earlier link stopped working
        $this->fresh()->getJson($this->url('/invitations/'.basename($urls[1])))->assertOk()->assertJsonPath('data.staff', true);
    }
}
