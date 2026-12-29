<?php

namespace App\Services\Combustible;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class FuelService
{
    public function __construct(public Database $database) {}

    public function today(): string
    {
        return now(config('combustible.timezone'))->toDateString();
    }

    public function actor($user): array
    {
        return ['id' => (string) $user->getAuthIdentifier(), 'name' => $user->name];
    }

    public function version(mixed $value): string
    {
        return hash('sha256', json_encode($this->canonical((array) $value), JSON_THROW_ON_ERROR));
    }

    private function canonical(array $data): array
    {
        $scales = ['Litros' => 3, 'Costo' => 3, 'PrecioLitro' => 3, 'PorcDto' => 4, 'Importe' => 2];
        foreach ($data as $key => &$value) {
            if (is_array($value) || is_object($value)) {
                $value = $this->canonical((array) $value);
            } elseif ($value !== null && isset($scales[$key])) {
                $value = Decimal::normalize((string) $value, $scales[$key]);
            } elseif (is_int($value)) {
                $value = (string) $value;
            }
        }
        ksort($data);

        return $data;
    }

    public function unit(Connection $db, int $id): object
    {
        $unit = $db->table('catunidades')->where('IdUnidad', $id)->where('Estatus', 'A')->first();
        if (! $unit) {
            $this->invalid('IdUnidad', 'La unidad no existe o no está activa.');
        }

        return $unit;
    }

    public function qr(string $code): object
    {
        // No convertir a número, ni recortar o cambiar mayúsculas del contenido QR.
        $matches = $this->database->connection()->table('catunidades')->where('Unidad', $code)
            ->get()->filter(fn ($u) => $u->Unidad === $code && $u->Estatus === 'A');
        if ($matches->count() !== 1) {
            $this->invalid('qr', 'El QR debe corresponder exactamente a una única unidad activa. Use la búsqueda manual.');
        }

        return $matches->first();
    }

    public function price(Connection $db, string $date): object
    {
        $price = $db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', '<=', $date)->orderByDesc('Fecha')->first();
        if (! $price || $price->Costo === null || \Brick\Math\BigDecimal::of((string) $price->Costo)->isLessThanOrEqualTo(0)) {
            $this->invalid('FechaCarga', 'No existe precio de diésel válido aplicable a la fecha de carga. Solicite su registro.');
        }

        if ($price->PorcDto === null) {
            $this->invalid('FechaCarga', 'El precio tiene descuento sin definir. Debe verificarse antes de calcular.');
        }

        return $price;
    }

    private function priced(Connection $db, string $date, string $litres): array
    {
        $p = $this->price($db, $date);

        return [
            'IdCosto' => 2, 'FechaPrecio' => $p->Fecha,
            'PrecioLitro' => Decimal::normalize((string) $p->Costo),
            'PorcDto' => Decimal::normalize((string) ($p->PorcDto ?? '0'), 4),
            'Importe' => Decimal::amount($litres, (string) $p->Costo, (string) ($p->PorcDto ?? '0')),
        ];
    }

    public function create(array $input, array $actor): object
    {
        return $this->database->locked(function ($db) use ($input, $actor) {
            $table = fn () => $db->table('tblcargascombustible');
            // Reintento del mismo envío: el token ya existe y no se inserta otra carga.
            if ($existing = $table()->where('TokenRegistro', $input['TokenRegistro'])->first()) {
                return $this->sameCapture($existing, $input);
            }
            $unit = $this->unit($db, (int) $input['IdUnidad']);
            $data = [
                'FechaCarga' => $input['FechaCarga'], 'FechaTrabajo' => $input['FechaTrabajo'],
                'Turno' => $input['Turno'], 'IdUnidad' => $unit->IdUnidad, 'Unidad' => $unit->Unidad,
                'NumeroTicket' => $input['NumeroTicket'] ?? null,
                'Km' => isset($input['Km']) && $input['Km'] !== '' ? (int) $input['Km'] : null,
                'Litros' => Decimal::normalize($input['Litros']),
                ...$this->priced($db, $input['FechaCarga'], $input['Litros']),
                'Observaciones' => $input['Observaciones'] ?? null,
                'Estatus' => 'A', 'ControlDuplicado' => 1, 'TokenRegistro' => $input['TokenRegistro'],
                'UsuarioRegistro' => $this->storedText($actor['name'], 150), 'FechaRegistro' => $this->timestamp(),
            ];
            try {
                $table()->insert($data);
            } catch (QueryException $e) {
                if (! $this->isDuplicate($e)) {
                    throw $e;
                }
                if ($existing = $table()->where('TokenRegistro', $input['TokenRegistro'])->first()) {
                    return $this->sameCapture($existing, $input);
                }
                $this->invalid('Litros', 'Ya existe una carga activa idéntica. No se insertó otra carga.');
            }

            return $table()->where('TokenRegistro', $input['TokenRegistro'])->first();
        }, 'CREAR');
    }

