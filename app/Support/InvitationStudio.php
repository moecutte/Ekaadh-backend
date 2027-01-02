<?php

namespace App\Support;

use App\Models\InvitationDesign;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class InvitationStudio
{
    public static function catalogSample(array $doc): array
    {
        $values = ['couple' => 'Amina & Hassan', 'date' => '18 July 2027', 'date_iso' => '2027-07-18', 'time' => '6:00 PM', 'title' => $doc['audience'] === 'public_event' ? 'Somaliland' : $doc['name'], 'guest' => 'Hodan Ali', 'venue' => 'Hargeisa', 'type' => 'General', 'status' => 'Valid', 'code' => 'EKD-PREVIEW'];
        foreach (self::fields($doc) as $f) {
            $values[$f['field_key']] ??= $f['label'];
        }
        return $values;
    }

    public const TYPES = ['text', 'title', 'couple', 'guest', 'date', 'time', 'venue', 'code', 'type', 'status', 'photo', 'cover', 'art', 'shape', 'qr', 'field'];

    public const FONTS = ['Serif', 'Sans', 'Mono'];

    public static function path(string $slug): string
    {
        abort_unless(preg_match('/^studio-[a-f0-9-]{36}-v\d+$/D', $slug), 404);

        return "studio/releases/$slug.json";
    }

    public static function release(string $slug): array
    {
        return Storage::disk('local')->json(self::path($slug)) ?? throw new \RuntimeException('Missing design release');
    }

    public static function layouts(InvitationDesign $design): array
    {
        $doc = self::release($design->slug);
        $layouts = [];
        foreach (['plain', 'photo'] as $variant) {
            $layouts[$variant] = [
                'studio' => $doc, 'variant' => $variant, 'background' => $doc['paper'],
                'accent' => '#bd913b', 'heading' => $doc['name'],
            ];
        }

        return $layouts;
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['design' => $message]);
    }

    public static function validate(array $doc, bool $publish): array
    {
        $doc = validator(['doc' => $doc], [
            'doc' => 'required|array:name,audience,category,mode,width,height,paper,pages,tier,starter,typeset,date_format',
            'doc.typeset' => 'sometimes|integer|in:1',
            'doc.date_format' => 'sometimes|in:'.implode(',', array_keys(StudioTypography::DATE_FORMATS)),
            'doc.starter' => 'sometimes|integer|between:0,40',
            'doc.name' => 'required|string|max:80',
            'doc.audience' => 'required|in:public_event,private_invitation',
            'doc.category' => 'nullable|integer|min:1',
            'doc.tier' => 'required|in:standard,premium',
            'doc.mode' => 'required|in:none,optional,required',
            'doc.width' => 'required|integer|between:600,2000',
            'doc.height' => 'required|integer|between:600,2400',
            'doc.paper' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'doc.pages' => 'required|array:plain,photo,plainTicket,photoTicket',
            'doc.pages.*' => 'array|list|max:40',
            'doc.pages.*.*' => 'array:id,kind,x,y,w,h,text,color,font,size,min,align,style,shape,fit,opacity,locked,hidden,editable,required,asset,wrap,key,crop,tracking,caps',
            'doc.pages.*.*.tracking' => 'sometimes|integer|between:0,50',
            'doc.pages.*.*.caps' => 'sometimes|boolean',
            'doc.pages.*.*.crop' => 'sometimes|boolean',
            'doc.pages.*.*.id' => 'required|uuid',
            'doc.pages.*.*.kind' => 'required|in:'.implode(',', self::TYPES),
            'doc.pages.*.*.color' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'doc.pages.*.*.text' => 'nullable|string|max:180',
            'doc.pages.*.*.key' => ['nullable', 'regex:/^custom_[a-f0-9]{8}$/D'],
            'doc.pages.*.*.asset' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'doc.pages.*.*.font' => 'required|in:'.implode(',', StudioTypography::fonts()),
            'doc.pages.*.*.align' => 'required|in:left,center,right',
            'doc.pages.*.*.style' => 'required|in:regular,bold,italic',
            'doc.pages.*.*.shape' => 'required|in:rectangle,arch,circle,frame',
            'doc.pages.*.*.fit' => 'required|in:cover,contain',
            'doc.pages.*.*.opacity' => 'required|integer|between:1,100',
            'doc.pages.*.*.size' => 'required|integer|between:12,240',
            'doc.pages.*.*.min' => 'required|integer|between:10,240',
            ...collect(['x', 'y', 'w', 'h'])->mapWithKeys(fn ($k) => ["doc.pages.*.*.$k" => 'required|integer|between:0,2400'])->all(),
            ...collect(['locked', 'hidden', 'editable', 'required', 'wrap'])->mapWithKeys(fn ($k) => ["doc.pages.*.*.$k" => 'required|boolean'])->all(),
        ])->validate()['doc'];
        $public = $doc['audience'] === 'public_event';
        if ($public && $doc['mode'] !== 'none') {
            self::fail('Public tickets cannot request a customer portrait.');
        }
        $required = $public ? ['plainTicket'] : match ($doc['mode']) {
            'none' => ['plain', 'plainTicket'], 'required' => ['photo', 'photoTicket'],
            default => ['plain', 'photo', 'plainTicket', 'photoTicket']
        };
        $art = [];
        foreach ($doc['pages'] as $page => $layers) {
            if (count(array_unique(array_column($layers, 'id'))) !== count($layers)) {
                self::fail('Duplicate layer.');
            }
            $visible = collect($layers)->reject(fn ($l) => $l['hidden']);
            $ticket = str_ends_with($page, 'Ticket');
            foreach ($layers as $l) {
                if ($public && in_array($l['kind'], ['couple', 'photo', 'field'], true)) {
                    self::fail('Public tickets can only use event and admission fields.');
                }
                if (! $public && $l['kind'] === 'cover') {
                    self::fail('Event covers belong on public tickets.');
                }
                if ($l['kind'] === 'photo' && ! str_starts_with($page, 'photo')) {
                    self::fail('Use the photo layout for portraits.');
                }
                if ($l['kind'] === 'cover' && collect($layers)->where('kind', 'cover')->count() > 1) {
                    self::fail('Use one event cover on each public ticket.');
                }
                if (min($l['w'], $l['h']) < 10 || $doc['width'] < $l['x'] + $l['w'] || $doc['height'] < $l['y'] + $l['h'] || $l['min'] > $l['size']) {
                    self::fail("Check the bounds or text size on $page.");
                }
                if ($l['kind'] === 'field' && (empty($l['key']) || blank($l['text']) || mb_strlen($l['text']) > 80)) {
                    self::fail('Give the custom field a short label.');
                }
                if ($l['kind'] === 'art') {
                    $asset = $l['asset'] ?? '';
                    if (! $asset || ! Storage::disk('local')->exists("studio/assets/$asset.png")) {
                        self::fail('Missing artwork. Upload it again.');
                    }
                    $art[$asset] = true;
                }
                if (! $ticket && in_array($l['kind'], ['qr', 'code'], true)) {
                    self::fail('Keep entry credentials off shared invitations.');
                }
            }
            if (! $publish || ! in_array($page, $required, true)) {
                continue;
            }
            $kinds = $visible->pluck('kind');
            if (! $kinds->intersect(['title', 'couple', 'field'])->count()) {
                self::fail("Add a title, names or custom field to $page.");
            }
            if ($public && (! $kinds->contains('guest') || ! $kinds->contains('status'))) {
                self::fail('Include the guest name and ticket status on public tickets.');
            }
            if ($kinds->filter(fn ($k) => $k === 'photo')->count() !== (int) str_starts_with($page, 'photo')) {
                self::fail("Check the photo slot on $page.");
            }
            if (! $ticket) {
                continue;
            }
            $qr = $visible->where('kind', 'qr');
            if ($qr->count() !== 1) {
                self::fail("Add exactly one visible entry QR to $page.");
            }
            $q = $qr->first();
            if ($q['w'] !== $q['h'] || $q['w'] < $doc['width'] * .24 || $q['opacity'] != 100) {
                self::fail("QR must be square, opaque and at least 24% of canvas width on $page.");
            }
            foreach ($visible as $l) {
                if (in_array($l['kind'], ['art', 'cover', 'shape', 'qr'], true)) {
                    continue;
                }
                if ($l['x'] < $q['x'] + $q['w'] && $q['x'] < $l['x'] + $l['w'] && $l['y'] < $q['y'] + $q['h'] && $q['y'] < $l['y'] + $l['h']) {
                    self::fail("Move content away from the QR on $page.");
                }
            }
        }
        if (count($art) > 12) {
            self::fail('Use up to 12 different artworks.');
        }
        foreach ($required as $page) {
            if (! isset($doc['pages'][$page])) {
                self::fail("Missing $page.");
            }
        }

        return $doc;
    }

    public static function fields(array $doc): array
    {
        $fields = ['venue' => ['field_key' => 'venue', 'label' => 'Venue', 'field_type' => 'text', 'maps_to_couple' => false, 'is_required' => true]];
        foreach ($doc['pages'] as $page => $layers) {
            if (($doc['mode'] === 'none' && str_starts_with($page, 'photo')) || ($doc['mode'] === 'required' && str_starts_with($page, 'plain'))) {
                continue;
            }
            foreach ($layers as $l) {
                if ($l['hidden']) {
                    continue;
                }
                $labels = match ($l['kind']) {
                    'couple' => ['couple_name_1' => 'First name', 'couple_name_2' => 'Second name'],
                    'title' => ['title' => 'Event title'], 'venue' => ['venue' => 'Venue'],
                    'field' => [$l['key'] => $l['text']],default => []
                };
                foreach ($labels as $key => $label) {
                    if ($l['kind'] === 'field' && ! $l['editable']) {
                        continue;
                    }
                    $fields[$key] = ['field_key' => $key, 'label' => $label, 'field_type' => 'text', 'maps_to_couple' => str_starts_with($key, 'couple_'),
                        'is_required' => $l['kind'] !== 'field' || $l['required'] || ($fields[$key]['is_required'] ?? false)];
                }
            }
        }

        return array_values($fields);
    }
}
