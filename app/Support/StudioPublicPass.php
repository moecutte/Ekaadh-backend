<?php

namespace App\Support;

use App\Models\Event;
use App\Models\InvitationDesign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StudioPublicPass
{
    public const NAME = 'Ekaadh Classic';

    public static function document(string $name = self::NAME): array
    {
        $logo = self::storeAsset(public_path('images/ekaadh-logo-white.png'));

        return [
            'name' => Str::limit($name !== '' ? $name : self::NAME, 80, ''),
            'audience' => InvitationDesign::AUDIENCE_PUBLIC,
            'category' => null,
            'tier' => 'standard',
            'width' => 1080,
            'height' => 1512,
            'mode' => 'none',
            'paper' => '#ffffff',
            'pages' => [
                'plainTicket' => [
                    self::layer('shape', 0, 0, 1080, 780, '', 40, '#171953', ['locked' => true]),
                    self::layer('cover', 0, 0, 1080, 780, '', 40, '#ffffff', ['fit' => 'cover', 'locked' => true]),
                    self::layer('shape', 0, 0, 1080, 780, '', 40, '#0b1238', ['opacity' => 58, 'locked' => true]),
                    self::layer('art', 48, 46, 230, 72, '', 40, '#ffffff', ['asset' => $logo, 'fit' => 'contain', 'locked' => true]),
                    self::layer('shape', 792, 52, 240, 58, '', 40, '#cdf9e7'),
                    self::layer('status', 792, 52, 240, 58, '', 28, '#065841', ['style' => 'bold', 'font' => 'Sans']),
                    self::layer('title', 48, 430, 984, 150, '', 72, '#ffffff', ['style' => 'bold', 'font' => 'Sans', 'align' => 'left']),
                    self::layer('venue', 48, 590, 984, 70, '', 34, '#f1f2ff', ['font' => 'Sans', 'align' => 'left']),
                    self::layer('shape', 0, 780, 1080, 118, '', 40, '#f0f2ff', ['locked' => true]),
                    self::layer('date', 48, 798, 984, 82, '', 34, '#252c7c', ['style' => 'bold', 'font' => 'Sans']),
                    self::layer('text', 48, 930, 460, 36, 'TICKET HOLDER', 18, '#606d87', ['style' => 'bold', 'font' => 'Sans', 'align' => 'left']),
                    self::layer('guest', 48, 968, 460, 64, '', 32, '#101936', ['style' => 'bold', 'font' => 'Sans', 'align' => 'left']),
                    self::layer('text', 572, 930, 460, 36, 'TICKET TYPE', 18, '#606d87', ['style' => 'bold', 'font' => 'Sans', 'align' => 'right']),
                    self::layer('type', 572, 968, 460, 64, '', 32, '#101936', ['style' => 'bold', 'font' => 'Sans', 'align' => 'right']),
                    self::layer('shape', 48, 1060, 984, 10, '', 40, '#dce0f2', ['locked' => true]),
                    self::layer('qr', 400, 1090, 280, 280, '', 40, '#101936'),
                    self::layer('code', 180, 1384, 720, 52, '', 28, '#252c7c', ['style' => 'bold', 'font' => 'Mono']),
                ],
            ],
        ];
    }

    public static function ensurePublished(): InvitationDesign
    {
        $existing = InvitationDesign::query()
            ->where('blade_key', 'studio')
            ->where('audience', InvitationDesign::AUDIENCE_PUBLIC)
            ->where('name', self::NAME)
            ->where('is_active', true)
            ->get()
            ->first(function (InvitationDesign $design) {
                try {
                    $doc = InvitationStudio::release($design->slug);
                } catch (\Throwable) {
                    return false;
                }

                return collect($doc['pages']['plainTicket'] ?? [])->contains(fn ($layer) => ($layer['kind'] ?? '') === 'cover');
            });

        if ($existing) {
            InvitationDesign::publicEvents()->where('is_default', true)->update(['is_default' => false]);
            $existing->update(['is_default' => true, 'is_active' => true]);

            return $existing->fresh();
        }

        $doc = InvitationStudio::validate(self::document(), true);
        $id = (string) Str::uuid();
        $slug = 'studio-'.$id.'-v1';
        $disk = Storage::disk('local');
        if (! $disk->put(InvitationStudio::path($slug), json_encode($doc, JSON_THROW_ON_ERROR))) {
            abort(503);
        }
        $item = [
            'id' => $id,
            'revision' => (string) Str::uuid(),
            'name' => $doc['name'],
            'audience' => $doc['audience'],
            'category' => null,
            'updated' => now()->toIso8601String(),
            'archived' => false,
            'version' => 1,
            'live' => true,
            'dirty' => false,
            'doc' => $doc,
        ];
        if (! $disk->put("studio/drafts/$id.json", json_encode($item, JSON_THROW_ON_ERROR))) {
            abort(503);
        }

        return DB::transaction(function () use ($doc, $slug) {
            InvitationDesign::publicEvents()->where('is_default', true)->update(['is_default' => false]);

            return InvitationDesign::query()->create([
                'name' => $doc['name'],
                'slug' => $slug,
                'render_mode' => 'blade',
                'blade_key' => 'studio',
                'audience' => InvitationDesign::AUDIENCE_PUBLIC,
                'tier' => 'standard',
                'is_active' => true,
                'is_default' => true,
                'card_bg' => $doc['paper'],
                'header_from' => '#171953',
                'header_to' => '#323891',
                'accent' => '#323891',
                'text_color' => '#101936',
            ]);
        });
    }

    public static function coverDataUri(?Event $event, bool $sample = false): ?string
    {
        $path = $event
            ? ($event->getRawOriginal('invitation_image') ?: $event->getRawOriginal('cover_image'))
            : null;
        $uri = self::fileDataUri(is_string($path) ? $path : null);
        if ($uri || ! $sample) {
            return $uri;
        }

        // Studio previews use the same demo cover as the starter library.
        return self::fileDataUri('images/hero-mock-concert.webp')
            ?? self::fileDataUri('images/ekaadh-logo.png');
    }

    public static function fileDataUri(?string $path): ?string
    {
        if (! is_string($path) || $path === '' || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return null;
        }
        $relative = ltrim(str_replace('\\', '/', $path), '/');
        foreach ([public_path($relative), storage_path('app/public/'.$relative), storage_path('app/'.$relative)] as $file) {
            if (is_file($file) && ($uri = self::bytesDataUri((string) file_get_contents($file), $file))) {
                return $uri;
            }
        }

        return null;
    }

    private static function storeAsset(string $file): string
    {
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        $img = $raw !== '' ? @imagecreatefromstring($raw) : false;
        if (! $img) {
            throw new \RuntimeException('Public pass artwork is missing.');
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        $hash = hash('sha256', $bytes);
        Storage::disk('local')->put("studio/assets/$hash.png", $bytes);

        return $hash;
    }

    private static function bytesDataUri(string $bytes, string $file): ?string
    {
        if ($bytes === '' || ! @imagecreatefromstring($bytes)) {
            return null;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'jpeg' : (in_array($ext, ['png', 'webp'], true) ? $ext : 'png');
        if ($mime === 'webp') {
            $img = imagecreatefromstring($bytes);
            ob_start();
            imagepng($img);
            $bytes = (string) ob_get_clean();
            imagedestroy($img);
            $mime = 'png';
        }

        return 'data:image/'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function layer(string $kind, int $x, int $y, int $w, int $h, string $text, int $size, string $color, array $extra = []): array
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
            'min' => min(16, $size),
            'align' => 'center',
            'font' => 'Sans',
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
}