    public function edit(int $id, array $input, array $actor): void
    {
        $this->database->locked(function ($db) use ($id, $input, $actor) {
            $current = $db->table('tblcargascombustible')->where('IdCarga', $id)->first();
            // Reintento tras una respuesta perdida: la carga ya tiene exactamente lo enviado.
            if ($current && $current->Estatus === 'A' && ! hash_equals($this->version($current), $input['Version'])
                && $this->hasCapture($current, $input)) {
                return;
            }
            $before = $this->active($db, $id, $input['Version']);
            $unit = $this->unit($db, (int) $input['IdUnidad']);
            $after = (array) $before;
            foreach (['FechaCarga', 'FechaTrabajo', 'Turno'] as $field) {
                $after[$field] = $input[$field];
            }
            $after['IdUnidad'] = $unit->IdUnidad;
            $after['Unidad'] = $unit->Unidad;
            if (array_key_exists('NumeroTicket', $input)) {
                $after['NumeroTicket'] = $input['NumeroTicket'];
            }
            if (array_key_exists('Km', $input)) {
                $after['Km'] = isset($input['Km']) && $input['Km'] !== '' ? (int) $input['Km'] : null;
            }
            $after['Litros'] = Decimal::normalize($input['Litros']);
            $after['Observaciones'] = $input['Observaciones'] ?? null;
            if ($before->FechaCarga !== $input['FechaCarga'] || Decimal::normalize((string) $before->Litros) !== $after['Litros']) {
                $after = array_replace($after, $this->priced($db, $input['FechaCarga'], $input['Litros']));
            }
            $changes = $this->changes((array) $before, $after);
            if (! $changes) {
                return;
            }
            $after['UsuarioModificacion'] = $this->storedText($actor['name'], 150);
            $after['FechaModificacion'] = $this->timestamp();
            $this->updateCharge($db, (array) $before, $after);
            $this->record($db, 'EDITAR', $actor, "Carga $id {$before->Unidad}", $changes);
        }, 'EDITAR');
    }

    public function cancel(int $id, array $input, array $actor): void
    {
        $this->database->locked(function ($db) use ($id, $input, $actor) {
            $current = $db->table('tblcargascombustible')->where('IdCarga', $id)->first();
            if ($current && $current->Estatus === 'C' && $current->MotivoCancelacion === $input['MotivoCancelacion']) {
                return;
            }
            $before = $this->active($db, $id, $input['Version']);
            $after = array_replace((array) $before, [
                'Estatus' => 'C', 'ControlDuplicado' => null,
                'UsuarioCancelacion' => $this->storedText($actor['name'], 150), 'FechaCancelacion' => $this->timestamp(),
                'MotivoCancelacion' => $input['MotivoCancelacion'],
            ]);
            $this->updateCharge($db, (array) $before, $after);
            $this->record($db, 'CANCELAR', $actor, "Carga $id {$before->Unidad}",
                ["Cancelada, {$before->Litros} L. Motivo: ".$input['MotivoCancelacion']]);
        }, 'CANCELAR');
    }

    private function active(Connection $db, int $id, string $version): object
    {
        $row = $db->table('tblcargascombustible')->where('IdCarga', $id)->first();
        if (! $row || $row->Estatus !== 'A' || ! hash_equals($this->version($row), $version)) {
            $this->invalid('Version', 'La carga cambió o está cancelada. Recargue la consulta antes de continuar.');
        }

        return $row;
    }

    public function priceState(Connection $db, string $date): array
    {
        $price = $db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', $date)->first();
        $rows = $db->table('tblcargascombustible')->where('IdCosto', 2)->where('FechaPrecio', $date)
            ->where('Estatus', 'A')->orderBy('IdCarga')->get();
        // Captura todos los valores, no sólo el número de cargas: evita confirmar un conjunto obsoleto.
        $previous = $db->table('tblcostos')->where('IdCosto', 2)->orderByDesc('Fecha')->first();

        return ['price' => $price, 'rows' => $rows->map(fn ($r) => (array) $r)->all(), 'previous' => $previous];
    }

