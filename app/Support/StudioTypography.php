<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

/** Typefaces, date formats and the one-time restyle of private studio designs. */
final class StudioTypography
{
    // name => [file prefix, regular, bold, italic, generic family, optical scale]
    public const FACES = [
        'Great Vibes' => ['great-vibes', '400-normal', null, null, 'cursive', 1.45],
        'Pinyon Script' => ['pinyon-script', '400-normal', null, null, 'cursive', 1.4],
        'Allura' => ['allura', '400-normal', null, null, 'cursive', 1.5],
        'Parisienne' => ['parisienne', '400-normal', null, null, 'cursive', 1.35],
        'Alex Brush' => ['alex-brush', '400-normal', null, null, 'cursive', 1.45],
        'Dancing Script' => ['dancing-script', '600-normal', '700-normal', null, 'cursive', 1.2],
        'Cormorant Garamond' => ['cormorant-garamond', '500-normal', '700-normal', '600-italic', 'serif', 1.25],
        'Playfair Display' => ['playfair-display', '400-normal', '700-normal', '400-italic', 'serif', 1.0],
        'DM Serif Display' => ['dm-serif-display', '400-normal', null, '400-italic', 'serif', 1.1],
        'Cinzel' => ['cinzel', '500-normal', '700-normal', null, 'serif', 0.9],
        'Marcellus' => ['marcellus', '400-normal', null, null, 'serif', 1.0],
        'Lora' => ['lora', '400-normal', '600-normal', '400-italic', 'serif', 1.0],
        'Montserrat' => ['montserrat', '400-normal', '600-normal', '400-italic', 'sans-serif', 0.95],
        'Josefin Sans' => ['josefin-sans', '500-normal', '700-normal', '500-italic', 'sans-serif', 1.08],
        'Poppins' => ['poppins', '400-normal', '600-normal', '400-italic', 'sans-serif', 0.95],
        'Raleway' => ['raleway', '500-normal', '700-normal', '500-italic', 'sans-serif', 1.0],
        'Quicksand' => ['quicksand', '500-normal', '700-normal', null, 'sans-serif', 1.0],
    ];

    public const DATE_FORMATS = [
        'long' => ['j F Y', false],
        'classic' => ['l, j F Y', false],
        'caps' => ['j F Y', true],
        'dotted' => ['d · m · Y', false],
        'short' => ['D, j M Y', true],
    ];

