<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** South African address suggestions while typing: Photon (OpenStreetMap) by default; HQ can switch it off or add keys. */
final class AddressLookupTest extends AccessTestCase
{
    public function test_suggestions_come_from_openstreetmap_and_hq_controls_the_providers(): void
    {
        Http::fake(['photon.komoot.io/*' => Http::response(['features' => [
            ['geometry' => ['coordinates' => [27.908, -26.238]], 'properties' => ['countrycode' => 'ZA', 'housenumber' => '12', 'street' => 'Vilakazi Street', 'district' => 'Orlando West', 'city' => 'Soweto', 'state' => 'Gauteng', 'postcode' => '1804']],
            ['properties' => ['countrycode' => 'NA', 'street' => 'Independence Avenue', 'city' => 'Windhoek']],
        ]])]);
        $r = $this->fresh()->getJson($this->url('/signup/address?q=12 Vilakazi', self::HQ))->assertOk()->json('data');
        $this->assertSame([['label' => '12 Vilakazi Street, Orlando West, Soweto, Gauteng, 1804', 'line1' => '12 Vilakazi Street', 'line2' => 'Orlando West',
            'city' => 'Soweto', 'province' => 'Gauteng', 'postal_code' => '1804', 'lat' => -26.238, 'lng' => 27.908]], $r); // only South African addresses
        $this->assertTrue($this->fresh()->getJson($this->url('/signup/offer', self::HQ))->json('data.address_lookup'));

        [, $hq] = $this->person(null, 'super_admin');
        $this->fresh()->putJson($this->url('/platform/settings/address', self::HQ), ['photon' => false], $this->bearer($hq))->assertOk()->assertJsonPath('data.providers', []);
        $this->assertFalse($this->fresh()->getJson($this->url('/signup/offer', self::HQ))->json('data.address_lookup'));
        $this->assertSame([], $this->fresh()->getJson($this->url('/signup/address?q=Main Road Cape Town', self::HQ))->json('data')); // off: type the address
        $this->fresh()->putJson($this->url('/platform/settings/address', self::HQ), ['geoapify_key' => 'geo-key-1234567890abcd'], $this->bearer($hq))
            ->assertOk()->assertJsonPath('data.geoapify', 'abcd')->assertJsonPath('data.providers', ['geoapify']);
    }
}
