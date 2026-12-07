# Hallazgos de la auditoría atendidos (Investigación aplicada 2)

Registro formal de los pull requests de auditoría recibidos sobre el motor (`Proyecto-VentaRepuestos`), la decisión tomada y su verificación con pruebas automatizadas en Pest.

## Tabla de pull requests recibidos

| Pull Request | Hallazgo reportado | Decisión | Enlace a corrección o comentario |
|---|---|---|---|
| [#59](https://github.com/RonaldF1/Proyecto-VentaRepuestos/pull/59) | **[Inteligencia artificial] Con el proveedor de IA respondiendo error, la dirección queda normalizada con datos inventados** (`C7ProviderDownTest`, `C9SalidasMalformadasTest`, `C10VolumeStressTest` en `d9bb6a5d` y `c840496f`). | Aceptado | Integrado en [`d8c7b9ad`](https://github.com/RonaldF1/Proyecto-VentaRepuestos/commit/d8c7b9ad) y corregido eliminando `normalizarLocalFallback()` en `motor/app/Services/NormalizadorDireccionService.php` y `motor/src/Pedidos/Pedidos/Infrastructure/Adapters/GeminiNormalizadorAdapter.php` para dejar la dirección en `pendiente_revision` (`normalizada: null`) ante fallos. Verificado con `C7`, `C9` y `C10` en verde. |
| [#60](https://github.com/RonaldF1/Proyecto-VentaRepuestos/pull/60) | **[Auditoría] Pruebas que pasan** (casos en rama `auditoria/ia-pasan`). | Aceptado | Integrado en [`4863ea49`](https://github.com/RonaldF1/Proyecto-VentaRepuestos/commit/4863ea49) y verificado en la suite de auditoría en verde. |
| [#61](https://github.com/RonaldF1/Proyecto-VentaRepuestos/pull/61) | **[Inteligencia artificial] La falla HTTP del proveedor de IA queda en la bitácora como "exito"** (`C2ProvinciaFueraDelEnumTest`, `C3ConfianzaMayorQueUnoTest`, `C12FalloDeIaEnBitacoraTest` en `bdbcf553` y `145a8785`). | Aceptado | Integrado en [`0aab9075`](https://github.com/RonaldF1/Proyecto-VentaRepuestos/commit/0aab9075). Se registró `fallo` en bitácora ante errores, se validó esquema/umbral y se implementó `NormalizadorDireccionPort` en `NormalizadorDireccionService`. Verificado con `C2`, `C3` y `C12` en verde. |
| [#62](https://github.com/RonaldF1/Proyecto-VentaRepuestos/pull/62) | **[Auditoría] Pruebas que pasan** (suite complementaria en rama `auditoria/ia-pasan`). | Aceptado | Integrado en [`ccc71089`](https://github.com/RonaldF1/Proyecto-VentaRepuestos/commit/ccc71089) y verificado en la suite de auditoría en verde. |

## Verificación de la suite de auditoría

- **Comando:** `php artisan test tests/Feature/Auditoria` (desde `motor/`).
- **Resultado:** 13 pruebas aprobadas (35 aserciones), 0 fallos.

## Verificación de contrato, permisos e integración (`4.6 Pruebas y contrato`)

- **Autenticación Sanctum en entorno local:** Se registró `Laravel\Sanctum\SanctumServiceProvider` en `motor/bootstrap/providers.php` y se instalaron las dependencias de Composer para habilitar el guard `sanctum` y `HasApiTokens`.
- **Pruebas ajustadas:** Se autenticó con `Sanctum::actingAs(...)` en `motor/tests/Feature/ProductosContratoTest.php` (7/7 aprobadas, 20 aserciones) y en el caso #7 de `motor/tests/Feature/MotorIntegracionTest.php` (7/7 aprobadas, 41 aserciones), manteniendo `ReconciliacionPermisosTest` en verde.
- **Nota de entorno:** Los fallos restantes al ejecutar `php artisan test` sin filtro corresponden a diferencias de entorno local (SQLite `:memory:` y `APP_LOCALE=en` frente a pruebas de PostgreSQL 18 `rdc_repuestos_api_testing` y locale `es`), no a fallos del contrato de la API.

## Verificación externa de contrato con Newman (`Contrato v1`)

- **Comando:** `newman run postman/motor-contrato.postman_collection.json -e postman/motor-local.postman_environment.json`
- **Resultado:** 12 peticiones ejecutadas, 24 test-scripts y 64/64 aserciones aprobadas, 0 fallos (verificando respuestas `200`, `404` y `422`, esquemas JSON y reglas `C1`–`C4` y `C6`–`C8` contra `http://127.0.0.1:8000/api/v1`).