    // Each role: [font, style, tracking in 1/100 em, uppercase]
    private const THEMES = [
        'royal' => ['classic',
            'heading' => ['Cinzel', 'bold', 18, true], 'display' => ['Great Vibes', 'regular', 0, false],
            'date' => ['Cormorant Garamond', 'bold', 2, false], 'time' => ['Cormorant Garamond', 'bold', 12, true],
            'body' => ['Cormorant Garamond', 'regular', 2, false], 'guest' => ['Cormorant Garamond', 'italic', 0, false]],
        'romantic' => ['long',
            'heading' => ['Montserrat', 'bold', 22, true], 'display' => ['Parisienne', 'regular', 0, false],
            'date' => ['Playfair Display', 'regular', 2, false], 'time' => ['Montserrat', 'bold', 14, true],
            'body' => ['Cormorant Garamond', 'bold', 2, false], 'guest' => ['Playfair Display', 'italic', 0, false]],
        'regal' => ['caps',
            'heading' => ['Cinzel', 'bold', 20, true], 'display' => ['Great Vibes', 'regular', 0, false],
            'date' => ['Cinzel', 'bold', 10, true], 'time' => ['Cormorant Garamond', 'bold', 10, true],
            'body' => ['Cormorant Garamond', 'regular', 3, false], 'guest' => ['Cormorant Garamond', 'italic', 0, false]],
        'garden' => ['classic',
            'heading' => ['Josefin Sans', 'bold', 22, true], 'display' => ['Allura', 'regular', 0, false],
            'date' => ['Cormorant Garamond', 'bold', 2, false], 'time' => ['Josefin Sans', 'bold', 14, true],
            'body' => ['Cormorant Garamond', 'regular', 2, false], 'guest' => ['Cormorant Garamond', 'italic', 0, false]],
        'editorial' => ['dotted',
            'heading' => ['Montserrat', 'bold', 22, true], 'display' => ['Playfair Display', 'italic', 0, false],
            'date' => ['Playfair Display', 'bold', 8, false], 'time' => ['Montserrat', 'bold', 16, true],
            'body' => ['Montserrat', 'regular', 4, false], 'guest' => ['Playfair Display', 'italic', 0, false]],
        'heirloom' => ['long',
            'heading' => ['Cinzel', 'bold', 18, true], 'display' => ['Alex Brush', 'regular', 0, false],
            'date' => ['Marcellus', 'regular', 6, false], 'time' => ['Cormorant Garamond', 'bold', 12, true],
            'body' => ['Cormorant Garamond', 'bold', 2, false], 'guest' => ['Cormorant Garamond', 'italic', 0, false]],
        'scholar' => ['caps',
            'heading' => ['Cinzel', 'bold', 18, true], 'display' => ['DM Serif Display', 'regular', 0, false],
            'date' => ['Cinzel', 'bold', 10, true], 'time' => ['Lora', 'regular', 10, true],
            'body' => ['Lora', 'regular', 2, false], 'guest' => ['Lora', 'italic', 0, false]],
        'gala' => ['classic',
            'heading' => ['Josefin Sans', 'bold', 24, true], 'display' => ['Playfair Display', 'italic', 0, false],
            'date' => ['Cormorant Garamond', 'bold', 3, false], 'time' => ['Josefin Sans', 'bold', 16, true],
            'body' => ['Cormorant Garamond', 'regular', 3, false], 'guest' => ['Playfair Display', 'italic', 0, false]],
        'festive' => ['long',
            'heading' => ['Poppins', 'bold', 16, true], 'display' => ['Dancing Script', 'bold', 0, false],
            'date' => ['Poppins', 'bold', 4, false], 'time' => ['Poppins', 'bold', 10, true],
            'body' => ['Poppins', 'regular', 2, false], 'guest' => ['Dancing Script', 'regular', 0, false]],
        'modern' => ['short',
            'heading' => ['Montserrat', 'bold', 20, true], 'display' => ['Montserrat', 'bold', 0, false],
            'date' => ['Montserrat', 'bold', 10, true], 'time' => ['Montserrat', 'bold', 14, true],
            'body' => ['Montserrat', 'regular', 3, false], 'guest' => ['Montserrat', 'bold', 2, false]],
        'contemporary' => ['dotted',
            'heading' => ['Raleway', 'bold', 24, true], 'display' => ['DM Serif Display', 'italic', 0, false],
            'date' => ['Raleway', 'bold', 14, true], 'time' => ['Raleway', 'bold', 16, true],
            'body' => ['Raleway', 'regular', 4, false], 'guest' => ['Cormorant Garamond', 'italic', 0, false]],
        'gentle' => ['long',
            'heading' => ['Quicksand', 'bold', 18, true], 'display' => ['Dancing Script', 'bold', 0, false],
            'date' => ['Quicksand', 'bold', 4, false], 'time' => ['Quicksand', 'bold', 10, true],
            'body' => ['Quicksand', 'regular', 2, false], 'guest' => ['Lora', 'italic', 0, false]],
    ];

    private const STARTERS = [
        0 => 'royal', 1 => 'romantic', 2 => 'regal', 3 => 'garden', 4 => 'editorial', 5 => 'heirloom',
        6 => 'scholar', 7 => 'garden', 8 => 'scholar', 9 => 'modern', 10 => 'festive', 11 => 'festive',
        12 => 'gala', 13 => 'festive', 14 => 'modern', 15 => 'modern', 16 => 'contemporary', 17 => 'contemporary',
        18 => 'modern', 19 => 'regal', 20 => 'gentle', 21 => 'gentle', 22 => 'gentle', 23 => 'heirloom',
        24 => 'romantic', 25 => 'editorial',
    ];

    // Target sizes on a 1080px-wide canvas, before optical scaling.
    private const SIZES = ['heading' => 32, 'date' => 44, 'time' => 35, 'body' => 40, 'guest' => 48];

    public static function fonts(): array
    {
        return ['Serif', 'Sans', 'Mono', ...array_keys(self::FACES)];
    }

    public static function face(string $font, string $style): ?string
    {
        if (! isset(self::FACES[$font])) {
            return null;
        }
        [$prefix, $regular, $bold, $italic] = self::FACES[$font];

        return $prefix.'-'.(match ($style) {
            'bold' => $bold, 'italic' => $italic, default => $regular,
        } ?? $regular);
    }

    public static function path(string $face): string
    {
        return public_path("fonts/studio/$face.ttf");
    }

    public static function isScript(string $font): bool
    {
        return (self::FACES[$font][4] ?? '') === 'cursive';
    }

