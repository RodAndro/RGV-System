<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PhilippineLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithRoles;
use Tests\TestCase;

class PublicBookingAddressTest extends TestCase
{
    use RefreshDatabase;
    use WithRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureRoles();
    }

    /**
     * @return array<string, PhilippineLocation>
     */
    private function locationFixtures(): array
    {
        $region = PhilippineLocation::create([
            'psgc_id' => '1100000000',
            'name' => 'Davao Region',
            'type' => PhilippineLocation::TYPE_REGION,
            'parent_psgc_id' => '0000000000',
            'region_psgc_id' => '1100000000',
        ]);

        $province = PhilippineLocation::create([
            'psgc_id' => '1124000000',
            'name' => 'Davao del Sur',
            'type' => PhilippineLocation::TYPE_PROVINCE,
            'parent_psgc_id' => $region->psgc_id,
            'region_psgc_id' => $region->psgc_id,
            'province_psgc_id' => '1124000000',
        ]);

        $independentCity = PhilippineLocation::create([
            'psgc_id' => '1124020000',
            'name' => 'Davao City',
            'type' => PhilippineLocation::TYPE_HIGHLY_URBANIZED_CITY,
            'parent_psgc_id' => $region->psgc_id,
            'region_psgc_id' => $region->psgc_id,
            'city_psgc_id' => '1124020000',
        ]);

        $componentCity = PhilippineLocation::create([
            'psgc_id' => '1124010000',
            'name' => 'Digos City',
            'type' => PhilippineLocation::TYPE_COMPONENT_CITY,
            'parent_psgc_id' => $province->psgc_id,
            'region_psgc_id' => $region->psgc_id,
            'province_psgc_id' => $province->psgc_id,
            'city_psgc_id' => '1124010000',
        ]);

        $barangay = PhilippineLocation::create([
            'psgc_id' => '1124010001',
            'name' => 'Barangay A',
            'type' => PhilippineLocation::TYPE_BARANGAY,
            'parent_psgc_id' => $componentCity->psgc_id,
            'region_psgc_id' => $region->psgc_id,
            'province_psgc_id' => $province->psgc_id,
            'city_psgc_id' => $componentCity->psgc_id,
        ]);

        $otherBarangay = PhilippineLocation::create([
            'psgc_id' => '1124020001',
            'name' => 'Barangay 1',
            'type' => PhilippineLocation::TYPE_BARANGAY,
            'parent_psgc_id' => $independentCity->psgc_id,
            'region_psgc_id' => $region->psgc_id,
            'city_psgc_id' => $independentCity->psgc_id,
        ]);

        return compact('region', 'province', 'independentCity', 'componentCity', 'barangay', 'otherBarangay');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function structuredPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan',
            'middle_initial' => 'm.',
            'surname' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'contact_number' => '09171234567',
            'preferred_date' => Carbon::tomorrow()->toDateString(),
            'preferred_time' => '10:00',
            'purpose_category' => 'consultation',
            'reason' => 'Need a technical consultation',
            'street_address' => '123 Rizal Street',
            'street_address_line2' => 'Unit 4',
            'postal_code' => '4000',
        ], $overrides);
    }

    public function test_structured_booking_stores_split_name_and_address_fields(): void
    {
        $locations = $this->locationFixtures();
        $payload = $this->structuredPayload([
            'region_code' => $locations['region']->psgc_id,
            'province_code' => $locations['province']->psgc_id,
            'city_municipality_code' => $locations['componentCity']->psgc_id,
            'barangay_code' => $locations['barangay']->psgc_id,
        ]);

        $this->post(route('booking.store'), $payload)->assertRedirect();

        $booking = Booking::query()->firstOrFail();

        $this->assertSame('Juan', $booking->first_name);
        $this->assertSame('M.', $booking->middle_initial);
        $this->assertSame('Dela Cruz', $booking->surname);
        $this->assertSame('Juan M. Dela Cruz', $booking->full_name);

        $this->assertSame('123 Rizal Street', $booking->street_address);
        $this->assertSame('Unit 4', $booking->street_address_line2);
        $this->assertSame('Barangay A', $booking->barangay);
        $this->assertSame('Digos City', $booking->city_municipality);
        $this->assertSame('Davao del Sur', $booking->province);
        $this->assertSame('Davao Region', $booking->region);
        $this->assertSame('4000', $booking->postal_code);
        $this->assertSame('1124010001', $booking->barangay_code);

        $this->assertSame(
            '123 Rizal Street, Unit 4, Barangay A, Digos City, Davao del Sur, Davao Region 4000',
            $booking->address
        );

        $this->assertSame('123 Rizal Street, Unit 4, Barangay A, Digos City, Davao del Sur, Davao Region 4000', $booking->getRawOriginal('address'));
    }

    public function test_structured_booking_auto_fills_province_for_a_component_city(): void
    {
        $locations = $this->locationFixtures();
        $payload = $this->structuredPayload([
            'region_code' => $locations['region']->psgc_id,
            'city_municipality_code' => $locations['componentCity']->psgc_id,
            'barangay_code' => $locations['barangay']->psgc_id,
        ]);

        $this->post(route('booking.store'), $payload)->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('Davao del Sur', $booking->province);
        $this->assertSame('1124000000', $booking->province_code);
    }

    public function test_independent_city_booking_can_have_no_province(): void
    {
        $locations = $this->locationFixtures();
        $payload = $this->structuredPayload([
            'region_code' => $locations['region']->psgc_id,
            'city_municipality_code' => $locations['independentCity']->psgc_id,
            'barangay_code' => $locations['otherBarangay']->psgc_id,
        ]);

        $this->post(route('booking.store'), $payload)->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertNull($booking->province);
        $this->assertNull($booking->province_code);
        $this->assertSame('Davao City', $booking->city_municipality);
    }

    public function test_barangay_from_another_city_is_rejected(): void
    {
        $locations = $this->locationFixtures();
        $payload = $this->structuredPayload([
            'region_code' => $locations['region']->psgc_id,
            'city_municipality_code' => $locations['componentCity']->psgc_id,
            'barangay_code' => $locations['otherBarangay']->psgc_id,
        ]);

        $this->post(route('booking.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('barangay_code');

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_location_api_filters_regions_provinces_cities_and_barangays(): void
    {
        $locations = $this->locationFixtures();

        $this->getJson(route('locations.regions', ['search' => 'Dav']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Davao Region'])
            ->assertJsonMissing(['name' => 'Central Luzon']);

        $this->getJson(route('locations.provinces', ['region_code' => $locations['region']->psgc_id]))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Davao del Sur']);

        $this->getJson(route('locations.cities', [
            'region_code' => $locations['region']->psgc_id,
            'province_code' => $locations['province']->psgc_id,
            'search' => 'Dig',
        ]))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Digos City'])
            ->assertJsonFragment(['province_name' => 'Davao del Sur']);

        $this->getJson(route('locations.cities', [
            'region_code' => $locations['region']->psgc_id,
            'search' => 'Davao',
        ]))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Davao City']);

        $this->getJson(route('locations.barangays', [
            'city_code' => $locations['componentCity']->psgc_id,
            'search' => 'Barangay',
        ]))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Barangay A'])
            ->assertJsonMissing(['name' => 'Barangay 1']);

        $this->getJson(route('locations.barangays'))
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_location_api_returns_empty_provinces_without_a_region(): void
    {
        $this->getJson(route('locations.provinces'))
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }
}
