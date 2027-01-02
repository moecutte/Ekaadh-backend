@once
<style>
.event-design-thumb{position:relative;width:100%;height:100%;overflow:hidden;display:flex;align-items:center;justify-content:center;pointer-events:none;user-select:none}
.event-design-thumb>article[data-studio]{flex:none;max-width:none!important}
.event-design-thumb img{max-width:none}
</style>
@endonce
<div class="event-design-thumb" aria-hidden="true">{!! $markup !!}</div>
