@php
  $narracionActual = $narracion ?? null;
  $serieActual = old('serie_id', $narracionActual?->serie_id);
  $afterActual = old('after_id', $narracionActual?->after_id);
@endphp
<label for="serie_id" class="block font-sans text-xs tracking-wider uppercase text-stone-600 mb-3">
  Serie
</label>
<select id="serie_id" name="serie_id"
        class="w-full px-4 py-3 border border-stone-300 rounded-lg focus:ring-2 focus:ring-stone-500 focus:border-stone-500 font-sans">
  <option value="">— Ninguna (narración suelta) —</option>
  @foreach($series as $s)
    <option value="{{ $s->id }}" data-ordenada="{{ $s->ordenada ? 1 : 0 }}" {{ (string) $serieActual === (string) $s->id ? 'selected' : '' }}>
      {{ $s->titulo }} · {{ $s->ordenada ? 'con orden' : 'sin orden' }}
    </option>
  @endforeach
</select>
<div class="mt-3 flex flex-wrap items-center gap-4 font-sans text-sm text-stone-700">
  <input type="text" name="serie_nueva" value="{{ old('serie_nueva') }}" placeholder="…o crea una serie nueva"
         class="flex-1 min-w-[12rem] px-4 py-2 border border-stone-300 rounded-lg focus:ring-2 focus:ring-stone-500 font-sans">
  <label class="flex items-center gap-2 cursor-pointer">
    <input type="checkbox" name="serie_nueva_ordenada" value="1" {{ old('serie_nueva_ordenada', old('serie_nueva') ? null : 1) ? 'checked' : '' }}>
    La serie nueva tiene orden de capítulos
  </label>
</div>
@error('serie_id')
  <p class="mt-2 text-sm text-red-600 font-sans">{{ $message }}</p>
@enderror

<div id="bloque-after" class="mt-5">
  <label for="after_id" class="block font-sans text-xs tracking-wider uppercase text-stone-600 mb-3">
    Va después de (solo en series con orden)
  </label>
  <select id="after_id" name="after_id"
          class="w-full px-4 py-3 border border-stone-300 rounded-lg focus:ring-2 focus:ring-stone-500 focus:border-stone-500 font-sans">
    <option value="">— Ninguna (capítulo 1 o serie sin orden) —</option>
    @foreach($candidatas as $c)
      <option value="{{ $c->id }}" data-serie="{{ $c->serie_id }}" {{ (string) $afterActual === (string) $c->id ? 'selected' : '' }}>{{ $c->titulo }}</option>
    @endforeach
  </select>
  <p class="mt-2 text-sm text-stone-500 font-sans">
    En una serie con orden, esta narración será el capítulo siguiente del que elijas. En una serie sin orden los capítulos van por fecha de publicación.
  </p>
  @error('after_id')
    <p class="mt-2 text-sm text-red-600 font-sans">{{ $message }}</p>
  @enderror
</div>

<script>
  (function () {
    var serie = document.getElementById('serie_id');
    var after = document.getElementById('after_id');
    var bloque = document.getElementById('bloque-after');
    function ajustar() {
      var opt = serie.options[serie.selectedIndex];
      var sinOrden = serie.value !== '' && opt.dataset.ordenada === '0';
      bloque.style.display = sinOrden ? 'none' : '';
      if (sinOrden) { after.value = ''; }
      Array.prototype.forEach.call(after.options, function (o) {
        if (!o.value) { return; }
        o.hidden = serie.value !== '' && o.dataset.serie !== serie.value;
      });
    }
    serie.addEventListener('change', ajustar);
    ajustar();
  })();
</script>
