<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
*{box-sizing:border-box}
body{margin:0;padding:16px 0;font-family:sans-serif}
button{border:0;background:transparent;color:inherit}
.inv-env-replay{text-align:center}
</style>
</head>
<body>
@include('invitations.partials.invite-look', ['embedded'=>true,'showQr'=>true,'envelopeGuest'=>$ticket->holder_name])
<script>
new ResizeObserver(() => window.EkaadhPreview?.postMessage(String(Math.ceil(document.body.getBoundingClientRect().height)))).observe(document.body);
</script>
</body>
</html>
