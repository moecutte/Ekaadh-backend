<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Cached image of a private event's own studio invitation. */
final class EventDesignThumbnail
{
    private const WIDTH = 600;

    public static function url(Event $event): ?string
    {
        $key = $event->invitation_field_values[VelvetGold::KEY] ?? null;
        if (! $event->is_private || $event->invitationDesign?->blade_key !== 'studio' || ! is_string($key) || ! Str::isUuid($key)) {
            return null;
        }

        return route('private-events.thumbnail', [$event, 'v' => self::version($event)]);
    }

    public static function version(Event $event): string
    {
        return substr(hash('sha256', json_encode([1, app()->getLocale(), StudioRenderer::values($event, null, '')])), 0, 20);
    }

    public static function jpeg(Event $event): ?string
    {
        $disk = Storage::disk('local');
        $dir = 'invitation-thumbnails/'.$event->id;
        $path = $dir.'/'.self::version($event).'.jpg';
        if ($disk->exists($path)) {
            return $disk->get($path);
        }

        try {
            $snapshot = VelvetGold::stored($event);
            if (empty($snapshot['layout']['studio'])) {
                return null;
            }
            $png = StudioRenderer::render($snapshot['layout'], StudioRenderer::values($event, null, ''), $snapshot['portrait'] ?? null, null, false)['image'];
            $image = imagecreatefromstring(base64_decode(substr($png, strpos($png, ',') + 1)));
            if (imagesx($image) > self::WIDTH) {
                $image = imagescale($image, self::WIDTH, -1, IMG_BICUBIC);
            }
            ob_start();
            imagejpeg($image, null, 85);
            $jpeg = ob_get_clean();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        // Keep a couple of versions so switching language does not re-render every time.
        $old = collect($disk->files($dir))->sortByDesc(fn ($file) => $disk->lastModified($file))->slice(2);
        $disk->delete($old->all());
        $disk->put($path, $jpeg);

        return $jpeg;
    }
}
