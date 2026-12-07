<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Bitacora;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PanelController extends Controller
{
    // Mostrar el formulario de inicio de sesion.
    public function showLogin(): View
    {
        return view('panel.login');
    }

    // Autenticar al administrador o al operador.
    public function login(Request $request): RedirectResponse
    {
        $credenciales = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credenciales)) {
            return back()
                ->withErrors([
                    'email' => 'Credenciales incorrectas.',
                ])
                ->onlyInput('email');
        }

        $usuario = Auth::user();

        // Permitir solamente los roles autorizados.
        if (! in_array(
            $usuario->role,
            ['operador', 'administrador'],
            true
        )) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'No tiene permiso para ingresar al panel.',
                ]);
        }

        // Proteger la sesion contra fijacion.
        $request->session()->regenerate();

        // Enviar directamente al panel.
        return redirect()->route('panel.index');
    }

    // Mostrar las tres tablas del panel.
    public function index(): View
    {
        // TABLA 1: Resumen de las ultimas 24 horas.
        $resumen = Bitacora::query()
            ->select('sistema')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw(
                "SUM(CASE WHEN estado = 'exito' THEN 1 ELSE 0 END) AS exitos"
            )
            ->selectRaw(
                "SUM(CASE WHEN estado = 'fallo' THEN 1 ELSE 0 END) AS fallos"
            )
            ->selectRaw(
                "SUM(CASE WHEN estado = 'duplicado' THEN 1 ELSE 0 END) AS duplicados"
            )
            ->selectRaw('AVG(duracion_ms) AS promedio_ms')
            ->where('fecha', '>=', now()->subDay())
            ->groupBy('sistema')
            ->get();

        // TABLA 2: Ultimos 50 fallos.
        $fallos = Bitacora::query()
            ->where('estado', 'fallo')
            ->orderByDesc('fecha')
            ->limit(50)
            ->get();

        // TABLA 3: Reconciliaciones pendientes.
        $pendientes = DB::table('reconciliaciones')
            ->where('estado', 'pendiente')
            ->orderByDesc('created_at')
            ->get();

        return view('panel.index', compact(
            'resumen',
            'fallos',
            'pendientes'
        ));
    }

    // Cerrar sesion de forma segura.
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
