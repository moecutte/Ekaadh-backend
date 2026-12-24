<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="velvet-revision" content="{{ $velvet['revision'] ?? '' }}">
<style>html,body{margin:0;padding:0;background:transparent}</style>
</head>
<body>
@include('invitations.partials.velvet')
<script>
const resize = () => {
    const height = Math.ceil(document.body.getBoundingClientRect().height);
    if (parent !== window) parent.postMessage({type:'ekaadh-invite-preview-height',height},'*');
    window.EkaadhPreview?.postMessage(String(height));
};
new ResizeObserver(resize).observe(document.body);
</script>
</body>
</html>
