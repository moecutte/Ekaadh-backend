<?php

namespace App\Support;

use App\Models\InvitationDesign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StudioClassicConverter
{
    public static function convertAll(): int
    {
        $count = 0;
        foreach (InvitationDesign::query()->where('blade_key', '!=', 'studio')->ordered()->get() as $design) {
            if ($design->isPublicAudience()) {
                continue;
            }
            if (self::convert($design)) {
                $count++;
            }
        }

        return $count;
    }

    public static function convert(InvitationDesign $design): ?InvitationDesign
    {
        if ($design->blade_key === 'studio' || $design->isPublicAudience()) {
            return $design;
        }

        $existing = self::replacement($design);
        if ($existing) {
            $design->update(['is_active' => false, 'is_default' => false]);

            return $existing;
        }

        $doc = self::document($design);
        InvitationStudio::validate($doc, true);
        $id = (string) Str::uuid();
        $slug = 'studio-'.$id.'-v1';
        $disk = Storage::disk('local');
        if (! $disk->put(InvitationStudio::path($slug), json_encode($doc, JSON_THROW_ON_ERROR))) {
            abort(503);
        }

        $published = DB::transaction(function () use ($design, $doc, $id, $slug, $disk) {
            $public = $design->isPublicAudience();
            if ($public && $design->is_default) {
                InvitationDesign::publicEvents()->where('is_default', true)->update(['is_default' => false]);
            }

            $studio = InvitationDesign::query()->create([
                'name' => $design->name ?: ($public ? 'Public ticket' : 'Studio design'),
                'slug' => $slug,
                'render_mode' => 'blade',
                'blade_key' => 'studio',
                'audience' => $design->audience ?: InvitationDesign::AUDIENCE_PRIVATE,
                'private_event_category_id' => $public ? null : $design->private_event_category_id,
                'tier' => $public ? 'standard' : ($design->tier ?: 'standard'),
                'ticket_price' => $design->ticket_price,
                'premium_surcharge' => $design->premium_surcharge,
                'is_active' => (bool) $design->is_active,
                'is_default' => $public && $design->is_default,
                'sort_order' => $design->sort_order,
                'card_bg' => $doc['paper'],
                'header_from' => $doc['paper'],
                'header_to' => '#414788',
                'accent' => $design->accent,
                'text_color' => $design->text_color,
            ]);
            if (! $public) {
                $studio->fields()->createMany(InvitationStudio::fields($doc));
            }

            $item = [
                'id' => $id,
                'revision' => (string) Str::uuid(),
                'name' => $doc['name'],
                'audience' => $doc['audience'],
                'category' => $doc['category'],
                'updated' => now()->toIso8601String(),
                'archived' => false,
                'version' => 1,
                'live' => true,
                'dirty' => false,
                'converted_from' => $design->id,
                'doc' => $doc,
            ];
            if (! $disk->put("studio/drafts/$id.json", json_encode($item, JSON_THROW_ON_ERROR))) {
                abort(503);
            }

            $design->update(['is_active' => false, 'is_default' => false]);

            return $studio;
        });

        return $published;
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(InvitationDesign $design): array
    {
        $design->loadMissing('category');
        $public = $design->isPublicAudience();
        if ($public) {
            return StudioPublicPass::document(Str::limit($design->name ?: 'Ekaadh Classic', 80, ''));
        }
        $couple = (bool) $design->category?->requires_couple_names;
        $paper = self::hex($design->card_bg, '#06382c');
        $ink = self::hex($design->text_color, self::isDark($paper) ? '#fff3d9' : '#2c2428');
        $accent = self::hex($design->accent ?: $design->border_color, self::isDark($paper) ? '#e6c16b' : '#8b5a6b');
        $asset = self::artwork($paper, $accent);
        $mode = $design->blade_key === 'velvet_gold' ? 'optional' : 'none';
        $name = Str::limit($design->name ?: 'Studio design', 80, '');
        $doc = [
            'name' => $name,
            'audience' => InvitationDesign::AUDIENCE_PRIVATE,
            'category' => $design->private_event_category_id,
            'tier' => $design->tier ?: 'standard',
            'width' => 1080,
            'height' => 1512,
            'mode' => $mode,
            'paper' => $paper,
            'pages' => [],
        ];

        $doc['pages']['plain'] = self::invite($asset, $ink, $accent, $couple, false);
        $doc['pages']['plainTicket'] = self::invite($asset, $ink, $accent, $couple, true);
        if ($mode === 'optional') {
            $doc['pages']['photo'] = self::invite($asset, $ink, $accent, $couple, false, true);
            $doc['pages']['photoTicket'] = self::invite($asset, $ink, $accent, $couple, true, true);
        }

        return $doc;
    }

    private static function replacement(InvitationDesign $design): ?InvitationDesign
    {
        $disk = Storage::disk('local');
        foreach ($disk->files('studio/drafts') as $path) {
            if (! str_ends_with($path, '.json')) {
                continue;
            }
            $item = $disk->json($path);
            if ((int) ($item['converted_from'] ?? 0) !== (int) $design->id || empty($item['id']) || empty($item['version'])) {
                continue;
            }
            $slug = 'studio-'.$item['id'].'-v'.$item['version'];

            return InvitationDesign::query()->where('slug', $slug)->where('blade_key', 'studio')->first();
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function publicTicket(string $asset, string $ink, string $accent): array
    {
        return [
            self::layer('art', 0, 0, 1080, 1512, null, 40, $ink, ['asset' => $asset, 'locked' => true]),
            self::layer('title', 97, 220, 886, 280, null, 84, $ink, ['style' => 'bold']),
            self::layer('date', 97, 540, 886, 110, null, 38, $accent),
            self::layer('venue', 97, 670, 886, 110, null, 36, $ink),
            self::layer('guest', 97, 820, 886, 140, null, 42, $ink, ['style' => 'italic']),
            self::layer('status', 97, 980, 886, 80, null, 30, $ink),
            self::layer('qr', 394, 1122, 292, 292, null, 40, $ink),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function invite(string $asset, string $ink, string $accent, bool $couple, bool $ticket, bool $photo = false): array
    {
        $layers = [
            self::layer('art', 0, 0, 1080, 1512, null, 40, $ink, ['asset' => $asset, 'locked' => true]),
            self::layer('text', 86, 90, 907, 80, 'CASUUMAAD', 40, $accent, ['style' => 'bold']),
        ];
        if ($photo) {
            $layers[] = self::layer('photo', 313, 190, 454, $ticket ? 320 : 390, null, 48, $ink, ['shape' => 'arch']);
        }
        $top = $photo ? ($ticket ? 530 : 610) : 280;
        $layers[] = self::layer($couple ? 'couple' : 'title', 86, $top, 907, $photo ? 180 : 260, null, $photo ? 64 : 84, $ink, ['style' => 'italic']);
        $layers[] = self::layer('shape', 378, $top + ($photo ? 200 : 280), 324, 10, null, 24, $accent);
        $layers[] = self::layer('date', 86, $top + ($photo ? 230 : 320), 907, 90, null, 36, $accent);
        $layers[] = self::layer('venue', 86, $top + ($photo ? 330 : 430), 907, 90, null, 34, $ink);
        $layers[] = self::layer('guest', 86, $top + ($photo ? 430 : 540), 907, $ticket ? 110 : 160, null, 40, $ink, ['style' => 'italic']);
        if ($ticket) {
            $layers[] = self::layer('qr', 394, 1122, 292, 292, null, 40, $ink);
        }

        return $layers;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function layer(string $kind, int $x, int $y, int $w, int $h, ?string $text, int $size, string $color, array $extra = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'kind' => $kind,
            'x' => $x,
            'y' => $y,
            'w' => $w,
            'h' => $h,
            'text' => $text,
            'size' => $size,
            'min' => min(20, $size),
            'align' => 'center',
            'font' => 'Serif',
            'color' => $color,
            'style' => 'regular',
            'shape' => 'rectangle',
            'fit' => 'cover',
            'opacity' => 100,
            'hidden' => false,
            'locked' => false,
            'editable' => true,
            'required' => true,
            'wrap' => true,
        ], $extra);
    }

    private static function artwork(string $paper, string $accent): string
    {
        $img = imagecreatetruecolor(1080, 1512);
        imagefilledrectangle($img, 0, 0, 1079, 1511, hexdec(substr($paper, 1)));
        $accentColor = hexdec(substr($accent, 1));
        imagesetthickness($img, 6);
        imagerectangle($img, 38, 38, 1041, 1473, $accentColor);
        imagesetthickness($img, 2);
        imagerectangle($img, 54, 54, 1025, 1457, $accentColor);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        $hash = hash('sha256', $bytes);
        Storage::disk('local')->put("studio/assets/$hash.png", $bytes);

        return $hash;
    }

    private static function hex(?string $value, string $fallback): string
    {
        $value = strtolower(trim((string) $value));
        if (preg_match('/^#[0-9a-f]{6}$/', $value)) {
            return $value;
        }

        return $fallback;
    }

    private static function isDark(string $hex): bool
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));

        return (($r * 299) + ($g * 587) + ($b * 114)) < 140000;
    }
}