    public function savePrice(array $input, array $actor): void
    {
        $this->database->locked(function ($db) use ($input, $actor) {
            $state = $this->priceState($db, $input['Fecha']);
            $cost = Decimal::normalize($input['Costo']);
            if (! hash_equals($this->version($state), $input['Version'])) {
                $applied = $state['price'] && Decimal::normalize((string) $state['price']->Costo) === $cost
                    && ($input['Recalcular'] === 'no' || collect($state['rows'])->every(fn ($r) => Decimal::normalize((string) $r['PrecioLitro']) === $cost));
                if ($applied) {
                    return;
                }
                $this->invalid('Version', 'Los precios o las cargas cambiaron. Revise de nuevo y confirme el conjunto actual.');
            }
            $before = $state['price'] ? (array) $state['price'] : null;
            if ($before !== null && $db->table('tblcostos')->where('IdCosto', 2)->max('Fecha') !== $input['Fecha']) {
                $this->invalid('Fecha', 'Sólo se puede editar el último precio.');
            }
            $discount = $before !== null ? $before['PorcDto'] : ($state['previous'] !== null ? $state['previous']->PorcDto : '0');
            $discount = $discount === null ? null : Decimal::normalize((string) $discount, 4);
            if ($input['Recalcular'] === 'si' && $discount === null && $state['rows']) {
                $this->invalid('Costo', 'El descuento del precio está sin definir; no se puede recalcular.');
            }
            // Los importes se calculan antes de escribir: MyISAM no permite deshacer un error a medias.
            $amounts = $input['Recalcular'] === 'si'
                ? array_map(fn ($row) => Decimal::amount((string) $row['Litros'], $cost, $discount), $state['rows'])
                : [];
            $key = ['IdCosto' => 2, 'Fecha' => $input['Fecha']];
            if ($before === null) {
                $db->table('tblcostos')->insert($key + ['Costo' => $cost, 'PorcDto' => $discount]);
            } else {
                $db->table('tblcostos')->where($key)->update(['Costo' => $cost]);
                $this->record($db, 'PRECIO', $actor, 'Precio '.$input['Fecha'], ["Costo: {$before['Costo']} > $cost"]);
            }
            foreach ($amounts as $i => $amount) {
                $row = $state['rows'][$i];
                $changed = array_replace($row, ['PrecioLitro' => $cost, 'PorcDto' => $discount, 'Importe' => $amount]);
                $changes = $this->changes($row, $changed);
                $changed['UsuarioModificacion'] = $this->storedText($actor['name'], 150);
                $changed['FechaModificacion'] = $this->timestamp();
                $this->updateCharge($db, $row, $changed);
                $this->record($db, 'RECALCULAR', $actor, "Carga {$row['IdCarga']} {$row['Unidad']}", $changes);
            }
            if ($input['Fecha'] === $this->today()) {
                $db->table('tblavisospreciodiesel')->where('IdUsuario', $actor['id'])->where('Fecha', $this->today())
                    ->update(['Respuesta' => 'ACTUALIZADO', 'FechaRespuesta' => $this->timestamp()]);
            }
        }, 'PRECIO');
    }

    public function deletePrice(string $date, array $input, array $actor): void
    {
        $this->database->locked(function ($db) use ($date, $input, $actor) {
            $row = $db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', $date)->first();
            $last = $db->table('tblcostos')->where('IdCosto', 2)->max('Fecha');
            if (! $row || $last !== $date || $db->table('tblcargascombustible')->where('IdCosto', 2)->where('FechaPrecio', $date)->exists()) {
                $this->invalid('Fecha', 'Sólo se puede eliminar el último precio y sin cargas asociadas, incluidas canceladas.');
            }
            if (! hash_equals($this->version($row), $input['Version'])) {
                $this->invalid('Version', 'El precio cambió. Revise antes de eliminarlo.');
            }
            $db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', $date)->delete();
            $this->record($db, 'ELIMINAR_PRECIO', $actor, "Precio $date", ["Eliminado, costo {$row->Costo}"]);
        }, 'ELIMINAR_PRECIO');
    }

