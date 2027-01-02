<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Rasterize the published design locally. HTML, shared images and PDF use the same artwork. */
final class StudioRenderer
{
    public static function render(array $layout, array $values, ?string $portrait, ?string $qr, bool $ticket, ?string $cover = null): array
    {
        $doc = $layout['studio'];
        $page = $layout['variant'].($ticket || $doc['audience'] === 'public_event' ? 'Ticket' : '');
        [$doc, $values] = self::prepare($doc, $values, $page);
        $canvas = imagecreatetruecolor($doc['width'], $doc['height']);
        imagefill($canvas, 0, 0, hexdec(substr($doc['paper'], 1)));
        $slot = null;
        $overflow = [];
        $code = null;
        foreach ($doc['pages'][$page] as $l) {
            if ($l['hidden']) {
                continue;
            }
            $kind = $l['kind'];
            if ($kind === 'qr') {
                $code = $l;

                continue;
            }
            $color = hexdec(substr($l['color'], 1));
            ['x' => $x,'y' => $y,'w' => $w,'h' => $h] = $l;
            $target = $canvas;
            if ($l['opacity'] < 100) {
                $target = imagecreatetruecolor($w, $h);
                imagecopy($target, $canvas, 0, 0, $x, $y, $w, $h);
                $x = $y = 0;
            }
            if ($kind === 'shape') {
                if ($l['shape'] === 'frame') {
                    imagesetthickness($target, max(1, (int) ($l['size'] / 10)));
                    imagerectangle($target, $x, $y, $x + $w - 1, $y + $h - 1, $color);
                    imagesetthickness($target, 1);
                } elseif ($l['shape'] === 'circle') {
                    imagefilledellipse($target, $x + intdiv($w, 2), $y + intdiv($h, 2), $w, $h, $color);
                } else {
                    imagefilledrectangle($target, $x, $y, $x + $w - 1, $y + $h - 1, $color);
                }
            } elseif ($kind === 'photo' || $kind === 'art' || $kind === 'cover') {
                if ($kind === 'photo' && ! $portrait) {
                    $slot = $l;

                    continue;
                }
                if ($kind === 'cover' && ! $cover) {
                    continue;
                }
                $raw = match ($kind) {
                    'photo' => self::bytes($portrait),
                    'cover' => self::bytes($cover),
                    default => Storage::disk('local')->get('studio/assets/'.$l['asset'].'.png'),
                };
                $src = @imagecreatefromstring($raw);
                if (! $src) {
                    continue;
                }
                imagealphablending($src, true);
                imagesavealpha($src, true);
                $ratio = $l['fit'] === 'cover' ? max($w / imagesx($src), $h / imagesy($src)) : min($w / imagesx($src), $h / imagesy($src));
                $iw = max(1, round(imagesx($src) * $ratio));
                $ih = max(1, round(imagesy($src) * $ratio));
                $buffer = imagecreatetruecolor($w, $h);
                imagealphablending($buffer, false);
                imagesavealpha($buffer, true);
                imagecopy($buffer, $target, 0, 0, $x, $y, $w, $h);
                imagealphablending($buffer, true);
                imagecopyresampled($buffer, $src, (int) (($w - $iw) / 2), (int) (($h - $ih) / 2), 0, 0, $iw, $ih, imagesx($src), imagesy($src));
                unset($src);
                if (in_array($l['shape'], ['circle', 'arch'])) {
                    for ($i = 0; $i < $h; $i++) {
                        $v = ($i + .5) * 2 / $h - 1;
                        $inset = $l['shape'] === 'arch' && $v > 0 ? 0 : (int) round($w * (1 - sqrt(1 - $v * $v)) / 2);
                        imagecopy($target, $buffer, $x + $inset, $y + $i, $inset, $i, $w - 2 * $inset, 1);
                    }
                } else {
                    imagealphablending($target, true);
                    imagecopy($target, $buffer, $x, $y, 0, 0, $w, $h);
                }
                unset($buffer);
            } else {
                $text = match ($kind) {
                    'text' => $l['text'] ?? '',
                    'field' => $l['editable'] ? ($values[$l['key']] ?? '') : $l['text'],
                    default => $values[$kind] ?? '',
                };
                if (! self::text($target, $l, $x, $y, $color, is_scalar($text) ? (string) $text : '')) {
                    $overflow[] = $kind;
                }
            }
            if ($l['opacity'] < 100) {
                imagecopymerge($canvas, $target, $l['x'], $l['y'], 0, 0, $w, $h, $l['opacity']);
            }
            unset($target);
        }
        if ($code && $qr) {
            $src = imagecreatefromstring(self::bytes($qr));
            $m = (int) ceil($code['w'] * .09);
            $s = $code['w'] - 2 * $m;
            imagefilledrectangle($canvas, $code['x'], $code['y'], $code['x'] + $code['w'] - 1, $code['y'] + $code['w'] - 1, 0xFFFFFF);
            imagecopyresized($canvas, $src, $code['x'] + $m, $code['y'] + $m, 0, 0, $s, $s, imagesx($src), imagesy($src));
        }
        ob_start();
        try {
            imagepng($canvas, null, 3);
            $image = 'data:image/png;base64,'.base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }

        return compact('image', 'slot', 'overflow');
    }