    /** @return array{float,float} ascent and descent as fractions of the em */
    public static function metrics(string $face): array
    {
        static $cache = [];
        if (isset($cache[$face])) {
            return $cache[$face];
        }
        $data = (string) file_get_contents(self::path($face));
        $tables = [];
        $count = unpack('n', $data, 4)[1];
        for ($i = 0; $i < $count; $i++) {
            $tables[substr($data, 12 + $i * 16, 4)] = unpack('N', $data, 20 + $i * 16)[1];
        }
        $em = unpack('n', $data, $tables['head'] + 18)[1];
        $signed = fn ($o) => (($v = unpack('n', $data, $o)[1]) > 32767 ? $v - 65536 : $v) / $em;

        return $cache[$face] = [$signed($tables['hhea'] + 4), -$signed($tables['hhea'] + 6)];
    }

    public static function css(array $faces): string
    {
        $css = '';
        foreach (array_unique($faces) as $face) {
            $css .= "@font-face{font-family:'ek-$face';src:url('".e(asset("fonts/studio/$face.ttf"))."') format('truetype');font-display:block}";
        }

        return $css === '' ? '' : "<style>$css</style>";
    }

    public static function formatDate(DateTimeInterface|string|null $date, ?string $format, ?string $locale = null): string
    {
        if (! $date) {
            return '';
        }
        try {
            $day = Carbon::parse($date);
        } catch (Throwable) {
            return '';
        }
        [$pattern, $upper] = self::DATE_FORMATS[$format] ?? self::DATE_FORMATS['long'];
        $names = self::calendar($locale);
        $m = $day->month - 1;
        $w = $day->dayOfWeek;
        $text = strtr($pattern, [
            'j' => $day->format('j'), 'd' => $day->format('d'), 'm' => $day->format('m'), 'Y' => $day->format('Y'),
            'F' => $names['F'][$m], 'M' => $names['M'][$m], 'l' => $names['l'][$w], 'D' => $names['D'][$w],
        ]);

        return $upper ? mb_strtoupper($text) : $text;
    }

    // Carbon's Somali calendar omits March, which shifts every later month.
    public static function calendar(?string $locale = null): array
    {
        if (($locale ?? app()->getLocale()) === 'so') {
            return [
                'F' => ['Janaayo', 'Febraayo', 'Maarso', 'Abriil', 'Maajo', 'Juun', 'Luuliyo', 'Agoosto', 'Sebteembar', 'Oktoobar', 'Nofeembar', 'Diseembar'],
                'M' => ['Jan', 'Feb', 'Mar', 'Abr', 'Maj', 'Jun', 'Lul', 'Ago', 'Seb', 'Okt', 'Nof', 'Dis'],
                'l' => ['Axad', 'Isniin', 'Talaado', 'Arbaco', 'Khamiis', 'Jimce', 'Sabti'],
                'D' => ['Axd', 'Isn', 'Tal', 'Arb', 'Kha', 'Jim', 'Sab'],
            ];
        }

        return [
            'F' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'M' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'l' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'D' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
        ];
    }

    public static function formatTime(mixed $time): string
    {
        return InvitationDateFields::formatTime($time);
    }

    public static function defaultFormat(array $doc): string
    {
        return self::THEMES[self::theme($doc)][0];
    }

    private static function theme(array $doc): string
    {
        if (isset($doc['starter'], self::STARTERS[$doc['starter']])) {
            return self::STARTERS[$doc['starter']];
        }
        $layers = collect($doc['pages'] ?? [])->flatten(1);
        if ($layers->contains('kind', 'couple')) {
            return 'royal';
        }

        return ($layers->firstWhere('kind', 'title')['font'] ?? '') === 'Sans' ? 'contemporary' : 'gala';
    }

    /** Data the designer needs to mirror the server renderer. */
    public static function client(): array
    {
        $faces = [];
        foreach (self::FACES as $name => $face) {
            foreach (['regular', 'bold', 'italic'] as $style) {
                $faces[$name][$style] = self::face($name, $style);
            }
            $faces[$name]['generic'] = $face[4];
        }
        $dates = [];
        foreach (array_keys(self::DATE_FORMATS) as $key) {
            $dates[$key] = ['en' => self::formatDate('2027-07-18', $key, 'en'), 'so' => self::formatDate('2027-07-18', $key, 'so')];
        }

        return ['faces' => $faces, 'scale' => array_map(fn ($f) => $f[5], self::FACES), 'dates' => $dates, 'themes' => self::THEMES, 'starters' => self::STARTERS];
    }

