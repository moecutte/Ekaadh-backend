<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\InvitationDesign;
use App\Support\InvitationStudio;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class InstallStudioDesignsCommand extends Command
{
    protected $signature = 'invitation-designs:install {--keep-old : Leave the old classic designs active}';

    protected $description = 'Publish the bundled studio invitation designs and deactivate the old classic ones';

    private Filesystem $disk;

    public function handle(): int
    {
        $this->disk = Storage::disk('local');
        $bundle = database_path('studio-designs');
        $designs = json_decode(File::get("$bundle/designs.json"), true, 512, JSON_THROW_ON_ERROR);

        $root = Category::privateRoot();
        $categories = $root ? Category::active()->childrenOf($root->id)->get() : collect();
        $ids = [];
        $missing = [];
        foreach (array_unique(array_column($designs, 'category')) as $slug) {
            $match = $categories->first(fn (Category $c) => $c->slug === $slug || Str::slug($c->name) === $slug);
            if ($match) {
                $ids[$slug] = $match->id;
            } else {
                $missing[] = $slug;
            }
        }
        if ($missing) {
            $this->error('Missing or inactive private categories: '.implode(', ', $missing).'. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            foreach (File::files("$bundle/assets") as $asset) {
                $path = 'studio/assets/'.$asset->getFilename();
                if (! $this->disk->exists($path)) {
                    $this->put($path, $asset->getContents());
                }
            }

            foreach ($designs as $i => $design) {
                $doc = ['category' => $ids[$design['category']]] + $design['doc'];
                $designs[$i]['doc'] = InvitationStudio::validate($doc, true);
            }

            $installed = 0;
            foreach ($designs as $design) {
                $installed += (int) $this->install($design['id'], $design['doc']);
            }
        } finally {
            $this->fixOwnership();
        }

        $retired = 0;
        if (! $this->option('keep-old')) {
            $covered = InvitationDesign::active()->privateInvitations()
                ->where('blade_key', 'studio')
                ->whereIn('private_event_category_id', array_values($ids))
                ->pluck('private_event_category_id')->unique()->all();
            $retired = InvitationDesign::active()->privateInvitations()
                ->where(fn ($q) => $q->whereNull('blade_key')->orWhere('blade_key', '!=', 'studio'))
                ->whereIn('private_event_category_id', $covered)
                ->update(['is_active' => false, 'is_default' => false]);
        }

        $skipped = count($designs) - $installed;
        $this->info("Installed {$installed} design(s), skipped {$skipped} already present, deactivated {$retired} old design(s).");

        return self::SUCCESS;
    }

    private function install(string $id, array $doc): bool
    {
        $draftPath = "studio/drafts/$id.json";
        $slug = "studio-$id-v1";
        $release = InvitationStudio::path($slug);
        $existing = InvitationDesign::where('slug', 'like', "studio-$id-v%")->get();

        if ($existing->isNotEmpty()) {
            // Restore files lost from storage, but respect later edits and archiving.
            if ($existing->count() === 1 && $existing->first()->slug === $slug) {
                if (! $this->disk->exists($release)) {
                    $this->put($release, $this->json($doc));
                }
                if (! $this->disk->exists($draftPath)) {
                    $this->put($draftPath, $this->json($this->draft($id, $doc, (bool) $existing->first()->is_active)));
                }
            }

            return false;
        }

        $manual = InvitationDesign::active()->privateInvitations()->where('blade_key', 'studio')
            ->where('name', $doc['name'])->where('private_event_category_id', $doc['category'])->exists();
        if ($manual || $this->disk->exists($draftPath)) {
            return false;
        }

        $this->put($release, $this->json($doc));
        try {
            DB::transaction(function () use ($id, $doc, $slug, $draftPath) {
                $design = InvitationDesign::create([
                    'name' => $doc['name'], 'slug' => $slug, 'render_mode' => 'blade', 'blade_key' => 'studio',
                    'audience' => $doc['audience'], 'private_event_category_id' => $doc['category'],
                    'tier' => $doc['tier'], 'is_active' => true, 'is_default' => false,
                    'card_bg' => $doc['paper'], 'header_from' => $doc['paper'], 'header_to' => '#414788',
                ]);
                $design->fields()->createMany(InvitationStudio::fields($doc));
                $this->put($draftPath, $this->json($this->draft($id, $doc, true)));
            });
        } catch (\Throwable $e) {
            $this->disk->delete([$release, $draftPath]);
            throw $e;
        }

        return true;
    }

    private function draft(string $id, array $doc, bool $live): array
    {
        return [
            'id' => $id, 'revision' => (string) Str::uuid(), 'name' => $doc['name'],
            'audience' => $doc['audience'], 'category' => $doc['category'],
            'updated' => now()->toIso8601String(), 'archived' => false, 'version' => 1,
            'live' => $live, 'dirty' => false, 'doc' => $doc,
        ];
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    private function put(string $path, string $contents): void
    {
        if (! $this->disk->put($path, $contents)) {
            throw new RuntimeException("Could not write $path to storage.");
        }
    }

    // The Coolify terminal runs as root, while the web server runs as www-data.
    private function fixOwnership(): void
    {
        if (! function_exists('posix_geteuid') || posix_geteuid() !== 0 || ! ($user = posix_getpwnam('www-data'))) {
            return;
        }
        $dir = $this->disk->path('studio');
        if (! is_dir($dir)) {
            return;
        }
        $paths = [dirname($dir), $dir];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $paths[] = $item->getPathname();
        }
        foreach ($paths as $path) {
            @chown($path, $user['uid']);
            @chgrp($path, $user['gid']);
            @chmod($path, is_dir($path) ? 0775 : 0664);
        }
    }
}
