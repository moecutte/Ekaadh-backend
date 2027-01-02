<?php

namespace App\Support;

use App\Models\Category;
use App\Models\InvitationDesign;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class InvitationDesignCatalog
{
    public static function paginate(Request $request): LengthAwarePaginator
    {
        $rows = self::rows($request);
        $perPage = (int) $request->integer('per_page', 20);
        if (! in_array($perPage, [10, 15, 20, 50], true)) {
            $perPage = 20;
        }
        $page = max(1, (int) $request->integer('page', 1));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(Request $request): Collection
    {
        $search = mb_strtolower($request->string('q')->trim()->toString());
        $audience = $request->string('audience')->toString();
        $categoryId = $request->filled('category') ? $request->integer('category') : null;
        $status = self::statusFilter($request->string('status')->toString());
        $source = $request->string('source')->toString();
        $categoryNames = Category::query()->pluck('name', 'id');
        $drafts = self::drafts();
        $archivedStudioIds = $drafts->filter(fn (array $draft) => ($draft['archived'] ?? false))->keys();

        $designRows = InvitationDesign::query()
            ->ordered()
            ->with('category')
            ->withCount(['fields', 'events'])
            ->get()
            ->filter(function (InvitationDesign $design) use ($archivedStudioIds, $status) {
                if ($design->blade_key !== 'studio' && ! $design->isPublicAudience()) {
                    return false;
                }
                $studioId = self::studioId($design->slug);
                if ($studioId && $archivedStudioIds->contains($studioId)) {
                    return false;
                }
                if ($status === 'archived') {
                    return false;
                }

                return true;
            })
            ->map(function (InvitationDesign $design) use ($drafts, $categoryNames) {
                $studioId = $design->blade_key === 'studio' ? self::studioId($design->slug) : null;
                $draft = $studioId ? $drafts->get($studioId) : null;

                return self::designRow($design, $draft, $categoryNames);
            });

        $draftRows = $drafts
            ->filter(function (array $draft) use ($status) {
                $archived = (bool) ($draft['archived'] ?? false);
                if ($status === 'archived') {
                    return $archived;
                }
                if ($archived) {
                    return false;
                }

                return (int) ($draft['version'] ?? 0) === 0;
            })
            ->map(fn (array $draft) => self::draftRow($draft, $categoryNames));

        return $draftRows
            ->concat($designRows)
            ->filter(function (array $row) use ($search, $audience, $categoryId, $status, $source) {
                if ($audience !== '' && $row['audience'] !== $audience) {
                    return false;
                }
                if ($categoryId && (int) $row['category_id'] !== $categoryId) {
                    return false;
                }
                if ($source !== '' && $row['source_key'] !== $source) {
                    return false;
                }
                if ($status === 'live' && $row['status'] !== 'live') {
                    return false;
                }
                if ($status === 'inactive' && $row['status'] !== 'inactive') {
                    return false;
                }
                if ($status === 'draft' && ! $row['is_draft'] && ! $row['dirty']) {
                    return false;
                }
                if ($search !== '') {
                    $haystack = mb_strtolower($row['name'].' '.$row['category'].' '.$row['slug'].' '.$row['source']);
                    if (! str_contains($haystack, $search)) {
                        return false;
                    }
                }

                return true;
            })
            ->sort(function (array $a, array $b) {
                if ($a['is_draft'] !== $b['is_draft']) {
                    return $a['is_draft'] ? -1 : 1;
                }
                if ($a['sort_order'] !== $b['sort_order']) {
                    return $a['sort_order'] <=> $b['sort_order'];
                }

                return strcasecmp($a['name'], $b['name']);
            })
            ->values();
    }

    public static function studioId(?string $slug): ?string
    {
        if (! is_string($slug) || ! preg_match('/^studio-([a-f0-9-]{36})-v\d+$/D', $slug, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    private static function drafts(): Collection
    {
        $disk = Storage::disk('local');

        return collect($disk->files('studio/drafts'))
            ->filter(fn (string $path) => str_ends_with($path, '.json'))
            ->mapWithKeys(function (string $path) use ($disk) {
                $item = $disk->json($path);
                if (! is_array($item) || empty($item['id'])) {
                    return [];
                }
                unset($item['doc']);

                return [$item['id'] => $item];
            });
    }

    /**
     * @param  array<string, mixed>|null  $draft
     * @param  Collection<int|string, string>  $categoryNames
     * @return array<string, mixed>
     */
    private static function designRow(InvitationDesign $design, ?array $draft, Collection $categoryNames): array
    {
        $source = self::source($design);
        $studioId = $design->blade_key === 'studio' ? self::studioId($design->slug) : null;
        $status = $design->is_active ? 'live' : 'inactive';
        $thumb = $design->thumbnail_url;
        if (! $thumb && $studioId) {
            $thumb = route('admin.invitation-designs.studio.thumbnail', [$studioId, 'v' => 2]);
        }

        return [
            'kind' => 'design',
            'id' => $design->id,
            'name' => $design->isPublicAudience() ? ($design->name ?: 'Public ticket') : ($design->name ?: ($design->category?->name ?: 'Design')),
            'slug' => $design->slug,
            'audience' => $design->audience,
            'audience_label' => $design->isPublicAudience() ? 'Public' : 'Private',
            'category_id' => $design->private_event_category_id,
            'category' => $design->isPublicAudience() ? 'Public ticket' : ($design->category?->name ?? $categoryNames[$design->private_event_category_id] ?? 'Uncategorised'),
            'tier' => $design->tier ?: 'standard',
            'source' => $source['label'],
            'source_key' => $source['key'],
            'status' => $status,
            'status_label' => $design->is_active
                ? 'Published'.(isset($draft['version']) ? ' v'.$draft['version'] : '').(! empty($draft['dirty']) ? ' + draft' : '')
                : 'Inactive',
            'version' => (int) ($draft['version'] ?? 0),
            'is_draft' => false,
            'dirty' => (bool) ($draft['dirty'] ?? false),
            'is_default' => (bool) $design->is_default,
            'events_count' => (int) $design->events_count,
            'thumb' => $thumb,
            'card_bg' => $design->card_bg ?: '#eee',
            'sort_order' => (int) $design->sort_order,
            'edit_url' => $studioId
                ? route('admin.invitation-designs.studio.index').'#'.$studioId
                : route('admin.invitation-designs.edit', $design),
            'preview_url' => route('admin.invitation-designs.preview', $design),
            'layout_url' => $design->isPrivateAudience() && $design->blade_key === 'velvet_gold' && $design->render_mode === 'blade'
                ? route('admin.invitation-designs.velvet', $design)
                : null,
            'toggle_url' => route('admin.invitation-designs.toggle', $design),
            'delete_url' => $design->blade_key === 'studio' ? null : route('admin.invitation-designs.destroy', $design),
            'archive_url' => $studioId ? route('admin.invitation-designs.studio.archive', $studioId) : null,
            'restore_url' => null,
            'can_toggle' => true,
            'is_active' => (bool) $design->is_active,
            'legacy' => $source['key'] === 'overlay',
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int|string, string>  $categoryNames
     * @return array<string, mixed>
     */
    private static function draftRow(array $draft, Collection $categoryNames): array
    {
        $public = ($draft['audience'] ?? '') === InvitationDesign::AUDIENCE_PUBLIC;
        $archived = (bool) ($draft['archived'] ?? false);
        $categoryId = $draft['category'] ?? null;

        return [
            'kind' => 'draft',
            'id' => $draft['id'],
            'name' => $draft['name'] ?: 'Untitled studio draft',
            'slug' => '',
            'audience' => $draft['audience'] ?? InvitationDesign::AUDIENCE_PRIVATE,
            'audience_label' => $public ? 'Public' : 'Private',
            'category_id' => $public ? null : $categoryId,
            'category' => $public ? 'Public ticket' : ($categoryNames[$categoryId] ?? 'Uncategorised'),
            'tier' => 'standard',
            'source' => 'Studio',
            'source_key' => 'studio',
            'status' => $archived ? 'archived' : 'draft',
            'status_label' => $archived ? 'Archived' : 'Draft',
            'version' => (int) ($draft['version'] ?? 0),
            'is_draft' => ! $archived,
            'dirty' => true,
            'is_default' => false,
            'events_count' => 0,
            'thumb' => route('admin.invitation-designs.studio.thumbnail', [$draft['id'], 'v' => 2]),
            'card_bg' => '#eee',
            'sort_order' => -1,
            'edit_url' => $archived ? null : route('admin.invitation-designs.studio.index').'#'.$draft['id'],
            'preview_url' => null,
            'layout_url' => null,
            'toggle_url' => null,
            'delete_url' => null,
            'archive_url' => $archived ? null : route('admin.invitation-designs.studio.archive', $draft['id']),
            'restore_url' => $archived ? route('admin.invitation-designs.studio.restore', $draft['id']) : null,
            'can_toggle' => false,
            'is_active' => false,
            'legacy' => false,
        ];
    }

    /**
     * @return array{key:string,label:string}
     */
    private static function source(InvitationDesign $design): array
    {
        if ($design->blade_key === 'studio') {
            return ['key' => 'studio', 'label' => 'Studio'];
        }
        if ($design->blade_key === 'velvet_gold') {
            return ['key' => 'velvet', 'label' => 'Velvet'];
        }
        if ($design->render_mode === 'overlay') {
            return ['key' => 'overlay', 'label' => 'Overlay'];
        }

        return ['key' => 'classic', 'label' => 'Classic'];
    }

    private static function statusFilter(string $status): string
    {
        return match ($status) {
            'active', 'live' => 'live',
            'inactive' => 'inactive',
            'draft' => 'draft',
            'archived' => 'archived',
            default => '',
        };
    }
}
