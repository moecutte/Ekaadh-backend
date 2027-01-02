<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InvitationDesign;
use App\Support\InvitationStudio as Studio;
use App\Support\QrPng;
use App\Support\StudioRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudioController extends Controller
{
    public function index()
    {
        $root = Category::privateRoot();
        $categories = $root ? Category::childrenOf($root->id)->active()->ordered()->get(['id', 'name']) : [];
        $disk = Storage::disk('local');
        $items = collect($disk->files('studio/drafts'))->filter(fn ($p) => str_ends_with($p, '.json'))
            ->map(function ($path) use ($disk) {
                $item = $disk->json($path);
                unset($item['doc']);

                return $item;
            })->filter()->sortByDesc('updated')->values();

        return view('admin.invitation-designs.studio', compact('categories', 'items'));
    }

    public function read(string $id, int $version = 0)
    {
        $disk = Storage::disk('local');
        $item = $disk->json("studio/drafts/$id.json");
        abort_unless($item && $version >= 0 && $version <= $item['version'], 404);
        if ($version) {
            $item['doc'] = Studio::release("studio-$id-v$version");
        }
        $item['doc'] = \App\Support\StudioTypography::upgrade($item['doc']);

        return response()->json($item)->header('Cache-Control', 'no-store');
    }

    public function upload(Request $request)
    {
        $file = $request->validate(['file' => 'required|image|mimes:png,jpg,jpeg,webp|max:5120|dimensions:max_width=3000,max_height=3000'])['file'];
        $img = @imagecreatefromstring($file->get());
        if (! $img) {
            Studio::fail('Use a PNG, JPEG or WebP image.');
        }
        imagesavealpha($img, true);
        ob_start();
        try {
            imagepng($img);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $bytes || strlen($bytes) > 6000000) {
            Studio::fail('Please use a smaller artwork.');
        }
        $hash = hash('sha256', $bytes);
        if (! Storage::disk('local')->put("studio/assets/$hash.png", $bytes)) {
            abort(503);
        }

        return response()->json(['hash' => $hash]);
    }

    public function asset(string $hash)
    {
        return Storage::disk('local')->response("studio/assets/$hash.png", null, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function thumbnail(string $id)
    {
        $doc = Storage::disk('local')->json("studio/drafts/$id.json")['doc'] ?? null;
        abort_unless($doc, 404);
        $layout = ['studio' => $doc, 'variant' => $doc['mode'] === 'required' ? 'photo' : 'plain'];
        $values = Studio::catalogSample($doc);
        $cover = $doc['audience'] === 'public_event' ? \App\Support\StudioPublicPass::coverDataUri(null, true) : null;
        $qr = $doc['audience'] === 'public_event' ? QrPng::dataUri('EKAADH-STUDIO-DEMO-ONLY', 320) : null;
        $render = StudioRenderer::render($layout, $values, null, $qr, $doc['audience'] === 'public_event', $cover);
        $image = imagecreatefromstring(base64_decode(explode(',', $render['image'], 2)[1]));
        $small = imagescale($image, 320);
        ob_start();
        try {
            imagejpeg($small, null, 85);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return response($bytes)->header('Content-Type', 'image/jpeg')->header('Cache-Control', 'private, max-age=3600');
    }

    public function preview(Request $request)
    {
        $input = $request->validate([
            'doc' => 'required|array', 'values' => 'required|array', 'values.*' => 'nullable|string|max:512',
            'variant' => 'required|in:photo,plain', 'ticket' => 'required|boolean', 'pdf' => 'required|boolean',
            'portrait' => ['nullable', 'regex:/^(demo|[a-f0-9]{64})$/D'],
        ]);
        $doc = Studio::validate($input['doc'], false);
        $layout = ['studio' => $doc, 'variant' => $input['variant']];
        $portrait = null;
        if ($key = $input['portrait'] ?? null) {
            $portrait = 'data:image/png;base64,'.base64_encode($key === 'demo' ? file_get_contents(public_path('images/velvet-demo.png')) : Storage::disk('local')->get("studio/assets/$key.png"));
        }
        $qr = $input['ticket'] ? QrPng::dataUri('EKAADH-STUDIO-DEMO-ONLY', 480) : null;
        $cover = ($doc['audience'] ?? '') === 'public_event' ? \App\Support\StudioPublicPass::coverDataUri(null, true) : null;
        $args = [$layout, $input['values'], $portrait, $qr, $input['ticket'], $cover];
        if ($input['pdf']) {
            return StudioRenderer::documentPdf(...$args)->stream('Demo.pdf');
        }
        $result = StudioRenderer::render(...$args);
        $result['html'] = StudioRenderer::html(...$args);

        return response()->json($result);
    }

    public function catalogArchive(string $id): RedirectResponse
    {
        $this->commitCatalogAction($id, 'archive');

        return redirect()
            ->route('admin.invitation-designs.index')
            ->with('success', 'Studio design archived.');
    }

    public function catalogRestore(string $id): RedirectResponse
    {
        $this->commitCatalogAction($id, 'restore');

        return redirect()
            ->route('admin.invitation-designs.index')
            ->with('success', 'Studio draft restored. Open it to edit and publish.');
    }

    public function save(Request $request)
    {
        $input = $request->validate(['id' => 'nullable|uuid', 'revision' => 'nullable|uuid', 'action' => 'required|in:save,publish,archive,restore', 'doc' => 'nullable|array', 'reviewed' => 'sometimes|accepted']);
        $id = $input['id'] ?? (string) Str::uuid();

        return response()->json($this->commit($input, $id));
    }

    private function commitCatalogAction(string $id, string $action): void
    {
        $old = Storage::disk('local')->json("studio/drafts/$id.json");
        abort_unless(is_array($old), 404);
        $this->commit([
            'id' => $id,
            'revision' => $old['revision'] ?? null,
            'action' => $action,
        ], $id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function commit(array $input, string $id): array
    {
        return Cache::lock("studio-$id", 30)->block(5, function () use ($input, $id) {
            $disk = Storage::disk('local');
            $path = "studio/drafts/$id.json";
            $old = $disk->json($path);
            if (($old['revision'] ?? null) !== ($input['revision'] ?? null) || (! $old && isset($input['id']))) {
                abort(409, 'Draft changed. Reload the designer.');
            }
            $action = $input['action'];
            if (! $old && in_array($action, ['restore', 'archive'])) {
                abort(404);
            }
            $publish = $action === 'publish';
            if ($publish && empty($input['reviewed'])) {
                Studio::fail('Review both languages before publishing.');
            }
            if (($old['archived'] ?? false) && $action !== 'restore') {
                Studio::fail('Restore this draft before editing.');
            }
            $doc = in_array($action, ['restore', 'archive']) ? $old['doc'] : \App\Support\StudioTypography::upgrade(Studio::validate($input['doc'] ?? [], $publish));
            $public = $doc['audience'] === 'public_event';
            if (! $public && ! in_array($action, ['archive', 'restore'])) {
                $root = Category::privateRoot();
                if (! $root || ! Category::active()->childrenOf($root->id)->whereKey($doc['category'] ?? 0)->exists()) {
                    Studio::fail('Choose an active private category.');
                }
            }
            $version = $old['version'] ?? 0;
            $previous = "studio-$id-v$version";
            $item = ['id' => $id, 'revision' => (string) Str::uuid(), 'name' => $doc['name'], 'audience' => $doc['audience'], 'category' => $doc['category'] ?? null,
                'updated' => now()->toIso8601String(), 'archived' => $action === 'archive', 'version' => $version + (int) $publish,
                'live' => $publish || ($action === 'save' && ($old['live'] ?? false)), 'dirty' => ! $publish && ($action === 'save' || ($old['dirty'] ?? false)), 'doc' => $doc];

            return DB::transaction(function () use ($action, $item, $previous, $disk, $path, $public, $doc, $publish, $id) {
                if ($publish || $action === 'archive') {
                    InvitationDesign::where('slug', $previous)->where('blade_key', 'studio')->update(['is_active' => false, 'is_default' => false]);
                }
                if ($publish) {
                    $slug = "studio-$id-v".$item['version'];
                    if (! $disk->put(Studio::path($slug), json_encode($doc, JSON_THROW_ON_ERROR))) {
                        abort(503);
                    }
                    $keepClassic = $public && InvitationDesign::publicEvents()->where('blade_key', 'public')->where('is_active', true)->exists();
                    if ($public && ! $keepClassic) {
                        InvitationDesign::publicEvents()->where('is_default', true)->update(['is_default' => false]);
                    }
                    $design = InvitationDesign::create([
                        'name' => $doc['name'], 'slug' => $slug, 'render_mode' => 'blade', 'blade_key' => 'studio',
                        'audience' => $doc['audience'], 'private_event_category_id' => $public ? null : $doc['category'],
                        'tier' => $public ? 'standard' : $doc['tier'], 'is_active' => true, 'is_default' => $public && ! $keepClassic,
                        'card_bg' => $doc['paper'], 'header_from' => $doc['paper'], 'header_to' => '#414788',
                    ]);
                    if (! $public) {
                        $design->fields()->createMany(Studio::fields($doc));
                    }
                }
                if (! $disk->put($path,json_encode($item,JSON_THROW_ON_ERROR))) {
                    abort(503);
                }

                return $item;
            });
        });
    }
}

