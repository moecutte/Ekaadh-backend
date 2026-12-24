@php
    $coverContext = $coverContext ?? 'details';
    if ($coverContext === 'card' && $event->card_image) {
        $resolvedDesktopCover = $event->card_image;
        $resolvedMobileCover = $event->card_image;
    } else {
        $resolvedDesktopCover = $event->cover_image;
        $resolvedMobileCover = $event->cover_image_mobile ?: $resolvedDesktopCover;
    }
    $alt = $alt ?? $event->title;
    $imgClass = $imgClass ?? 'w-full h-full object-cover';
    $pictureClass = $pictureClass ?? 'contents';
    $fetchpriority = $fetchpriority ?? null;
    $lazy = $lazy ?? true;
@endphp
@if($resolvedDesktopCover || $resolvedMobileCover)
    <picture class="{{ $pictureClass }}">
        @if($resolvedMobileCover)
            <source media="(max-width: 639px)" srcset="{{ $resolvedMobileCover }}">
        @endif
        <img
            src="{{ $resolvedDesktopCover ?: $resolvedMobileCover }}"
            alt="{{ $alt }}"
            class="{{ $imgClass }}"
            @if($fetchpriority) fetchpriority="{{ $fetchpriority }}" @endif
            @if($lazy) loading="lazy" decoding="async" @else decoding="async" @endif
        >
    </picture>
@endif
