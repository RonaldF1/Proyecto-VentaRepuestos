@'
# Informe de Calidad — Proyecto Integrador (4.7)

## 1. ISO/IEC 25010 (Fiabilidad y Eficiencia de Desempeño)

Las métricas se calcularon sobre los **78 registros** actuales de la bitácora (`BitacoraModel`) en el motor (`tienda`: 42, `ia`: 23, `conector`: 13).

### 1.1 Fiabilidad — Tasa de ejecución sin fallo técnico operativo

- **Métrica:** Porcentaje de registros no rechazados por firma inválida que concluyen en estado `exito` o `duplicado` frente al total de operaciones válidas (`exito` + `duplicado` + `fallo`).
- **Cómo se midió:** Consulta agregada sobre `BitacoraModel` agrupando por `sistema` y `estado` (excluyendo `firma_invalida`, que corresponde a control de seguridad de entrada: 13 registros). Sobre las 65 operaciones válidas restantes se contabilizaron **49** `exito`, **6** `duplicado` y **10** `fallo` (todos los 10 `fallo` registrados hasta ahora corresponden al sistema `ia`, con promedio de `925.60 ms` y máximo de `3133 ms`, mientras `conector` registra 13/13 `exito` y `tienda` registra 23 `exito` y 6 `duplicado`).
- **Resultado obtenido:** **84.62%** de resolución efectiva/idempotente (`55 / 65`) y **15.38%** de fallos (`10 / 65`), con **100%** de éxito en `conector` (`13/13`) y **100%** de idempotencia controlada en entregas repetidas de `tienda` (`6` duplicados registrados sin duplicar pedidos).
- **Qué significa para el sistema:** Los conectores locales y la idempotencia de webhooks resisten repeticiones y errores sin corromper estados, mientras que el proveedor de IA es el principal punto de falla transitoria (`10` fallos), justificando el manejo de errores, registro en bitácora y envío a revisión/contingencia sin tumbar el flujo.

### 1.2 Eficiencia de desempeño — Tiempo promedio de respuesta (`duracion_ms`) por sistema

- **Métrica:** Promedio (`avg_ms`) y máximo (`max_ms`) de `duracion_ms` registrado en la bitácora para las operaciones exitosas por sistema (`tienda`, `conector`, `ia`).
- **Cómo se midió:** Agregación `AVG(duracion_ms)` y `MAX(duracion_ms)` en `BitacoraModel` filtrando por `estado = 'exito'` y agrupando por `sistema`.
- **Resultado obtenido:**
  - `conector` (`exito`, 13 registros): promedio **2.08 ms** (máx. **9 ms**).
  - `tienda` (`exito`, 23 registros): promedio **124.13 ms** (máx. **894 ms**).
  - `ia` (`exito`, 13 registros): promedio **1325.38 ms** (máx. **5505 ms**).
- **Qué significa para el sistema:** El procesamiento interno del motor y el conector responden en milisegundos de un o dos dígitos, mientras que la llamada al servicio de IA domina la latencia total (hasta ~5.5 s en el pico registrado), por lo que conviene mantener timeouts definidos, evitar llamadas innecesarias de IA (como el emparejamiento directo por SKU antes de consultar IA) y monitorear estos tiempos en el panel.

---

## 2. Google Lighthouse (Modo Móvil)

Comparación frente a la línea base registrada en `docs/calidad-inicial.md` (medición inicial en LocalWP el 26 de octubre de 2026 en `http://rcd-repuestos-local-dylan.local/` y `/product/alternador-para-toyota/`), contrastada con la medición actual en `http://rcd-repuestos-local-christopher.local/` (página principal y `/product/aceite-de-motor-5w-30-para-toyota/`).

| Página | Categoría | Línea base (`calidad-inicial.md`) | Medición actual (móvil) | Diferencia |
|---|---|---:|---:|---:|
| Inicio | Rendimiento | 60 | 66 | +6 |
| Inicio | Accesibilidad | 92 | 92 | 0 |
| Inicio | Buenas prácticas | 78 | 78 | 0 |
| Inicio | SEO | 92 | 100 | +8 |
| Producto | Rendimiento | 71 | 59 | -12 |
| Producto | Accesibilidad | 92 | 90 | -2 |
| Producto | Buenas prácticas | 74 | 74 | 0 |
| Producto | SEO | 92 | 100 | +8 |

- **Indicadores adicionales:**
  - **Línea base:** Inicio FCP `2.9 s` / LCP `10.4 s`; Producto FCP `2.7 s` / LCP `14.6 s`.
  - **Medición actual:** Inicio FCP `2.6 s` / LCP `8.1 s`; Producto FCP `3.0 s` / LCP `12.8 s`.
- **Qué cambió y por qué:** SEO alcanzó `100` en ambas vistas (+8 puntos) y el rendimiento de inicio subió de `60` a `66` (+6 puntos, reduciendo el LCP de `10.4 s` a `8.1 s`). En la vista de producto, el rendimiento pasó de `71` a `59` (-12 puntos) y accesibilidad de `92` a `90` (-2 puntos), reflejando el peso de imágenes/galería de producto y scripts de WooCommerce en modo móvil bajo entorno local sin HTTPS público (`No es seguro`), con LCP aún elevado (`8.1 s` y `12.8 s`), errores de consola asociados al SDK de PayPal y buenas prácticas en `78` / `74`.

