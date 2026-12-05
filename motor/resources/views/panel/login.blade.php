
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso al panel - RCD Repuestos</title>
    <style>
        body { font-family: Arial, sans-serif; background:#f1f5f9; display:grid; place-items:center; min-height:100vh; margin:0; }
        main { background:white; padding:32px; width:min(360px,90%); border-radius:12px; box-shadow:0 6px 25px #0001; }
        label { display:block; margin:14px 0 5px; }
        input { width:100%; box-sizing:border-box; padding:12px; border:1px solid #cbd5e1; border-radius:6px; }
        button { margin-top:20px; background:#1d4ed8; color:white; border:0; padding:12px; border-radius:6px; width:100%; cursor:pointer; }
        .error { color:#b91c1c; }
    </style>
</head>
<body>
<main>
    <h1>RCD Repuestos</h1>
    <h2>Panel de integraciones</h2>

    @if ($errors->any())
        <p class="error">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('panel.login') }}">
        @csrf

        <label for="email">Correo electrónico</label>
        <input id="email" name="email" type="email"
               value="{{ old('email') }}" required>

        <label for="password">Contraseña</label>
        <input id="password" name="password"
               type="password" required>

        <button type="submit">Iniciar sesión</button>
    </form>
</main>
</body>
</html>