    public static function allFaces(): array
    {
        $out = [];
        foreach (array_keys(self::FACES) as $name) {
            foreach (['regular', 'bold', 'italic'] as $style) {
                $out[] = self::face($name, $style);
            }
        }

        return array_values(array_unique($out));
    }

    /** Restyle a private design once. Designs saved afterwards keep the admin's choices. */
    public static function upgrade(array $doc): array
    {
        if (($doc['audience'] ?? '') !== 'private_invitation' || ! empty($doc['typeset'])) {
            return $doc;
        }
        $theme = self::THEMES[self::theme($doc)];
        $doc['typeset'] = 1;
        $doc['date_format'] = $theme[0];
        foreach ($doc['pages'] ?? [] as $page => $layers) {
            $doc['pages'][$page] = self::upgradePage($layers, $theme, $doc['width'] / 1080);
        }

        return $doc;
    }

    private static function upgradePage(array $layers, array $theme, float $k): array
    {
        $find = fn (string $kind) => collect($layers)->search(fn ($l) => $l['kind'] === $kind && ! $l['hidden']);
        $d = $find('date');
        $v = $find('venue');
        $g = $find('guest');

        $primary = collect($layers)->filter(fn ($l) => in_array($l['kind'], ['couple', 'title', 'field'], true) && ! $l['hidden'])->sortByDesc('size')->keys()->first();
        $headed = false;
        foreach ($layers as $i => &$l) {
            $role = match (true) {
                $i === $primary => 'display',
                $l['kind'] === 'text' && ! $headed && ($primary === null || $l['y'] < $layers[$primary]['y']) => 'heading',
                $l['kind'] === 'date' => 'date',
                $l['kind'] === 'guest' => 'guest',
                in_array($l['kind'], ['art', 'photo', 'shape', 'qr', 'cover', 'code'], true) => null,
                default => 'body',
            };
            if (! $role || ! in_array($l['font'], ['Serif', 'Sans'], true)) {
                continue;
            }
            $headed = $headed || $role === 'heading';
            $base = $role === 'display' ? $l['size'] : min($l['size'] * 1.15, self::SIZES[$role] * $k);
            self::style($l, $theme[$role], $base);
            // The Blush Petal starter placed these off-centre.
            if ($l['align'] === 'center' && abs($k - 1) < .01 && (($l['x'] === 270 && $l['w'] === 659) || ($l['x'] === 302 && $l['w'] === 616))) {
                $l['x'] = intdiv(1080 - $l['w'], 2);
            }
        }
        unset($l);

        if ($d === false || collect($layers)->contains('kind', 'time') || count($layers) >= 40) {
            return $layers;
        }
        $date = $layers[$d];
        $time = ['id' => self::derivedId($date['id']), 'kind' => 'time'] + $date;
        self::style($time, $theme['time'], self::SIZES['time'] * $k);

        $stacked = $v !== false && $g !== false
            && $layers[$v]['y'] >= $date['y'] + $date['h'] - 2
            && $layers[$g]['y'] >= $layers[$v]['y'] + $layers[$v]['h'] - 2;
        if ($stacked) {
            $top = $date['y'];
            $span = $layers[$g]['y'] + $layers[$g]['h'] - $top;
            $rows = [[&$layers[$d], .27], [&$time, .19], [&$layers[$v], .25], [&$layers[$g], .29]];
            $at = 0;
            foreach ($rows as &$row) {
                $row[0]['y'] = (int) round($top + $span * $at);
                $row[0]['h'] = max(10, (int) floor($span * $row[1]));
                $at += $row[1];
            }
            unset($row, $rows);
        } else {
            $split = (int) round($date['h'] * .58);
            $layers[$d]['h'] = max(10, $split);
            $time['y'] = $date['y'] + $split;
            $time['h'] = max(10, $date['h'] - $split);
        }
        array_splice($layers, $d + 1, 0, [$time]);

        return $layers;
    }

    private static function style(array &$l, array $spec, float $base): void
    {
        [$l['font'], $l['style'], $l['tracking'], $l['caps']] = $spec;
        $l['size'] = (int) max(12, min(240, round($base * self::FACES[$l['font']][5])));
        $l['min'] = min($l['min'], $l['size']);
    }

    private static function derivedId(string $id): string
    {
        $h = md5('time'.$id);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-8'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
