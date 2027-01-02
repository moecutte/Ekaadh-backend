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
