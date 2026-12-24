<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Velvet Gold · Ekaadh</title>
<link rel="stylesheet" href="{{ asset('velvet.css') }}">
</head>
<body data-save="{{ route('admin.invitation-designs.velvet.save', $design) }}" data-token="{{ csrf_token() }}" data-draft="{{ json_encode($draft) }}">
<header>
<a href="{{ route('admin.invitation-designs.edit', $design) }}"><img width="113" src="{{ asset('images/ekaadh-logo.png') }}" alt="Ekaadh"></a>
<strong>Aroos <span>/</span> Velvet Gold</strong>
<small id="status" role="status">Draft</small>
<div class="actions">
<button id="save" class="admin">Save draft</button>
<button id="activate" class="admin">Use for new checkouts</button>
<button id="mode" class="primary">Customer preview →</button>
</div>
</header>
<main>
<aside class="admin">
<h2>Layouts</h2>
<button data-view="photo"><b>With photo</b><small>Portrait and names</small></button>
<button data-view="plain"><b>Without photo</b><small>Names only</small></button>
<hr>
<h2>Layers</h2>
<nav>
<button data-layer="photo">◫　Couple photo</button>
<button data-layer="names">T　 Couple names</button>
<button data-layer="heading">T　 Heading</button>
<button data-layer="detail">◷　 Event details</button>
<button data-layer="guest">♙　Guest name</button>
<button data-layer="paper">◇　Background</button>
</nav>
<hr>
<p>Each layout has its own settings. Customer details stay the same when the photo changes.</p>
</aside>
<section class="stage">
<div class="switch admin"><button data-view="photo">With photo</button><button data-view="plain">Without photo</button></div>
<div id="state" class="customer"></div>
<div class="paper">
<article id="card" aria-label="Wedding invitation">
<svg viewBox="0 0 420 588" aria-hidden="true">
<defs>
<g id="twig" fill="currentColor">
<path d="M0 0Q38 23 84 3M0 0Q23 38 3 84" stroke="currentColor" fill="none" stroke-width="1.3"/>
<path id="leaf" d="M0 0Q-2 -11 -17 -10Q-11 0 0 0"/>
<g id="sprig">
<use href="#leaf" x="22" y="10"/><use href="#leaf" x="45" y="14"/><use href="#leaf" x="68" y="10"/>
<use href="#leaf" transform="translate(32 12) scale(-1 -1)"/><use href="#leaf" transform="translate(55 12) scale(-1 -1)"/>
<use href="#leaf" transform="translate(80 5) rotate(130)"/>
<circle cx="52" cy="5" r="2.2"/><circle cx="24" cy="19" r="2.3"/>
</g>
<use href="#sprig" transform="matrix(0 1 1 0 0 0)"/>
</g>
</defs>
<use href="#twig" transform="translate(18 18)"/>
<use href="#twig" transform="translate(402 18) scale(-1 1)"/>
<use href="#twig" transform="translate(18 570) scale(1 -1)"/>
<use href="#twig" transform="translate(402 570) scale(-1 -1)"/>
</svg>
<div id="content">
<div class="ornament plain">❦</div>
<div id="heading" data-part="heading"></div>
<div id="portrait" data-part="photo"><img id="image" src="{{ asset('images/velvet-demo.png') }}" alt="Couple portrait"></div>
<div id="names" data-part="names">
<div class="given"></div><div class="rest"></div>
<div class="amp">&amp;</div>
<div class="given"></div><div class="rest"></div>
</div>
<div data-part="detail"><div class="ornament">✤</div><div id="when"></div><div id="place"></div></div>
<div data-part="guest"><i>Marti sharaf</i><div id="recipient"></div></div>
</div>
</article>
</div>
<small>Sample guest · Hodan Cabdirisaaq Axmed Nuur</small>
</section>
<section class="panel admin">
<div class="overline" id="current"></div>
<h2 id="layer"></h2>
<div data-controls="photo">
<label>Frame shape<select data-key="frame"><option value="arch">Arch</option><option value="round">Circle</option><option value="square">Square</option></select></label>
<label>Portrait width<input data-key="width" type="range" min="28" max="47"></label>
<p>Hosts can replace, crop and remove the portrait. The frame stays locked.</p>
</div>
<div data-controls="names">
<label>Lettering<select data-key="style"><option value="italic">Classic italic</option><option value="normal">Classic regular</option></select></label>
<label>Preferred size <output id="size"></output><input data-key="size" type="range" min="30" max="76"></label>
<label>Name spacing<input data-key="spacing" type="range" min="0" max="14"></label>
<p>Text scales down to fit. Hosts can edit both names.</p>
</div>
<div data-controls="heading"><label>Invitation title<input data-key="heading" maxlength="42"></label></div>
<div data-controls="detail"><p>Bound to the event date, time and venue. Try changes in customer preview.</p></div>
<div data-controls="guest"><p>Filled from the guest list. This preview uses a fictional guest.</p></div>
<div data-controls="paper"><label><input data-key="branch" type="checkbox"> Botanical corners</label></div>
<hr>
<h3>Guest ticket</h3>
<label>QR position<select data-key="qr_position">
    <option value="below">Below guest name</option>
    <option value="above">Above guest name</option>
</select></label>
<p>The QR appears on the full ticket and PDF only. The invitation preview and shared image stay QR-free.</p>
<hr>
<h3>Layout colors</h3>
<label class="color">Paper<input data-key="background" type="color"></label>
<label class="color">Ornaments<input data-key="accent" type="color"></label>
<label class="color">Lettering<input data-key="ink" type="color"></label>
<hr>
<button id="reset">Reset this layout</button>
<p id="storageNote">Draft only. Saving leaves published invitations unchanged.</p>
</section>
<section class="panel customer">
<div class="overline">Aroos · Velvet Gold</div>
<h2>Personalize</h2>
<label for="upload">Couple photo · Optional</label>
<div class="row"><button id="choose">Upload photo</button><button id="sample">Try sample</button><button id="remove">Remove</button></div>
<input hidden id="upload" type="file" accept="image/jpeg,image/png,image/webp">
<details id="crop"><summary>Adjust crop</summary>
<label>Zoom<input id="zoom" type="range" min="100" max="220"></label>
<label>Horizontal<input id="x" type="range" min="0" max="100"></label>
<label>Vertical<input id="y" type="range" min="0" max="100"></label></details>
<p id="error" role="alert"></p>
<div id="fields">
<label>First person’s full name<input id="a" maxlength="120" value="Aamina Cabdiraxmaan Maxamed Xasan"></label>
<label>Second person’s full name<input id="b" maxlength="120" value="Cabdillaahi Maxamed Ibraahim Cali"></label>
<div class="row"><label>Date<input id="date" type="date" value="2027-07-18"></label><label>Time<input id="time" type="time" value="19:00"></label></div>
<label>Venue<input id="venue" maxlength="100" value="Sahra Hall, Hargeisa"></label>
</div>
<p>Preview only. Your photo stays on this device. Guest names are added later.</p>
</section>
</main>
<div id="warning" role="alert" hidden></div>
<script src="{{ asset('js/velvet.js') }}"></script>
</body>
</html>