    private static function bytes(string $uri): string
    {
        if (! preg_match('#^data:image/(png|jpeg|jpg|webp);base64,#', $uri)) {
            throw new \InvalidArgumentException('Expected embedded image');
        }

        return base64_decode(explode(',', $uri, 2)[1], true);
    }

    private static function prepare(array $doc, array $values, string $page): array
    {
        $doc = StudioTypography::upgrade($doc);
        if (! empty($doc['typeset'])) {
            if (! empty($values['date_iso'])) {
                $values['date'] = StudioTypography::formatDate($values['date_iso'], $doc['date_format'] ?? null);
            }
            $hasTime = collect($doc['pages'][$page] ?? [])->contains(fn ($l) => $l['kind'] === 'time' && ! $l['hidden']);
            if (! $hasTime && ! empty($values['time']) && ! empty($values['date_iso'])) {
                $values['date'] = implode(' · ', array_filter([$values['date'] ?? '', $values['time']]));
            }
        }

        return [$doc, $values];
    }

    private static function text($image, array $l, int $x, int $y, int $color, string $value): bool
    {
        if (trim($value) === '') {
            return true;
        }
        $best = self::fit($l, $value);
        if (!$best) return false;
        [$lines, $widths, $size, $font, $lead, $track, $baseline] = $best;
        $top = $y + ($l['h'] - count($lines) * $size * $lead) / 2;
        foreach ($lines as $i => $line) {
            $dx = ($l['w'] - $widths[$i]) * match ($l['align']) {
                'left' => 0,'right' => 1,default => .5
            };
            $base = (int) round($top + $size * ($baseline + $lead * $i));
            if ($track <= 0) {
                imagettftext($image, $size * .75, 0, (int) round($x + $dx), $base, $color, $font, $line);

                continue;
            }
            $chars = mb_str_split($line);
            $prefix = '';
            foreach ($chars as $n => $char) {
                $offset = $n ? self::advance($font, $size, $prefix) + $n * $track * $size : 0;
                imagettftext($image, $size * .75, 0, (int) round($x + $dx + $offset), $base, $color, $font, $char);
                $prefix .= $char;
            }
        }

        return $size >= $l['min'];
    }

    // Advance width measured between two sentinel glyphs, so side bearings are included.
    private static function advance(string $font, float $size, string $text): float
    {
        static $cache = [], $sentinel = [];
        $key = $font.'|'.$text;
        if (! isset($cache[$key])) {
            $box = fn ($s) => imagettfbbox(75, 0, $font, $s)[2];
            $sentinel[$font] ??= $box('||');
            $cache[$key] = ($box('|'.$text.'|') - $sentinel[$font]) / 100;
        }

        return $cache[$key] * $size;
    }

