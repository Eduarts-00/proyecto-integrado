@props(['folio'])
@php
    // Code 39. Cada patrón tiene nueve elementos, empezando con una barra.
    $patterns = [
        '0' => 0x034, '1' => 0x121, '2' => 0x061, '3' => 0x160, '4' => 0x031,
        '5' => 0x130, '6' => 0x070, '7' => 0x025, '8' => 0x124, '9' => 0x064,
        'F' => 0x058, 'N' => 0x013, 'P' => 0x052, '-' => 0x085, '*' => 0x094,
    ];
    $bars = [];
    $x = 12;
    foreach (str_split('*' . $folio . '*') as $character) {
        for ($element = 0; $element < 9; $element++) {
            $wide = ($patterns[$character] >> (8 - $element)) & 1;
            $width = $wide ? 3 : 1;
            if ($element % 2 === 0) {
                $bars[] = [$x, $width];
            }
            $x += $width;
        }
        $x++;
    }
@endphp
<svg viewBox="0 0 {{ $x + 11 }} 46" xmlns="http://www.w3.org/2000/svg" role="img"
     aria-label="Código de barras {{ $folio }}" shape-rendering="crispEdges">
    <rect width="100%" height="100%" fill="white"/>
    @foreach($bars as [$left, $width])
        <rect x="{{ $left }}" y="0" width="{{ $width }}" height="46" fill="black"/>
    @endforeach
</svg>
