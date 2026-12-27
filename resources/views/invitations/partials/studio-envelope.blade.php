<svg viewBox="0 0 420 204" preserveAspectRatio="none" width="100%" height="100%" aria-hidden="true" fill="none" stroke="var(--env-accent)">
    <path d="M0 0 210 88 420 0M0 204 173 75M420 204 247 75" opacity=".65"/>
    <path d="M7 0V196H413V0" opacity=".45"/>
    @foreach(['','translate(420 0) scale(-1 1)'] as $mirror)
    <g transform="{{ $mirror }}">
        @php($n = $theme['index'])
        @if($n===26)
            @for($i=0;$i<11;$i++)
                <path d="M0 {{76+$i*8}}Q{{64+$i*2}} {{100+$i*6}} {{32+$i*8}} 204" opacity="{{.28+$i*.05}}" />
            @endfor
            <circle cx="36" cy="80" r="22" opacity=".5"/>
        @elseif(in_array($n,[0,1,3,5,7,21,24]))
            <path d="M18 38Q88 87 18 184Q55 147 126 185" stroke-width="1.6"/>
            @for($i=0;$i<7;$i++)
                <g transform="translate({{26+16*$i}},{{173-13*sin($i*.6)}}) rotate({{32+$i*6}})">
                @for($j=0;$j<($n%3+1);$j++)
                    <ellipse transform="rotate({{$j*60}})" rx="{{3+$n%3}}" ry="{{7+$n%5}}" opacity=".8" fill="var(--env-accent)" fill-opacity=".23"/>
                @endfor
                </g>
            @endfor
        @elseif(in_array($n,[6,8,9]))
            <path transform="translate(12 145) scale(.68) rotate(-14 41 20)" d="M0 16 41 0 82 16 41 32ZM15 22V39Q41 55 67 39V22M78 18V45" fill="var(--env-accent)" fill-opacity=".26" stroke-width="2"/>
            <path d="M12 186H136M29 191H96"/>
        @elseif(in_array($n,[2,14,17,18,19]))
            @for($i=0;$i<9;$i++)
                <path d="M0 {{60+$i*12}} Q{{$n*4}} {{164-$i*7}} {{120+$i*10}} 204" opacity=".65"/>
            @endfor
        @elseif(in_array($n,[10,11,12,13,20,22,23]))
            @for($i=1;$i<17;$i++)
                <path transform="translate({{13+($i*47+$n*7)%86}} {{70+($i*29+$n*5)%119}}) rotate({{$i*$n}}) scale({{.4+($i*$n%8)/10}})" d="M0 -9Q1 -1 7 0Q1 1 0 9Q-1 1 -7 0Q-1 -1 0 -9" fill="var(--env-accent)" opacity=".7"/>
            @endfor
        @else
            @for($i=0;$i<10;$i++)
                <path d="M0 {{79+$i*9}}C{{$n*3}} {{$i*11}} 25 {{206-$i*6}} {{150+$i*5}} 204" opacity=".6"/>
            @endfor
        @endif
        <text x="36" y="92" font-size="27" fill="var(--env-accent)" stroke="none">{{ $theme['seal'] }}</text>
    </g>
    @endforeach
</svg>