    private static function fit(array $l, string $value): ?array
    {
        $face = StudioTypography::face($l['font'], $l['style']);
        if ($face) {
            $font = StudioTypography::path($face);
        } else {
            $family = $l['font'] === 'Mono' ? 'SansMono' : $l['font'];
            $suffix = match ($l['style']) {
                'bold' => '-Bold','italic' => $family === 'Serif' ? '-Italic' : '-Oblique',default => ''
            };
            $font = base_path("vendor/dompdf/dompdf/lib/fonts/DejaVu$family$suffix.ttf");
        }
        $value = trim(preg_replace('/\s+/u', ' ', mb_substr(trim($value), 0, 512)));
        if (! empty($l['caps'])) {
            $value = mb_strtoupper($value);
        }
        $script = StudioTypography::isScript($l['font']);
        $track = $face ? ($l['tracking'] ?? 0) / 100 : 0;
        $lead = $script ? 1.15 : 1.2;
        $baseline = .95;
        $room = $l['w'];
        if ($face) {
            [$ascent, $descent] = StudioTypography::metrics($face);
            $baseline = ($lead - $ascent - $descent) / 2 + $ascent;
            $room = $l['w'] * ($script ? .94 : .98);
        }
        $measure = static function ($line, $size) use ($font, $face, $track) {
            if ($face) {
                return self::advance($font, $size, $line) + max(0, mb_strlen($line) - 1) * $track * $size;
            }
            $box = imagettfbbox($size * .75, 0, $font, $line);

            return $box[2] - $box[0];
        };
        $wrap = static function (int $size, float $limit) use ($l, $value, $measure) {
            $lines = [];
            $line = '';
            foreach (explode(' ', $value) as $word) {
                $next = trim("$line $word");
                if ($l['wrap'] && $line !== '' && $measure($next, $size) > $limit) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $next;
                }
            }
            $lines[] = $line;

            return $lines;
        };
        $search = static function (callable $layout) use ($l, $measure, $room, $lead) {
            $lo = 8;
            $hi = $l['size'];
            $best = null;
            while ($lo <= $hi) {
                $size = intdiv($lo + $hi, 2);
                $lines = $layout($size);
                $widths = array_map(fn ($t) => $measure($t, $size), $lines);
                if (max($widths) <= $room && count($lines) * $size * $lead <= $l['h']) {
                    $best = [$lines, $widths, $size];
                    $lo = $size + 1;
                } else {
                    $hi = $size - 1;
                }
            }

            return $best;
        };
        $best = $search(fn ($size) => $wrap($size, $room));
        if (! $best) {
            return null;
        }
        if ($face && $l['wrap']) {
            $names = $l['kind'] === 'couple' ? explode(' & ', $value, 2) : [];
            if (count($names) === 2) {
                // Stack the couple's names when there is room for a generous arrangement.
                $three = $search(fn () => [$names[0], '&', $names[1]]);
                $two = $search(fn () => [$names[0].' &', $names[1]]);
                if ($three && $l['align'] === 'center' && $three[2] >= $l['size'] * .8) {
                    $best = $three;
                } elseif ($two && count($best[0]) > 1 && $two[2] >= $best[2] * .85) {
                    $best = $two;
                }
            } elseif (count($best[0]) > 1) {
                // Balance wrapped lines so a single word is not stranded.
                [$lines, , $size] = $best;
                $lo = 0.0;
                $hi = (float) $room;
                for ($i = 0; $i < 8; $i++) {
                    $mid = ($lo + $hi) / 2;
                    $try = $wrap($size, $mid);
                    if (count($try) <= count($lines)) {
                        $hi = $mid;
                        $lines = $try;
                    } else {
                        $lo = $mid;
                    }
                }
                $best = [$lines, array_map(fn ($t) => $measure($t, $size), $lines), $size];
            }
        }

