@extends('combustible.layout')
@section('fuel_content')
<div class="card card-body"><h2 class="h4">Modificaciones de combustible</h2>
<p>Ediciones, cancelaciones y cambios de precio. Quién capturó cada carga aparece en el detalle de la consulta.</p>
<form method="get"><label>Folio de la carga<input class="form-control" name="folio" type="number" min="1" value="{{ request('folio') }}"></label> <button class="btn btn-primary">Buscar</button></form></div>
<div class="card table-responsive"><table class="table table-striped"><thead><tr><th>Fecha (Mérida)</th><th>Usuario</th><th>Acción</th><th>Cambio</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td class="text-nowrap">{{ $row->Fecha }}</td><td>{{ $row->Usuario }}</td><td>{{ $row->Excepcion }}</td><td>{{ $row->Datos }}</td></tr>
@empty<tr><td colspan="4">No hay modificaciones con estos filtros.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links('pagination::simple-bootstrap-4') }}
@stop
