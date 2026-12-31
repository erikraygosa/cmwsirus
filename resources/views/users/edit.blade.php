@extends('adminlte::page')

@section('title', 'Editar Usuario')

@section('content_header')
    <div class="d-flex align-items-center">
        <a href="{{ route('users.index') }}" class="btn btn-sm btn-outline-secondary mr-2">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="m-0"><i class="fas fa-user-edit text-primary mr-2"></i>Editar Usuario</h1>
    </div>
@stop

@section('content')

    <div class="row justify-content-center">
        <div class="col-12 col-lg-7">

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
                    <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show">
                    {{ session('error') }}
                    <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
                </div>
            @endif

            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h6 class="m-0">
                        <i class="fas fa-user-circle mr-1"></i> {{ $user->name }}
                        <small class="text-muted ml-1">{{ $user->email }}</small>
                    </h6>
                </div>
                <div class="card-body">

                    @if($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                            </ul>
                        </div>
                    @endif

                    <form action="{{ route('users.update', $user->id) }}" method="POST">
                        @csrf @method('PUT')

                        <div class="form-group">
                            <label class="font-weight-bold">Nombre</label>
                            <input type="text" name="name"
                                   value="{{ old('name', $user->name) }}"
                                   class="form-control @error('name') is-invalid @enderror" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Email</label>
                            <input type="email" name="email"
                                   value="{{ old('email', $user->email) }}"
                                   class="form-control @error('email') is-invalid @enderror" required>
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">
                                Nueva contraseña
                                <small class="text-muted font-weight-normal">(dejar vacío para no cambiar)</small>
                            </label>
                            <input type="password" name="password"
                                   class="form-control @error('password') is-invalid @enderror"
                                   placeholder="Mínimo 8 caracteres">
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="form-group">
                            <label class="font-weight-bold">Confirmar nueva contraseña</label>
                            <input type="password" name="password_confirmation"
                                   class="form-control" placeholder="Repite la contraseña">
                        </div>

                        @include('users.partials.usuario-delphi')

                        <div class="form-group mb-4">
                            <label class="font-weight-bold">Roles asignados</label>
                            <div class="row">
                                @foreach($roles as $role)
                                    @php $checked = $user->roles->contains('id', $role->id); @endphp
                                    <div class="col-12 col-sm-6 col-md-4 mb-1">
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox"
                                                   class="custom-control-input"
                                                   name="roles[]"
                                                   value="{{ $role->id }}"
                                                   id="role_{{ $role->id }}"
                                                   {{ $checked ? 'checked' : '' }}>
                                            <label class="custom-control-label font-weight-{{ $checked ? 'bold' : 'normal' }}"
                                                   for="role_{{ $role->id }}">
                                                {{ $role->name }}
                                                @if($checked)
                                                    <i class="fas fa-check text-success" style="font-size:.7rem;"></i>
                                                @endif
                                            </label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="d-flex justify-content-end" style="gap:.5rem;">
                            <a href="{{ route('users.index') }}" class="btn btn-secondary">Cancelar</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save mr-1"></i> Guardar cambios
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            @if($user->usuario_delphi)
                <div class="card card-outline card-secondary">
                    <div class="card-header">
                        <h6 class="m-0"><i class="fas fa-link mr-1"></i> Acceso desde Delphi ({{ $user->usuario_delphi }})</h6>
                    </div>
                    <div class="card-body">
                        @if(! $ligaPermitida)
                            <p class="mb-0 text-muted">Las cuentas administradoras o con doble factor entran solo con contraseña.</p>
                        @else
                            @if($ligaDelphi)
                                <input type="text" class="form-control mb-2" readonly value="{{ $ligaDelphi }}" onclick="this.select()">
                                <p class="small text-muted">Quien tenga esta liga entra como {{ $user->name }}. No la compartas.</p>
                            @else
                                <p class="text-muted">Sin liga generada.</p>
                            @endif
                            <div class="d-flex" style="gap:.5rem;">
                                <form action="{{ route('users.delphi.generar', $user->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">{{ $ligaDelphi ? 'Generar otra' : 'Generar acceso' }}</button>
                                </form>
                                @if($ligaDelphi)
                                    <form action="{{ route('users.delphi.quitar', $user->id) }}" method="POST">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Quitar acceso</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

@stop
