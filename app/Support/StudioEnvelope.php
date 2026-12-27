<?php

namespace App\Support;

final class StudioEnvelope
{
    // Stable starter IDs match public/studio-starters.js. The name lookup is for pre-ID orders.
    // Each entry sets the seal, flap hinge, letter path, turn, scale and opening duration.
    private const THEMES = [
        'Velvet Vine' => ['❦', 0, 95, -4, .94, 1520],
        'Blush Petal' => ['✿', -68, 80, 8, .86, 1710],
        'Sapphire Arch' => ['♢', 90, 0, -12, .84, 1550],
        'Pearl & Olive' => ['❧', 56, 76, -9, .90, 1780],
        'Copper Dusk' => ['☼', -85, -36, 4, .92, 1660],
        'Ivory Lace' => ['✥', 0, 0, 0, .59, 1840],
        'Midnight Scholar' => ['✦', 0, 149, 0, .93, 1320],
        'Laurel Hall' => ['❈', 104, 61, 13, .83, 1680],
        'The Graduate' => ['★', -118, 42, -6, .87, 1400],
        'Bright Future' => ['☀', 0, -90, 0, .78, 1630],
        'Confetti Club' => ['✹', 82, 109, 17, .68, 1300],
        'Candy Sky' => ['♡', -40, 156, 11, .76, 1760],
        'After Dark' => ['✧', 0, 30, -17, .67, 1850],
        'Ocean Pop' => ['◉', -122, 78, -12, .72, 1450],
        'Cobalt Summit' => ['△', 129, 0, 0, 1, 1260],
        'Signal' => ['≋', -130, 0, 0, .96, 1380],
        'Horizon' => ['◒', 0, 70, 0, 1.14, 1620],
        'Slate & Brass' => ['◆', 90, -96, -2, .97, 1460],
        'Meridian' => ['◈', -64, 0, 0, 1.12, 1510],
        'Annual Gala' => ['✵', 0, 10, 16, .71, 1910],
        'Little Moon' => ['☾', 63, 132, -12, .81, 2010],
        'Soft Blossom' => ['❀', -49, 110, 4, .69, 1930],
        'Tiny Stars' => ['✩', 30, -40, -14, .72, 1810],
        'Lantern Night' => ['✴', 0, 178, 6, .75, 1880],
        'Orchid Table' => ['✾', 96, 109, 10, .92, 1870],
        'Tidal Blue' => ['≈', -145, 48, 7, .93, 1580],
    ];

    public static function theme(array $doc): array
    {
        if (($doc['audience'] ?? '') === 'public_event') {
            return [
                'index'=>26, 'seal'=>'✦', 'x'=>0, 'y'=>122, 'turn'=>-7, 'scale'=>.74, 'ms'=>1740,
                'paper'=>'#151646', 'accent'=>'#74eed5', 'ink'=>'#ffffff', 'sealInk'=>'#12163d',
                'name'=>$doc['name'],
            ];
        }
        $keys = array_keys(self::THEMES);
        $index = $doc['starter'] ?? array_search($doc['name'], $keys, true);
        if ($index === false || !isset($keys[$index])) {
            $index = abs(crc32($doc['name'])) % count($keys);
        }
        [$seal,$x,$y,$turn,$scale,$ms] = self::THEMES[$keys[$index]];
        $layers = collect($doc['pages']['plain'] ?? $doc['pages']['photo'] ?? $doc['pages']['plainTicket'] ?? []);
        $file = public_path("atelier/$index.jpg");
        $liner = isset($doc['starter']) && is_file($file)
            ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($file)) : null;
        $paper = $doc['paper'];
        $accent = $layers->firstWhere('kind','text')['color'] ?? '#d8b46a';
        $ink = self::contrast($paper);
        return compact('liner','index','seal','x','y','turn','scale','ms','paper','accent','ink') + [
            'sealInk'=>self::contrast($accent), 'name'=>$doc['name'],
        ];
    }

    private static function contrast(string $color): string
    {
        [$r,$g,$b] = sscanf($color,'#%02x%02x%02x');
        return ($r*299+$g*587+$b*114)>146000 ? '#14203a' : '#ffffff';
    }
}