---

## 3. Revisión WCAG 2.2 (Nivel A / AA) en la Tienda

| Criterio WCAG 2.2 | Nivel | Estado | Evidencia |
|---|---|---|---|
| **1.1.1 Contenido no textual** | A | No cumple | La consulta en consola (`document.querySelectorAll('img:not([alt]), img[alt=""]').length`) reportó **4** imágenes sin texto alternativo o con `alt` vacío en la vista de producto, aunque la imagen principal/zoom de producto incluye atributo `alt` descriptivo. |
| **1.4.3 Contraste (mínimo)** | AA | Cumple | En la inspección de accesibilidad de elementos en la tienda (por ejemplo, enlace `"RDC Repuestos"` en `#111111` sobre fondo claro), el contraste medido alcanza `18.88`, superando el umbral mínimo de `4.5:1` de nivel AA. |
| **2.4.7 Foco visible** | AA | Cumple | Al navegar con la tecla `Tab` por los elementos interactivos/enlaces, el navegador desplaza y resalta el foco en el elemento activo. |
| **3.1.1 Idioma de la página** | A | Cumple | `document.documentElement.lang` y el código HTML de la tienda declaran `lang="es-CR"`. |
| **3.3.2 Etiquetas o instrucciones** | A | Cumple (parcial en controles) | La página de producto expone selección de variación (*Presentación* / *"Elige una opción"*), campo numérico de cantidad y botón *"Añadir al carrito"*, además de atributos `aria-label` en elementos de navegación y galería (conviene revisar etiquetas explícitas en todos los campos de búsqueda y formularios secundarios). |

---

## 4. OWASP API Security Top 10 (Edición 2023)

| Riesgo OWASP API (2023) | Estado | Evidencia en el proyecto |
|---|---|---|
| **API2:2023 — Broken Authentication** | Mitigado | Autenticación basada en tokens de Sanctum en rutas protegidas y validación de firma HMAC-SHA256 en webhooks (`firma_invalida` / HTTP `401` verificado en `MotorIntegracionTest` y registros de bitácora). |
| **API5:2023 — Broken Function Level Authorization** | Mitigado | Control de roles (`operador` vs `administrador`) y autorización por acción verificados en `ReconciliacionPermisosTest` (HTTP `403` para acciones restringidas y `401` ante solicitudes no autenticadas). |
| **API4:2023 — Unrestricted Resource Consumption** | Mitigado | Límites de tasa (`RateLimiter` / `throttle`) en la API con respuesta HTTP `429` y cabecera `Retry-After` comprobados en `TokenApiTest`, junto con paginación y límites de página en `ProductosContratoTest`. |
| **API6:2023 — Unrestricted Access to Sensitive Business Flows** | Mitigado | Idempotencia de webhooks mediante `Delivery-ID` (`estado = duplicado` en `MotorIntegracionTest` y bitácora) para evitar reprocesamiento duplicado de pedidos, junto con control de revisión/aprobación en reconciliación. |
| **API8:2023 — Security Misconfiguration** | Mitigado | Manejo uniforme de errores JSON sin filtrar trazas internas ni datos personales del cliente (`C3` y `C8` verificados en Newman), exclusión de secretos y archivos `.env`/SQLite del repositorio mediante `.gitignore`, y CORS/configuración de entorno documentada en `.env.example` y `README.md`. |

---

## 5. Verificación de Contrato OpenAPI v1 con Newman

Se ejecutó la colección obligatoria de contrato (`postman/motor-contrato.postman_collection.json` con `postman/motor-local.postman_environment.json`) mediante **Newman** contra el motor Laravel (`http://127.0.0.1:8000/api/v1`) autenticado con token Sanctum:

```bash
newman run postman/motor-contrato.postman_collection.json -e postman/motor-local.postman_environment.json
```

*(Nota: el token Sanctum se inyecta en la variable `token` del entorno local `postman/motor-local.postman_environment.json` o mediante `--env-var "token=<SANCTUM_TOKEN>"`, evitando dejar credenciales reales versionadas en el repositorio).*

- **Alcance cubierto:** 4 grupos (`01 Productos`, `02 Pedidos`, `03 Bitacora`, `04 Errores`) y 12 peticiones (`200`, `404`, `422`, esquemas `ListaProductos`, `Pedido`, `ListaBitacora` y `Error`, además de validaciones `C1`–`C4`, `C6`–`C8`).
- **Resultado obtenido:** **12/12** peticiones ejecutadas, **24/24** test-scripts sin fallos y **64/64** aserciones aprobadas (`0` fallos).
- **Qué significa para el sistema:** El motor cumple el contrato v1 acordado en formato JSON, validación de parámetros, códigos de error uniformes, ordenamiento y filtros de bitácora, normalización/revisión de pedidos y no exposición de datos sensibles del cliente.