<?php

namespace App\Support;

use App\Models\Event;
use App\Models\InvitationDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VelvetGold
{
    public const KEY = '__velvet_v1';

    public const SLOT = 'data-velvet-slot="portrait"';

    public static function supports(InvitationDesign $design): bool
    {
        return $design->isPrivateAudience() && in_array($design->blade_key, ['velvet_gold','studio'], true) && $design->render_mode === 'blade';
    }

    public static function path(InvitationDesign $design): string
    {
        return 'invitation-layouts/velvet-v1/'.$design->getKey().'.json';
    }

    public static function layouts(InvitationDesign $design): array
    {
        if ($design->blade_key === 'studio') return InvitationStudio::layouts($design);
        $disk = Storage::disk('local');
        $path = self::path($design);
        if ($disk->exists($path)) {
            return $disk->json($path) ?? throw new \RuntimeException('Could not read the Velvet Gold layout.');
        }

        $base = [
            'background' => '#03241b', 'accent' => '#edc367', 'ink' => '#fff3d6',
            'style' => 'italic', 'heading' => 'CASUUMAAD AROOS', 'branch' => true,
            'frame' => 'arch', 'width' => 40,
        ];

        return [
            'photo' => $base + ['size' => 48, 'spacing' => 1],
            'plain' => $base + ['size' => 63, 'spacing' => 6],
        ];
    }

    public static function revision(array $layouts): string
    {
        return hash('sha256', json_encode($layouts, JSON_THROW_ON_ERROR));
    }

    public static function preview(InvitationDesign $design, bool $photo): array
    {
        $layouts = self::layouts($design);
        $mode = $layouts['plain']['studio']['mode'] ?? 'optional';
        if ($mode === 'none') $photo = false;
        if ($mode === 'required' && !$photo) $layouts['plain']['variant'] = 'photo';

        return [
            'layout' => $layouts[$photo ? 'photo' : 'plain'],
            'slot' => $photo,
            'revision' => self::revision($layouts),
        ];
    }

    // Both clients send a resized JPEG. Re-encode it to strip metadata before storage.
    private static function portrait(mixed $input): string
    {
        $bytes = $input instanceof UploadedFile ? $input->get()
            : (is_string($input) && strlen($input) <= 1400000 ? base64_decode($input, true) : false);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || max($info[0], $info[1]) > 1024
            || min($info[0], $info[1]) < 1 || ! function_exists('imagecreatefromstring')
            || ! ($image = @imagecreatefromstring($bytes))) {
            throw ValidationException::withMessages(['velvet_photo' => [__('velvet.invalid')]]);
        }
        ob_start();
        try {
            $ok = imagejpeg($image, null, 91);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! $jpeg) {
            throw ValidationException::withMessages(['velvet_photo' => [__('velvet.invalid')]]);
        }

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    // The design, version and photo presence must match the last preview.
    public static function snapshot(InvitationDesign $design, array $data): ?array
    {
        $revision = $data['velvet_revision'] ?? null;
        $photo = $data['velvet_photo'] ?? null;
        if ($design->blade_key === 'studio') {
            $mode = InvitationStudio::release($design->slug)['mode'];
            if (($mode === 'required' && !$photo) || ($mode === 'none' && $photo)) {
                throw ValidationException::withMessages(['velvet_photo'=>[__('velvet.invalid')]]);
            }
            if (!$revision && !$photo && empty($data['velvet_has_photo'])) {
                return ['layout'=>self::layouts($design)['plain'],'portrait'=>null];
            }
        }
        if ($revision === null && $photo === null && empty($data['velvet_has_photo'])) {
            return null; // Older clients keep the original ticket template.
        }
        if (! self::supports($design) || (bool) ($data['velvet_has_photo'] ?? false) !== ($photo !== null)) {
            throw ValidationException::withMessages(['velvet_photo' => [__('velvet.invalid')]]);
        }
        $layouts = self::layouts($design);
        if ($revision !== self::revision($layouts)) {
            throw ValidationException::withMessages(['velvet_revision' => [__('velvet.changed')]]);
        }

        return [
            'layout' => $layouts[$photo !== null ? 'photo' : 'plain'],
            'portrait' => $photo !== null ? self::portrait($photo) : null,
        ];
    }

    public static function checkout(?array $snapshot, array $values, callable $create): array
    {
        unset($values[self::KEY]);
        $path = null;
        if ($snapshot !== null) {
            $values[self::KEY] = (string) Str::uuid();
            $path = 'invitation-checkouts/'.$values[self::KEY].'.json';
        }
        try {
            if ($path && ! Storage::disk('local')->put($path, json_encode($snapshot, JSON_THROW_ON_ERROR))) {
                throw ValidationException::withMessages(['velvet_photo' => [__('velvet.retry')]]);
            }

            return DB::transaction(fn () => $create($values));
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    // Dompdf has no object-fit. Match the centered crop used by the guest page.
    public static function squarePortrait(string $uri): string
    {
        $image = imagecreatefromstring(base64_decode(explode(',', $uri, 2)[1], true));
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        if ($w === $h) {
            return $uri;
        }
        $crop = imagecrop($image, [
            'x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2),
            'width' => $side, 'height' => $side,
        ]);
        ob_start();
        try {
            imagejpeg($crop, null, 94);

            return 'data:image/jpeg;base64,'.base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }

    // Never resolve a storage key from caller-provided preview fields.
    public static function stored(Event $event): ?array
    {
        $key = $event->invitation_field_values[self::KEY] ?? null;
        if (! $event->is_private || ! is_string($key) || ! Str::isUuid($key)) {
            return null;
        }

        return Storage::disk('local')->json('invitation-checkouts/'.$key.'.json')
            ?? throw new \RuntimeException('Invitation snapshot unavailable.');
    }
}
