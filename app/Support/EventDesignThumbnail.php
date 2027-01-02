<?php

namespace App\Support;

use App\Models\Event;

/** A private event's own studio invitation, drawn with the same markup as the checkout preview. */
final class EventDesignThumbnail
{
    public static function html(Event $event): ?string
    {
        if (! $event->is_private || empty($event->invitation_field_values[VelvetGold::KEY])) {
            return null;
        }

        try {
            $snapshot = VelvetGold::stored($event);
            if (empty($snapshot['layout']['studio'])) {
                return null;
            }

            return StudioRenderer::html($snapshot['layout'], StudioRenderer::values($event, null, ''), $snapshot['portrait'] ?? null, null, false, null);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
