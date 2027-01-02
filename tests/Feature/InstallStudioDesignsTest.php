<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InvitationDesign;
use App\Support\InvitationDesignCatalog;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstallStudioDesignsTest extends TestCase
{
    use RefreshDatabase;

    private InvitationDesign $old;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CategorySeeder::class);
        $this->old = InvitationDesign::create([
            'name' => 'Old Classic', 'blade_key' => 'blush_petal', 'render_mode' => 'blade',
            'audience' => InvitationDesign::AUDIENCE_PRIVATE, 'is_active' => true,
            'private_event_category_id' => Category::where('slug', 'aroos')->value('id'),
        ]);
    }

    public function test_installs_designs_once_and_retires_old_ones(): void
    {
        $this->artisan('invitation-designs:install')->assertSuccessful();
        $this->artisan('invitation-designs:install')->assertSuccessful();

        $catalog = collect(InvitationDesign::activeCatalog());
        $this->assertCount(15, $catalog);
        $this->assertSame(['studio'], $catalog->pluck('blade_key')->unique()->values()->all());
        $this->assertFalse($this->old->fresh()->is_active);
        $this->assertCount(15, InvitationDesignCatalog::rows(new Request(['audience' => 'private_invitation'])));
        $this->assertCount(15, Storage::disk('local')->files('studio/drafts'));
    }

    public function test_bundled_designs_get_typefaces_and_a_matching_date_and_time(): void
    {
        $this->artisan('invitation-designs:install')->assertSuccessful();

        foreach (InvitationDesign::where('blade_key', 'studio')->get() as $design) {
            $doc = \App\Support\StudioTypography::upgrade(\App\Support\InvitationStudio::release($design->slug));
            \App\Support\InvitationStudio::validate($doc, true);
            $this->assertSame($doc, \App\Support\StudioTypography::upgrade($doc));
            foreach ($doc['pages'] as $layers) {
                $this->assertContains('time', array_column($layers, 'kind'));
            }

            $preview = \App\Support\InvitationPreview::make($design, [], ['event_date' => '2027-09-05', 'event_time' => '19:30']);
            $html = view('invitations.preview-frame', $preview)->render();
            $this->assertStringContainsString(e(\App\Support\StudioTypography::formatDate('2027-09-05', $doc['date_format'])), $html);
            $this->assertStringContainsString('7:30 PM', $html);
            $this->assertStringContainsString('@font-face', $html);
        }

        $this->assertSame('5 Abriil 2027', \App\Support\StudioTypography::formatDate('2027-04-05', 'long', 'so'));
    }

    public function test_customer_can_start_checkout_with_a_studio_design(): void
    {
        $this->artisan('invitation-designs:install')->assertSuccessful();
        $design = InvitationDesign::where('blade_key', 'studio')
            ->where('private_event_category_id', $this->old->private_event_category_id)->firstOrFail();
        $customer = \App\Models\User::factory()->create(['role' => \App\Models\User::ROLE_CUSTOMER]);

        $response = $this->actingAs($customer)->post(route('private-events.store'), [
            'description' => 'Wedding', 'quantity' => 5, 'event_date' => '2030-07-18', 'event_time' => '19:00',
            'private_event_category_id' => $design->private_event_category_id,
            'invitation_design_id' => $design->id, 'ticket_design' => $design->slug,
            'velvet_revision' => $design->toCatalogArray()['velvet_revision'],
            'invitation_field_values' => ['couple_name_1' => 'Mohamed', 'couple_name_2' => 'Aamina', 'venue' => 'Hall'],
        ]);

        $event = \App\Models\Event::where('owner_user_id', $customer->id)->firstOrFail();
        $this->assertSame($design->slug, $event->ticket_design);
        $response->assertRedirect(route('private-events.pay', $event));
        $this->get(route('private-events.pay', $event))->assertOk();

        $thumb = \App\Support\EventDesignThumbnail::url($event);
        $this->get(route('private-events.index'))->assertOk()->assertSee($thumb)->assertDontSee(__('ui.no_design_preview'));
        $image = $this->get($thumb)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertNotFalse(getimagesizefromstring($image));
        $this->assertSame($image, $this->get($thumb)->getContent());
        $event->update(['status' => 'published']);
        $this->get(route('private-events.show', $event))->assertOk()->assertSee($thumb);
        $this->get(route('private-events.invitations.index', $event))->assertOk()->assertSee($thumb);
        $this->actingAs(\App\Models\User::factory()->create(['role' => \App\Models\User::ROLE_CUSTOMER]))->get($thumb)->assertForbidden();
    }

    public function test_keep_old_leaves_classic_designs_active(): void
    {
        $this->artisan('invitation-designs:install', ['--keep-old' => true])->assertSuccessful();

        $this->assertTrue($this->old->fresh()->is_active);
    }

    public function test_missing_category_changes_nothing(): void
    {
        Category::where('slug', 'casho')->update(['is_active' => false]);

        $this->artisan('invitation-designs:install')->assertFailed();

        $this->assertSame(0, InvitationDesign::where('blade_key', 'studio')->count());
        $this->assertTrue($this->old->fresh()->is_active);
    }
}
