{{--
    Campos compartidos por crear y editar.
    Recibe: $residuos, $upzs y, al editar, $solicitud.
--}}
@php($solicitud ??= null)

<div class="campo">
    <label for="id_residuo">Tipo de residuo</label>
    <select id="id_residuo" name="id_residuo" required>
        <option value="">Seleccione un tipo</option>
        @foreach ($residuos as $residuo)
            <option value="{{ $residuo->id_tipo_residuo }}"
                @selected((string) old('id_residuo', $solicitud?->id_residuo) === (string) $residuo->id_tipo_residuo)>
                {{ $residuo->nombre_tipo_residuo }}
            </option>
        @endforeach
    </select>
    @error('id_residuo')
        <p class="error">{{ $message }}</p>
    @enderror
</div>

<div class="campo">
    <label for="direccion">Dirección</label>
    <input type="text" id="direccion" name="direccion" maxlength="150" required
           value="{{ old('direccion', $solicitud?->direccion) }}">
    @error('direccion')
        <p class="error">{{ $message }}</p>
    @enderror
</div>

<div class="campo">
    <label for="upz">UPZ</label>
    <select id="upz" name="upz" required>
        <option value="">Seleccione una zona</option>
        @foreach ($upzs as $upz)
            <option value="{{ $upz }}" @selected(old('upz', $solicitud?->upz) === $upz)>{{ $upz }}</option>
        @endforeach
    </select>
    @error('upz')
        <p class="error">{{ $message }}</p>
    @enderror
</div>

<div class="campo">
    <label for="descripcion">Descripción (opcional)</label>
    <textarea id="descripcion" name="descripcion"
              maxlength="{{ config('nopad.solicitud_descripcion_max') }}">{{ old('descripcion', $solicitud?->descripcion) }}</textarea>
    <p class="ayuda">Máximo {{ config('nopad.solicitud_descripcion_max') }} caracteres.</p>
    @error('descripcion')
        <p class="error">{{ $message }}</p>
    @enderror
</div>
