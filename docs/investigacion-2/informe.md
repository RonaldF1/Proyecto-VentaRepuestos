# Informe de auditoría · Investigación aplicada 2
Ronald Jimenez
Dylan Soto
Christopher Fernandez
## 1. Alcance

| Dato | Valor |
|---|---|
| Grupo auditor | Grupo #6 |
| Grupo auditado | Grupo #5 |
| Repositorio auditado | https://github.com/CristianRojas1/ProyectoWebProductosAgricolas |
| Commit auditado | 0628ea2bd18c18da81d478e98a27ea216a6c5925 |
| Pista | Resiliencia de la integración |
| Inicio | 21 de noviembre de 2026 |
| Fin | 1 de diciembre de 2026, fecha de incorporación de C4–C7 al PR #75. |

## 2. Método

**Ambiente.** Clonamos el repositorio auditado y creamos una rama local desde el commit auditado. Seguimos los cinco pasos del apartado 6.2 del Proyecto 1 dentro de `motor/`: `composer install`, copia de `.env.example` a `.env`, `php artisan key:generate`, `php artisan migrate --seed` y `php artisan serve`. En `migrate --seed` Laravel pidió crear el archivo SQLite, que no existía en el clon; lo aceptamos y las migraciones y el seeder terminaron sin errores. Usamos un `.env` propio con secretos inventados y no hicimos llamadas reales a ningún sistema externo.

**Línea base.** `php artisan test` sobre el commit auditado pasó completo: 100 pruebas y 512 aserciones, sin conexión a internet. El motor arrancó sin problemas, así que no abrimos issue de arranque y no hizo falta ningún cambio mínimo.

**Herramientas.** Pest, `Http::fake()` y `Http::preventStrayRequests()` en todas las pruebas, `Bus::fake()` y Mockery donde hizo falta aislar jobs o servicios, y Git con una rama por hallazgo.

**Decisión de casos.** Leímos las rutas, el controlador del webhook, el middleware de firma y los jobs del conector y de la IA. Como las pruebas del Grupo #5 ya cubren lo básico (firma, duplicado, reintentos simples), elegimos casos que ellas no ejercitan: orden de las entregas, falla durante el guardado, despacho de jobs después de la respuesta y fallos de proveedores. Cada caso cita una condición del Proyecto 1.

**Uso de inteligencia artificial.** Usamos un asistente de IA para proponer casos, borrar pruebas de Pest, y redactar las descripciones de los pull requests y este informe. Ninguna prueba se entregó sin ejecutarse en nuestras máquinas, y cada resultado de las tablas sale de la consola del equipo. [COMPLETAR si se usó la IA de otra forma.]

## 3. Plan de pruebas

| ID | Descripción | Referencia | Resultado | Pull request |
|---|---|---|---|---|
| C1 | `order.updated` llega antes que `order.created`: queda un solo pedido | Proyecto 1, 6.5.6 | Pasa | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C2 | Si el guardado falla, la entrega no queda marcada y el reintento se procesa | Proyecto 1, 6.5.4 y 6.5.6 | Pasa | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C3 | Fuera del entorno de pruebas, los jobs se despachan después de la respuesta | Proyecto 1, 6.5.6 | Pasa | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C4 | WooCommerce responde siempre HTTP 429. Se comprueban exactamente tres intentos y el registro del fallo en la bitácora. | Proyecto 1, 6.4.2 y 6.4.5 | **Pasa: 1 prueba, 5 aserciones** | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C5 | WooCommerce responde 502 o 503 y posteriormente 200. Se comprueba que el motor reintente y registre dos intentos. | Proyecto 1, 6.4.2 | **Pasa: 2 pruebas, 8 aserciones** | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C6 | WooCommerce responde 403 o 422. Se verifica que no se realicen reintentos y que quede registrado un único intento fallido. | Proyecto 1, 6.4.2 | **Pasa: 2 pruebas, 8 aserciones** | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C7 | Se comprueba que el cliente HTTP de WooCommerce configure un timeout de 10 segundos. | Proyecto 1, 6.4.2 | **Pasa: 1 prueba, 1 aserción** | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C8 | El conector lanza una excepción: el webhook responde 200 y el pedido queda guardado | Proyecto 1, 6.6.5 | Pasa | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |
| C9 | El modelo de IA no responde: la dirección queda pendiente de revisión y el webhook responde 200 | Proyecto 1, 6.8.3 | Pasa | [PR #75](https://github.com/CristianRojas1/ProyectoWebProductosAgricolas/pull/75) |

## 4. Hallazgos

| ID | Título | Severidad | Enlace |
|---|---|---|---|
| Ninguno

## 5. Conclusión

**Fortalezas o riesgos principales.** 1. **Persistencia de pedidos:** los casos C1 y C2 muestran que el motor contempla entregas fuera de orden y evita marcar como procesada una entrega cuando falla el guardado.

2. **Resiliencia de WooCommerce:** los casos C4 y C5 comprobaron que el motor realiza reintentos ante errores temporales. Para HTTP 429 se registraron exactamente tres intentos, mientras que para HTTP 502 y 503 se verificó la recuperación cuando posteriormente se recibe una respuesta 200.

3. **Control de errores y tiempos de espera:** los casos C6 y C7 demostraron que el motor no repite solicitudes ante errores HTTP 403 y 422, y que configura un timeout de 10 segundos para las solicitudes a WooCommerce.

Estas comprobaciones permiten identificar fortalezas en el manejo de errores, la trazabilidad de las operaciones y la recuperación ante fallos temporales de servicios externos.
**Recomendación para el Proyecto Integrador.** Conservar las pruebas del pull request «[Auditoría] Pruebas que pasan» en la batería del motor, y agregar pruebas que ejerciten la rama de producción del despacho de jobs, que las pruebas existentes no cubren porque el controlador usa una rama distinta cuando corre en pruebas.

**Observaciones fuera de la pista (no son hallazgos).**
- `updateOrCreate` conserva los datos de la última entrega recibida; el enunciado no define el orden entre entregas.
- `ProcesarPedidoJob` no parece ser invocado por el controlador actual.