        return [...$best, $font, $lead, $track, $baseline];
    }

    public static function values($event, $ticket, string $guest): array
    {
        return [
            'couple' => implode(' & ', array_filter([$event->couple_name_1, $event->couple_name_2])),
            'guest' => $guest, 'title' => $event->title, 'venue' => $event->venue,
            'date' => trim(($event->event_date?->translatedFormat('d M Y') ?? '').'  '.($event->event_time ? date('g:i A', strtotime($event->event_time)) : '')),
            'date_iso' => $event->event_date?->format('Y-m-d') ?? '',
            'time' => StudioTypography::formatTime($event->event_time),
            'code' => $ticket?->ticket_code, 'status' => in_array($ticket?->status, ['valid', 'used', 'cancelled'], true) ? __('ui.'.$ticket->status) : ucfirst((string) $ticket?->status), 'type' => $ticket?->ticket_type_name,
        ] + ($event->invitation_field_values ?? []);
    }

    public static function ticketPdf($ticket, array $snapshot, string $qr)
    {
        $values = self::values($ticket->event, $ticket, (string) $ticket->holder_name);
        return self::documentPdf($snapshot['layout'], $values, $snapshot['portrait'] ?? null, $qr, true,
            StudioPublicPass::coverDataUri($ticket->event));
    }

    public static function documentPdf(array $layout, array $values, ?string $photo, ?string $qr, bool $ticket, ?string $cover)
    {
        $height = 420 * $layout['studio']['height'] / $layout['studio']['width'];
        if (! empty(StudioTypography::upgrade($layout['studio'])['typeset'])) {
            // Dompdf cannot place these typefaces reliably, so embed the same artwork used for sharing.
            $image = imagecreatefromstring(self::bytes(self::render($layout, $values, $photo, $qr, $ticket, $cover)['image']));
            ob_start();
            imagejpeg($image, null, 93);
            $jpeg = base64_encode(ob_get_clean());
            $html = '<img alt="" src="data:image/jpeg;base64,'.$jpeg.'" style="position:absolute;left:0;top:0;width:420pt;height:'.$height.'pt">';
        } else {
            $html = self::html($layout, $values, $photo, $qr, $ticket, $cover, false, true);
        }

        return Pdf::loadHTML('<html><head><meta charset="utf-8"><style>@page{margin:0}body{margin:0}</style></head><body>'.$html.'</body></html>')
            ->setPaper([0, 0, 420, $height]);
    }

    // One document model. Browser coordinates are fluid, print coordinates use points.
    public static function html(array $layout, array $values, ?string $photo, ?string $qr, bool $ticket,
        ?string $cover, bool $slot = false, bool $print = false, bool $live = false): string
    {
        $doc = $layout['studio'];
        $public = $doc['audience'] === 'public_event';
        $page = $layout['variant'].($ticket || $public ? 'Ticket' : '');
        [$doc, $values] = self::prepare($doc, $values, $page);
        $width = $doc['width'];
        $height = $doc['height'];
        $scale = 420 / $width;
        $unit = static fn ($v, $base) => $print ? round($v*$scale, 4).'pt' : round($v*100/$base, 5).'%';
        $paper = e($doc['paper']);
        $style = $print ? '' : "container-type:inline-size;position:relative;isolation:isolate;overflow:hidden;width:100%;max-width:480px;margin:auto;aspect-ratio:$width/$height;background:$paper;";
        if ($public && !$print) $style .= 'border-radius:22px;box-shadow:0 12px 28px #15234524;';
        $out = $print ? '<div style="position:absolute;left:0;top:0;width:420pt;height:'.($height*$scale).'pt;background:'.$paper.'"></div>'
            : '<article data-studio data-layout="'.e($page).'" class="invitation-design-card" style="'.$style.'">';
        $layers = collect($doc['pages'][$page])->reject(fn ($l) => $l['hidden'])->sortBy(fn ($l) => $l['kind']==='qr');
        $step = 0;
        $faces = [];
        foreach ($layers as $l) {
            $kind = $l['kind'];
            $x = $l['x']; $y = $l['y']; $w = $l['w']; $h = $l['h'];
            $color = e($l['color']);
            $radius = match ($l['shape']) {'circle'=>'50%', 'arch'=>'50% 50% 0 0', default=>'0'};
            $src = match ($kind) {
                'photo'=>$photo, 'cover'=>$cover, 'qr'=>$ticket ? $qr : null,
                'art'=>'data:image/png;base64,'.base64_encode(Storage::disk('local')->get('studio/assets/'.$l['asset'].'.png')),
                default=>null,
            };
            $style = 'position:absolute;box-sizing:border-box;margin:0;padding:0;overflow:hidden;opacity:'.($l['opacity']/100).';';
            $tag = 'div';
            $attr = '';
            $content = '';
            if (in_array($kind,['photo','art','cover','qr'],true)) {
                if (!$src && !($slot && $kind==='photo')) continue;
                $tag = 'img';
                $attr = $src ? ' src="'.e($src).'"' : ' data-velvet-slot="portrait"';
                $attr .= ' alt="'.($kind==='qr'?'Entry QR':'').'"';
                if ($kind==='qr') {
                    $h = $w;
                    $style .= 'background:white;image-rendering:pixelated;object-fit:contain;opacity:1;';
                } else {
                    $style .= 'object-fit:'.($l['fit']==='contain'?'contain':'cover').';border-radius:'.$radius.';';
                    if ($print && $src) {
                        $src = self::printImage($src, $l);
                        $attr = ' src="'.e($src).'" alt=""';
                    }
                }
            } elseif ($kind==='shape') {
                $style .= "background:$color;border-radius:$radius;";
            } else {
                $value = match ($kind) {
                    'text'=>$l['text'] ?? '',
                    'field'=>$l['editable'] ? ($values[$l['key']] ?? '') : $l['text'],
                    default=>$values[$kind] ?? '',
                };
                $bind = null;
                if ($live && ! $print) {
                    $bind = match ($kind) {
                        'couple', 'title', 'venue' => $kind,
                        'field' => $l['editable'] ? (string) $l['key'] : null,
                        default => null,
                    };
                }
                $empty = !is_scalar($value) || trim((string)$value)==='';
                if ($empty && $bind === null) continue;
                $fit = $empty ? null : self::fit($l, (string)$value);
                [$lines,,$size,,$lead,$track] = $fit ?? [[$empty ? '' : (string)$value],[],8,null,1.2,0];
                $face = StudioTypography::face($l['font'], $l['style']);
                $liveAttr = '';
                if ($bind !== null) {
                    $script = StudioTypography::isScript($l['font']);
                    $liveAttr = ' data-live="'.e(json_encode([
                        'key' => $bind, 'value' => $empty ? '' : (string) $value,
                        'y' => $y, 'w' => $w, 'h' => $h, 'W' => $width, 'H' => $height,
                        'size' => $l['size'], 'wrap' => (bool) $l['wrap'], 'caps' => ! empty($l['caps']),
                        'face' => (bool) $face, 'couple' => $kind === 'couple', 'align' => $l['align'],
                        'lead' => $script ? 1.15 : 1.2, 'track' => $face ? ($l['tracking'] ?? 0) / 100 : 0,
                        'room' => $face ? $w * ($script ? .94 : .98) : $w,
                    ])).'"';
                }
                $family = match ($l['font']) {
                    'Mono'=>$print?'DejaVu Sans Mono':'monospace',
                    'Sans'=>$print?'DejaVu Sans':'Arial,sans-serif',
                    default=>$print?'DejaVu Serif':'Georgia,serif',
                };
                $align = e($l['align']);
                $em = fn ($v) => $print ? round($v*$scale, 3).'pt' : round($v*100/$width, 4).'cqw';
                $sizeUnit = $em($size);
                $y += max(0,($h-count($lines)*$size*$lead)/2);
                $h = count($lines)*$size*$lead;
                if ($face) {
                    $faces[] = $face;
                    $family = $print ? "'ek-$face'" : "'ek-$face',".StudioTypography::FACES[$l['font']][4];
                    $style .= "font-weight:normal;font-style:normal;font-synthesis:none;text-transform:none;letter-spacing:".($track ? $em($track*$size) : '0').';';
                    if (!$print) {
                        $style .= 'overflow:visible;';
                        // Trailing letter spacing would otherwise shift centred text.
                        if ($track && $align !== 'left') $style .= 'padding-left:'.$em($track*$size).';';
                    }
                } else {
                    if ($l['style']==='bold') $style .= 'font-weight:bold;';
                    if ($l['style']==='italic') $style .= 'font-style:italic;';
                }
                $style .= "font-family:$family;font-size:$sizeUnit;line-height:$lead;text-align:$align;color:$color;white-space:nowrap;";
                if ($print) {
                    // Position each fitted line explicitly. Dompdf applies extra leading to br.
                    $style .= 'overflow:visible;line-height:'.($size*$scale).'pt;';
                    foreach ($lines as $i => $line) {
                        $top = $unit($y + $size*($lead*$i - .05), $height);
                        $left = $unit($x, $width);
                        $span = $unit($w, $width);
                        $out .= '<div style="'.$style."left:$left;top:$top;width:$span;".'">'.e($line).'</div>';
                    }
                    continue;
                }
                if (! empty($doc['typeset']) && in_array($kind, ['date', 'time'], true)) {
                    [$pattern, $upper] = StudioTypography::DATE_FORMATS[$doc['date_format'] ?? 'long'] ?? StudioTypography::DATE_FORMATS['long'];
                    $joined = $kind === 'date' && ! $layers->contains('kind', 'time');
                    $attr = ' data-when="'.e($kind === 'time' ? 'T' : $pattern.($joined ? ' · T' : '')).'"'
                        .(! empty($l['caps']) || ($kind === 'date' && $upper) ? ' data-upper="1"' : '')
                        .' data-box="'.$l['size'].'|'.$l['h'].'|'.$width.'|'.$height.'|'.$lead.'|'.$track.'|'.($l['y'] + $l['h'] / 2).'"';
                }
                $attr .= $liveAttr;
                $content = implode('<br>',array_map(fn ($line)=>e($line),$lines));
                $step++;
            }
            $style .= 'left:'.$unit($x,$width).';top:'.$unit($y,$height).';width:'.$unit($w,$width).';height:'.$unit($h,$height).';';
            if (!$print) $style .= '--arrival:'.min(500,$step*75).'ms;';
            $out .= '<'.$tag.' data-part="'.e($kind).'" style="'.$style.'"'.$attr.'>'.($tag==='img'?'':$content.'</div>');
        }

        return $print ? $out : StudioTypography::css($faces).$out.'</article>';
    }

    // Dompdf lacks object-fit. Crop only the photo asset, never the text or the page.
    private static function printImage(string $uri, array $l): string
    {
        if ($l['kind']==='art' && $l['shape']==='rectangle' && $l['fit']==='cover'
            && $l['x']===0 && $l['y']===0) return $uri;
        $src = imagecreatefromstring(self::bytes($uri));
        $w=$l['w']; $h=$l['h'];
        $ratio = $l['fit']==='cover' ? max($w/imagesx($src),$h/imagesy($src)) : min($w/imagesx($src),$h/imagesy($src));
        $iw=(int)round(imagesx($src)*$ratio); $ih=(int)round(imagesy($src)*$ratio);
        $dst=imagecreatetruecolor($w,$h);
        imagealphablending($dst,false);
        imagesavealpha($dst,true);
        $clear=imagecolorallocatealpha($dst,0,0,0,127);
        imagefill($dst,0,0,$clear);
        imagecopyresampled($dst,$src,(int)(($w-$iw)/2),(int)(($h-$ih)/2),0,0,$iw,$ih,imagesx($src),imagesy($src));
        if (in_array($l['shape'],['arch','circle'])) {
            for ($i=0;$i<$h;$i++) {
                $v=2*($i+.5)/$h-1;
                if ($l['shape']==='arch' && $v>0) break;
                $inset=(int)round($w*(1-sqrt(1-$v*$v))/2);
                if ($inset>0) {
                    imageline($dst,0,$i,$inset-1,$i,$clear);
                    imageline($dst,$w-$inset,$i,$w-1,$i,$clear);
                }
            }
        }
        ob_start();
        imagepng($dst);
        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}

