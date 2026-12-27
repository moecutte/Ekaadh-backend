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

    private static function text($image, array $l, int $x, int $y, int $color, string $value): bool
    {
        if (trim($value) === '') {
            return true;
        }
        $best = self::fit($l, $value);
        if (!$best) return false;
        [$lines,$widths,$size,$font] = $best;
        $top = $y + ($l['h'] - count($lines) * $size * 1.2) / 2;
        foreach ($lines as $i => $line) {
            $dx = ($l['w'] - $widths[$i]) * match ($l['align']) {
                'left' => 0,'right' => 1,default => .5
            };
            imagettftext($image, $size * .75, 0, (int) ($x + $dx), (int) ($top + $size * (.95 + 1.2 * $i)), $color, $font, $line);
        }

        return $size >= $l['min'];
    }

    private static function fit(array $l, string $value): ?array
    {
        $family = $l['font'] === 'Mono' ? 'SansMono' : $l['font'];
        $suffix = match ($l['style']) {
            'bold' => '-Bold','italic' => $family === 'Serif' ? '-Italic' : '-Oblique',default => ''
        };
        $font = base_path("vendor/dompdf/dompdf/lib/fonts/DejaVu$family$suffix.ttf");
        $value = mb_substr(trim($value), 0, 512);
        $measure = static function ($line, $pt) use ($font) {
            $box = imagettfbbox($pt, 0, $font, $line);

            return $box[2] - $box[0];
        };
        $lo = 8;
        $hi = $l['size'];
        $best = null;
        while ($lo <= $hi) {
            $size = intdiv($lo + $hi, 2);
            $pt = $size * .75;
            $lines = [];
            $line = '';
            foreach (preg_split('/\s+/u', $value) as $word) {
                $next = trim("$line $word");
                if ($l['wrap'] && $line !== '' && $measure($next, $pt) > $l['w']) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $next;
                }
            }
            $lines[] = $line;
            $widths = array_map(fn ($t) => $measure($t, $pt), $lines);
            if (max($widths) <= $l['w'] && count($lines) * $size * 1.2 <= $l['h']) {
                $best = [$lines, $widths, $size, $font];
                $lo = $size + 1;
            } else {
                $hi = $size - 1;
            }
        }
        return $best;
    }

    public static function values($event, $ticket, string $guest): array
    {
        return [
            'couple' => implode(' & ', array_filter([$event->couple_name_1, $event->couple_name_2])),
            'guest' => $guest, 'title' => $event->title, 'venue' => $event->venue,
            'date' => trim(($event->event_date?->translatedFormat('d M Y') ?? '').'  '.($event->event_time ? date('g:i A', strtotime($event->event_time)) : '')),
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
        $html = self::html($layout, $values, $photo, $qr, $ticket, $cover, false, true);

        return Pdf::loadHTML('<html><head><meta charset="utf-8"><style>@page{margin:0}body{margin:0}</style></head><body>'.$html.'</body></html>')
            ->setPaper([0, 0, 420, $height]);
    }

    // One document model. Browser coordinates are fluid, print coordinates use points.
    public static function html(array $layout, array $values, ?string $photo, ?string $qr, bool $ticket,
        ?string $cover, bool $slot = false, bool $print = false): string
    {
        $doc = $layout['studio'];
        $public = $doc['audience'] === 'public_event';
        $page = $layout['variant'].($ticket || $public ? 'Ticket' : '');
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
                if (!is_scalar($value) || trim((string)$value)==='') continue;
                $fit = self::fit($l, (string)$value);
                [$lines,,$size] = $fit ?? [[(string)$value],[],8];
                $family = match ($l['font']) {
                    'Mono'=>$print?'DejaVu Sans Mono':'monospace',
                    'Sans'=>$print?'DejaVu Sans':'Arial,sans-serif',
                    default=>$print?'DejaVu Serif':'Georgia,serif',
                };
                $align = e($l['align']);
                $sizeUnit = $print ? ($size*$scale).'pt' : ($size*100/$width).'cqw';
                $y += max(0,($h-count($lines)*$size*1.2)/2);
                $h = count($lines)*$size*1.2;
                $style .= "font-family:$family;font-size:$sizeUnit;line-height:1.2;text-align:$align;color:$color;white-space:nowrap;";
                if ($l['style']==='bold') $style .= 'font-weight:bold;';
                if ($l['style']==='italic') $style .= 'font-style:italic;';
                if ($print) {
                    // Position each fitted line explicitly. Dompdf applies extra leading to br.
                    $style .= 'overflow:visible;line-height:'.($size*$scale).'pt;';
                    foreach ($lines as $i => $line) {
                        $top = $unit($y + $size*(1.2*$i - .05), $height);
                        $left = $unit($x, $width);
                        $span = $unit($w, $width);
                        $out .= '<div style="'.$style."left:$left;top:$top;width:$span;".'">'.e($line).'</div>';
                    }
                    continue;
                }
                $content = implode('<br>',array_map(fn ($line)=>e($line),$lines));
                $step++;
            }
            $style .= 'left:'.$unit($x,$width).';top:'.$unit($y,$height).';width:'.$unit($w,$width).';height:'.$unit($h,$height).';';
            if (!$print) $style .= '--arrival:'.min(500,$step*75).'ms;';
            $out .= '<'.$tag.' data-part="'.e($kind).'" style="'.$style.'"'.$attr.'>'.($tag==='img'?'':$content.'</div>');
        }

        return $out.($print ? '' : '</article>');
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

