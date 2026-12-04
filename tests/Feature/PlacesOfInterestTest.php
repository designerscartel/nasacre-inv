<?php

namespace Tests\Feature;

use App\Models\PlaceOfInterest;
use App\Models\Region;
use App\Models\Religion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlacesOfInterestTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_import_creates_places_regions_and_multi_region_links(): void
    {
        $this->artisan('places:import', ['path' => 'storage/RE-Hubs-updated.csv'])
            ->expectsOutput('Imported 110 RE Hub entries.')
            ->assertSuccessful();

        $this->assertDatabaseCount('places_of_interest', 110);
        $this->assertDatabaseHas('regions', ['title' => 'London']);
        $this->assertDatabaseCount('religions', 13);
        $this->assertDatabaseHas('religions', ['name' => 'Humanism']);
        $this->assertTrue(PlaceOfInterest::query()->where('do_not_list', true)->exists());
        $this->assertTrue(PlaceOfInterest::query()->whereHas('regions', fn ($query) => $query->where('title', 'London'))->exists());
        $this->assertSame(11, PlaceOfInterest::query()->where('is_place_of_interest', true)->where('is_school_speaker', false)->count());
        $this->assertSame(69, PlaceOfInterest::query()->where('is_place_of_interest', false)->where('is_school_speaker', true)->count());
        $this->assertSame(30, PlaceOfInterest::query()->where('is_place_of_interest', true)->where('is_school_speaker', true)->count());

        $regionCount = Region::count();
        $this->artisan('places:import', ['path' => 'storage/RE-Hubs-updated.csv'])->assertSuccessful();
        $this->assertDatabaseCount('places_of_interest', 110);
        $this->assertSame($regionCount, Region::count());
    }

    public function test_csv_import_publishes_blank_or_add_entries_and_drafts_paused_or_dnl(): void
    {
        $this->artisan('places:import', ['path' => 'storage/RE-Hubs-updated-v1.csv'])
            ->assertSuccessful();

        $this->assertFalse(PlaceOfInterest::where('contact_name', 'Sian Howell-Jones')->firstOrFail()->do_not_list);
        $this->assertFalse(PlaceOfInterest::where('name', 'Durham')->where('contact_name', 'Mahshid Turner')->firstOrFail()->do_not_list);
        $this->assertTrue(PlaceOfInterest::where('contact_name', 'Kirpa Kaur')->firstOrFail()->do_not_list);
        $this->assertTrue(PlaceOfInterest::where('contact_name', 'Albert King')->firstOrFail()->do_not_list);
        $this->assertSame('PAUSE', PlaceOfInterest::where('contact_name', 'Kirpa Kaur')->firstOrFail()->spreadsheet_status);
    }

    public function test_xlsx_import_saves_paused_or_dnl_entries_as_drafts_and_cleans_values(): void
    {
        $this->requireRehubsSpreadsheet();

        $this->artisan('places:import')
            ->expectsOutput('Imported 269 RE Hub entries.')
            ->assertSuccessful();

        $this->assertSame(0, PlaceOfInterest::where('do_not_list', false)->whereNotIn('spreadsheet_status', ['add', 'Add'])->count());
        $this->assertSame(0, PlaceOfInterest::where('do_not_list', true)->where(fn ($query) => $query->whereNull('spreadsheet_status')->orWhereIn('spreadsheet_status', ['add', 'Add']))->count());
        $this->assertFalse(PlaceOfInterest::where('contact_name', 'Caroline Wallace')->firstOrFail()->do_not_list);
        $this->assertNull(PlaceOfInterest::where('contact_name', 'Caroline Wallace')->firstOrFail()->spreadsheet_status);
        $this->assertSame('Mar 26', PlaceOfInterest::where('contact_name', 'Albert King')->firstOrFail()->last_training);
        $this->assertSame(0, PlaceOfInterest::where('phone', 'like', '%E%')->count());
        $this->assertTrue(PlaceOfInterest::where('phone', '07957687902')->exists());

        $place = PlaceOfInterest::where('spreadsheet_status', 'PAUSE')->firstOrFail();
        $this->assertTrue($place->do_not_list);
        $place->update(['do_not_list' => false]);
        $this->artisan('places:import')->assertSuccessful();
        $this->assertTrue($place->fresh()->do_not_list, 'The spreadsheet should decide Live/Draft on every import.');
    }

    public function test_import_reuses_regions_written_with_and_instead_of_ampersand(): void
    {
        $this->requireRehubsSpreadsheet();

        $yorkshire = Region::create(['title' => 'Yorkshire and Humber']);

        $this->artisan('places:import')->assertSuccessful();

        $this->assertSame(0, Region::where('title', 'Yorkshire & Humber')->count());
        $this->assertSame(1, Region::where('title', 'like', 'Yorkshire%')->count());
        $this->assertGreaterThan(0, $yorkshire->places()->count());
    }

    public function test_duplicate_yorkshire_and_test_regions_are_merged_without_changing_sacres(): void
    {
        $keep = Region::create(['title' => 'Yorkshire and Humber']);
        $duplicate = Region::create(['title' => 'Yorkshire & Humber']);
        $test = Region::create(['title' => 'Test']);
        $both = PlaceOfInterest::create(['name' => 'Linked to both']);
        $onlyDuplicate = PlaceOfInterest::create(['name' => 'Linked to duplicate']);
        $both->regions()->attach([$keep->id, $duplicate->id]);
        $onlyDuplicate->regions()->attach($duplicate->id);

        (require database_path('migrations/2026_12_04_010000_merge_duplicate_regions.php'))->up();

        $this->assertSoftDeleted($duplicate);
        $this->assertSoftDeleted($test);
        $this->assertEqualsCanonicalizing([$both->id, $onlyDuplicate->id], $keep->places()->pluck('places_of_interest.id')->all());
        $this->assertDatabaseMissing('place_of_interest_region', ['region_id' => $duplicate->id]);
        $this->assertNull($keep->fresh()->deleted_at);
    }

    public function test_entry_can_be_made_live_or_moved_back_to_draft(): void
    {
        $this->actingAs($this->userWithTeam());
        $place = PlaceOfInterest::create(['name' => 'Draft Centre', 'is_place_of_interest' => true, 'do_not_list' => true]);

        $this->patch(route('places.live', $place), ['live' => true])->assertRedirect();
        $this->assertFalse($place->fresh()->do_not_list);

        $this->patch(route('places.live', $place), ['live' => false])->assertRedirect();
        $this->assertTrue($place->fresh()->do_not_list);

        $this->patch(route('places.live', $place), [])->assertSessionHasErrors('live');
    }

    public function test_place_has_its_own_add_and_edit_pages(): void
    {
        $this->actingAs($this->userWithTeam());
        $region = Region::create(['title' => 'London']);
        $place = PlaceOfInterest::create(['name' => 'Test Centre', 'is_place_of_interest' => true, 'do_not_list' => true, 'spreadsheet_status' => 'PAUSE']);
        $place->regions()->attach($region);
        $headers = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        $this->get(route('places.create'), $headers)
            ->assertOk()
            ->assertJsonPath('component', 'Places/Edit')
            ->assertJsonPath('props.place', null);

        $this->from(route('places.index', ['status' => 'draft']))
            ->get(route('places.edit', $place), $headers)
            ->assertOk()
            ->assertJsonPath('component', 'Places/Edit')
            ->assertJsonPath('props.place.name', 'Test Centre')
            ->assertJsonPath('props.place.region_ids', [$region->id])
            ->assertJsonPath('props.place.spreadsheet_status', 'PAUSE')
            ->assertJsonPath('props.returnTo', route('places.index', ['status' => 'draft']));
    }

    public function test_saving_an_entry_returns_to_the_filtered_list_but_never_off_site(): void
    {
        $this->actingAs($this->userWithTeam());
        $region = Region::create(['title' => 'London']);
        $place = PlaceOfInterest::create(['name' => 'Test Centre', 'is_place_of_interest' => true]);
        $data = [
            'name' => 'Test Centre',
            'is_place_of_interest' => true,
            'is_school_speaker' => false,
            'do_not_list' => false,
            'region_ids' => [$region->id],
        ];

        $filteredList = route('places.index', ['status' => 'draft', 'search' => 'test']);
        $this->put(route('places.update', $place), $data + ['return_to' => $filteredList])
            ->assertRedirect($filteredList);

        $this->put(route('places.update', $place), $data + ['return_to' => 'https://example.com/places'])
            ->assertRedirect(route('places.index'));

        $this->post(route('places.store'), $data + ['return_to' => route('dashboard')])
            ->assertRedirect(route('places.index'));
    }

    public function test_place_search_matches_any_word_and_emails(): void
    {
        $this->actingAs($this->userWithTeam());
        PlaceOfInterest::create(['name' => 'From REonDemand', 'contact_name' => 'Cathy Lightowler']);
        PlaceOfInterest::create(['name' => 'Catherine Lightowler at REonDemand']);
        PlaceOfInterest::create(['name' => 'Email Only Centre', 'organisation_email' => 'hello@faithcentre.org']);
        PlaceOfInterest::create(['name' => 'Personal Email Centre', 'personal_email' => 'sam@example.com']);
        PlaceOfInterest::create(['name' => 'Unrelated Centre']);

        $search = fn (string $term) => $this->get(route('places.index', ['search' => $term]), [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json('props.places.data.*.name');

        $this->assertEqualsCanonicalizing(
            ['From REonDemand', 'Catherine Lightowler at REonDemand'],
            $search('Cathy Lightowler')
        );
        $this->assertSame(['Email Only Centre'], $search('faithcentre.org'));
        $this->assertSame(['Personal Email Centre'], $search('sam@example'));
    }

    public function test_place_directory_can_be_filtered_by_status(): void
    {
        $this->actingAs($this->userWithTeam());
        PlaceOfInterest::create(['name' => 'Live Centre', 'do_not_list' => false]);
        PlaceOfInterest::create(['name' => 'Draft Centre', 'do_not_list' => true]);

        $response = $this->get(route('places.index', ['status' => 'draft']), [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('props.draftCount', 1);
        $response->assertJsonCount(1, 'props.places.data');
        $response->assertJsonPath('props.places.data.0.name', 'Draft Centre');
    }

    public function test_authenticated_user_can_manage_places(): void
    {
        $this->actingAs($this->userWithTeam());
        $london = Region::create(['title' => 'London']);
        $southEast = Region::create(['title' => 'South East']);

        $this->post(route('places.store'), [
            'name' => 'Test Centre',
            'is_place_of_interest' => true,
            'is_school_speaker' => true,
            'religion_id' => Religion::create(['name' => 'Humanism'])->id,
            'contact_name' => 'Alex Example',
            'organisation_email' => 'hello@example.com',
            'personal_email' => null,
            'phone' => '01234 567890',
            'website' => 'https://example.com',
            'last_training' => 'March 2026',
            'charge_to_speak' => 'No charge',
            'notes' => 'Test notes',
            'do_not_list' => false,
            'region_ids' => [$london->id, $southEast->id],
        ])->assertRedirect();

        $place = PlaceOfInterest::firstOrFail();
        $this->assertCount(2, $place->regions);

        $this->put(route('places.update', $place), [
            'name' => 'Updated Centre',
            'is_place_of_interest' => false,
            'is_school_speaker' => true,
            'religion_id' => null,
            'contact_name' => null,
            'organisation_email' => null,
            'personal_email' => null,
            'phone' => null,
            'website' => null,
            'last_training' => null,
            'charge_to_speak' => null,
            'notes' => null,
            'do_not_list' => true,
            'is_place_of_interest' => false,
            'is_school_speaker' => true,
            'region_ids' => [$london->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('places_of_interest', [
            'id' => $place->id,
            'name' => 'Updated Centre',
            'do_not_list' => true,
        ]);
        $this->assertCount(1, $place->fresh()->regions);

        $this->delete(route('places.destroy', $place))->assertRedirect();
        $this->assertSoftDeleted($place);
        $this->assertDatabaseMissing('place_of_interest_region', ['place_of_interest_id' => $place->id]);
    }

    public function test_place_directory_can_be_filtered_by_region(): void
    {
        $this->actingAs($this->userWithTeam());
        $london = Region::create(['title' => 'London']);
        $wales = Region::create(['title' => 'Wales']);
        $londonPlace = PlaceOfInterest::create(['name' => 'London Centre']);
        $walesPlace = PlaceOfInterest::create(['name' => 'Wales Centre']);
        $londonPlace->regions()->attach($london);
        $walesPlace->regions()->attach($wales);

        $response = $this->get(route('places.index', ['region' => $london->id]), [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('props.filters.region', (string) $london->id);
        $response->assertJsonCount(1, 'props.places.data');
        $response->assertJsonPath('props.places.data.0.name', 'London Centre');
    }

    public function test_re_hub_directory_can_be_filtered_by_entry_type(): void
    {
        $this->actingAs($this->userWithTeam());
        $region = Region::create(['title' => 'London']);
        $place = PlaceOfInterest::create(['name' => 'London Centre', 'is_place_of_interest' => true]);
        $speaker = PlaceOfInterest::create(['name' => 'Alex Speaker', 'is_school_speaker' => true]);
        $region->places()->attach([$place->id, $speaker->id]);

        $response = $this->get(route('places.index', ['type' => 'speaker']), [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('props.filters.type', 'speaker');
        $response->assertJsonCount(1, 'props.places.data');
        $response->assertJsonPath('props.places.data.0.name', 'Alex Speaker');
    }

    public function test_re_hub_entry_requires_at_least_one_type(): void
    {
        $this->actingAs($this->userWithTeam());
        $region = Region::create(['title' => 'London']);

        $this->post(route('places.store'), [
            'name' => 'Unclassified entry',
            'is_place_of_interest' => false,
            'is_school_speaker' => false,
            'do_not_list' => false,
            'region_ids' => [$region->id],
        ])->assertSessionHasErrors('is_place_of_interest');
    }

    public function test_region_with_places_cannot_be_deleted(): void
    {
        $this->actingAs($this->userWithTeam());
        $region = Region::create(['title' => 'London']);
        $place = PlaceOfInterest::create(['name' => 'Test Centre']);
        $place->regions()->attach($region);

        $this->delete(route('regions.destroy', $region))->assertSessionHasErrors('region');
        $this->assertDatabaseHas('regions', ['id' => $region->id, 'deleted_at' => null]);

        $place->regions()->detach();
        $this->delete(route('regions.destroy', $region))->assertRedirect();
        $this->assertSoftDeleted($region);
    }

    public function test_authenticated_user_can_manage_religions(): void
    {
        $this->actingAs($this->userWithTeam());

        $this->post(route('religions.store'), ['name' => 'Humanism'])->assertRedirect();
        $religion = Religion::firstOrFail();

        $this->put(route('religions.update', $religion), ['name' => 'Humanist'])->assertRedirect();
        $this->assertDatabaseHas('religions', ['id' => $religion->id, 'name' => 'Humanist']);

        $place = PlaceOfInterest::create([
            'name' => 'Test Centre',
            'religion_id' => $religion->id,
        ]);
        $this->delete(route('religions.destroy', $religion))->assertSessionHasErrors('religion');

        $place->update(['religion_id' => null]);
        $this->delete(route('religions.destroy', $religion))->assertRedirect();
        $this->assertSoftDeleted($religion);
    }

    /**
     * The RE Hubs spreadsheet holds personal contact details, so it is kept
     * out of git. Tests that read it only run where the file is present.
     */
    private function requireRehubsSpreadsheet(): void
    {
        if (! is_file(base_path('storage/NASACRE shared POI & SS info from RE Hubs.xlsx'))) {
            $this->markTestSkipped('Put the RE Hubs spreadsheet in storage/ to run this test.');
        }
    }

    private function userWithTeam(): User
    {
        $user = User::factory()->create();
        $team = $user->ownedTeams()->create([
            'name' => 'Test Team',
            'personal_team' => true,
        ]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user;
    }
}
