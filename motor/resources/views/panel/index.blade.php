
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel de observabilidad - RCD Repuestos</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            color: #172033;
            margin: 0;
            padding: 24px;
        }
        main { max-width: 1250px; margin: auto; }
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        section {
            background: white;
            margin: 22px 0;
            padding: 20px;
            border-radius: 12px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th { background: #dbeafe; }
        button {
            background: #1d4ed8;
            color: white;
            padding: 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }
    </style>
</head>
<body>
<main>

    <header>
        <div>
            <h1>Panel de observabilidad</h1>
            <p>RCD Repuestos | {{ auth()->user()->role }}</p>
        </div>

        <form method="POST" action="{{ route('panel.logout') }}">
            @csrf
            <button type="submit">Cerrar sesión</button>
        </form>
    </header>

    <section>
        <h2>1. Resumen de las últimas 24 horas</h2>
        <table>
            <thead>
                <tr>
                    <th>Sistema</th>
                    <th>Total</th>
                    <th>Éxitos</th>
                    <th>Fallos</th>
                    <th>Duplicados</th>
                    <th>Promedio (ms)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($resumen as $r)
                    <tr>
                        <td>{{ $r->sistema }}</td>
                        <td>{{ $r->total }}</td>
                        <td>{{ $r->exitos }}</td>
                        <td>{{ $r->fallos }}</td>
                        <td>{{ $r->duplicados }}</td>
                        <td>{{ number_format((float) $r->promedio_ms, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">Sin registros recientes.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section>
        <h2>2. Últimos 50 fallos</h2>
        <table>
            <thead>
                <tr>
                    <th>Sistema</th>
                    <th>Operación</th>
                    <th>Código HTTP</th>
                    <th>Intentos</th>
                    <th>Error</th>
                    <th>Fecha</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($fallos as $f)
                    <tr>
                        <td>{{ $f->sistema }}</td>
                        <td>{{ $f->operacion }}</td>
                        <td>{{ $f->codigo_http ?? '-' }}</td>
                        <td>{{ $f->intentos }}</td>
                        <td>{{ $f->error ?? '-' }}</td>
                        <td>{{ $f->fecha }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">Sin fallos registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section>
        <h2>3. Reconciliaciones pendientes</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Código</th>
                    <th>Descripción</th>
                    <th>Confianza</th>
                    <th>Fecha</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pendientes as $p)
                    <tr>
                        <td>{{ $p->id }}</td>
                        <td>{{ $p->codigo_articulo }}</td>
                        <td>{{ $p->descripcion }}</td>
                        <td>{{ $p->confianza ?? 'Sin asignar' }}</td>
                        <td>{{ $p->created_at }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">No hay propuestas pendientes.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

</main>
</body>
</html>
