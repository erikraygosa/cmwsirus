@if(! empty($usuariosDelphi))
    <div class="form-group">
        <label class="font-weight-bold">
            Usuario de Delphi
            <small class="text-muted font-weight-normal">(para entrar desde el programa; opcional)</small>
        </label>
        <select name="usuario_delphi" class="form-control @error('usuario_delphi') is-invalid @enderror">
            <option value="">— Sin asignar —</option>
            @foreach($usuariosDelphi as $u)
                <option value="{{ $u }}" @selected(old('usuario_delphi', $user->usuario_delphi ?? '') === $u)>{{ $u }}</option>
            @endforeach
        </select>
        @error('usuario_delphi')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
@endif