    public function notice(array $actor): bool
    {
        // La clave única usuario/fecha resuelve aperturas simultáneas sin bloquear cargas ni auditoría.
        $db = $this->database->connection();
        $today = $this->today();
        if ($db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', $today)->exists()) {
            return false;
        }
        try {
            $db->table('tblavisospreciodiesel')->insert([
                'IdUsuario' => $actor['id'], 'Usuario' => $this->storedText($actor['name'], 150), 'Fecha' => $today,
                'FechaAviso' => $this->timestamp(), 'Respuesta' => 'MOSTRADO',
            ]);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return false;
            }
            throw $e;
        }

        return ! $db->table('tblcostos')->where('IdCosto', 2)->where('Fecha', $today)->exists();
    }

    public function omitNotice(array $actor): void
    {
        // UPDATE condicional de una fila; no necesita el bloqueo de las otras tablas.
        $this->database->connection()->table('tblavisospreciodiesel')
            ->where('IdUsuario', $actor['id'])->where('Fecha', $this->today())->where('Respuesta', 'MOSTRADO')
            ->update(['Respuesta' => 'OMITIDO', 'FechaRespuesta' => $this->timestamp()]);
    }

    private function hasCapture(object $row, array $input): bool
    {
        foreach (['FechaCarga', 'FechaTrabajo', 'Turno', 'IdUnidad', 'NumeroTicket', 'Km', 'Observaciones'] as $field) {
            if ((string) ($row->{$field} ?? '') !== (string) ($input[$field] ?? '')) {
                return false;
            }
        }

        return Decimal::normalize((string) $row->Litros) === Decimal::normalize($input['Litros']);
    }

    private function sameCapture(object $row, array $input): object
    {
        if (! $this->hasCapture($row, $input)) {
            $this->invalid('TokenRegistro', 'Este envío ya guardó la carga #'.$row->IdCarga.' con otros valores. Revísela en la consulta.');
        }

        return $row;
    }

    private function updateCharge(Connection $db, array $before, array $after): void
    {
        // El WHERE incluye el estado previo: si alguien más escribió antes, no se sobrescribe.
        if ($db->table('tblcargascombustible')->where($before)->update($after) === 0) {
            $this->invalid('Version', 'La carga cambió. Recargue la consulta antes de continuar.');
        }
    }

    /** @return string[] */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        $scales = ['Litros' => 3, 'PrecioLitro' => 3, 'Importe' => 2];
        foreach (['FechaCarga', 'FechaTrabajo', 'Turno', 'Unidad', 'NumeroTicket', 'Km', 'Litros', 'PrecioLitro', 'Importe', 'Observaciones'] as $field) {
            [$old, $new] = [(string) ($before[$field] ?? ''), (string) ($after[$field] ?? '')];
            if (isset($scales[$field])) {
                [$old, $new] = [Decimal::normalize($old, $scales[$field]), Decimal::normalize($new, $scales[$field])];
            }
            if ($old !== $new) {
                $changes[] = $field.': '.mb_substr($old, 0, 60).' > '.mb_substr($new, 0, 60);
            }
        }

        return $changes;
    }

    /** Una fila legible en tblexcepciones por modificación; si no cabe en TINYTEXT, se continúa en otra. */
    private function record(Connection $db, string $action, array $actor, string $subject, array $changes): void
    {
        $lines = [];
        $line = $subject.' |';
        foreach ($changes as $change) {
            if (strlen($line) > strlen($subject) + 2 && mb_strlen($line.' '.$change.';') > 255) {
                $lines[] = $line;
                $line = $subject.' |';
            }
            $line .= ' '.$change.';';
        }
        $lines[] = $line;
        try {
            foreach ($lines as $data) {
                $db->table('tblexcepciones')->insert([
                    'Fecha' => $this->timestamp(), 'Usuario' => $this->storedText($actor['name'], 30),
                    'Modulo' => 'combustible', 'Excepcion' => $action, 'Datos' => $this->storedText($data, 255),
                ]);
            }
        } catch (\Throwable $e) {
            // El cambio ya está aplicado; no se reporta como fallido por no poder anotarlo.
            report($e);
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062 || ($e->errorInfo[1] ?? null) === 19;
    }

    private function storedText(string $text, int $max): string
    {
        $latin = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);

        return iconv('ISO-8859-1', 'UTF-8', substr($latin === false ? '?' : $latin, 0, $max));
    }

    private function timestamp(): string
    {
        return now(config('combustible.timezone'))->format('Y-m-d H:i:s');
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
