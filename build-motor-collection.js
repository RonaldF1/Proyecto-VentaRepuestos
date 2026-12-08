// Genera postman/motor.postman_collection.json y postman/entorno-prod.postman_environment.json
const fs = require('fs');

function url(raw) {
  const q = raw.indexOf('?');
  const base = q >= 0 ? raw.slice(0, q) : raw;
  const o = { raw };
  const segs = base.split('/');
  o.host = [segs[0]];
  o.path = segs.slice(1).filter(Boolean);
  if (q >= 0) o.query = raw.slice(q + 1).split('&').map(p => { const [k, v] = p.split('='); return { key: k, value: v }; });
  return o;
}
const JSONH = { key: 'Content-Type', value: 'application/json' };
const ACC = { key: 'Accept', value: 'application/json' };
const bearer = v => ({ key: 'Authorization', value: 'Bearer {{' + v + '}}' });

function req(name, method, raw, o = {}) {
  const r = { method, header: [ACC, ...(o.headers || [])], url: url(raw) };
  if (o.json) { r.header.push(JSONH); r.body = { mode: 'raw', raw: o.json, options: { raw: { language: 'json' } } }; }
  if (o.raw) { r.body = { mode: 'raw', raw: o.raw }; }
  if (o.noAuth) r.auth = { type: 'noauth' };
  const item = { name, request: r };
  const ev = [];
  if (o.pre) ev.push({ listen: 'prerequest', script: { type: 'text/javascript', exec: o.pre.split('\n') } });
  if (o.test) ev.push({ listen: 'test', script: { type: 'text/javascript', exec: o.test.split('\n') } });
  if (ev.length) item.event = ev;
  return item;
}
const status = (code, extra = '') => `pm.test("Status ${Array.isArray(code) ? code.join(' o ') : code}", function () {
  pm.expect(${Array.isArray(code) ? '[' + code.join(',') + ']' : '[' + code + ']'}).to.include(pm.response.code);
});
${extra}`;
const errFmt = `pm.test("Formato único de error", function () {
  const j = pm.response.json();
  pm.expect(j).to.be.an("object");
  pm.expect(j).to.have.any.keys("error", "message", "codigo", "code");
});`;

const soapEnv = op => `<?xml version="1.0" encoding="UTF-8"?>
<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tns="urn:rdc:heredado:inventario">
  <SOAP-ENV:Body>
    <tns:${op}/>
  </SOAP-ENV:Body>
</SOAP-ENV:Envelope>`;

const xmlH = action => [
  { key: 'Content-Type', value: 'text/xml; charset=utf-8' },
  { key: 'SOAPAction', value: `"urn:rdc:heredado:inventario#${action}"` },
];

const setVar = (k, expr) => `pm.environment.set("${k}", ${expr}); pm.collectionVariables.set("${k}", ${expr});`;

const loginTest = (who, varName) => status([200, 201], `pm.test("Login ${who} devuelve token", function () {
  const j = pm.response.json();
  const t = j.token || (j.data && j.data.token) || j.access_token;
  pm.expect(t).to.be.a("string").and.not.be.empty;
  ${setVar(varName, 't')}
});`);

const auth = { name: '1. Autenticación, Roles y Límites de Tasa', item: [
  req('1.1 Login exitoso (Administrador)', 'POST', '{{base_url}}/api/v1/tokens', { noAuth: true, json: '{\n  "email": "{{admin_email}}",\n  "password": "{{admin_password}}"\n}', test: loginTest('administrador', 'token_admin') }),
  req('1.2 Login exitoso (Operador)', 'POST', '{{base_url}}/api/v1/tokens', { noAuth: true, json: '{\n  "email": "{{operador_email}}",\n  "password": "{{operador_password}}"\n}', test: loginTest('operador', 'token_operador') }),
  req('1.3 Acceso sin token a ruta protegida', 'GET', '{{base_url}}/api/v1/reconciliaciones', { noAuth: true, test: status(401, errFmt) }),
  req('1.4 Acceso con token inválido', 'GET', '{{base_url}}/api/v1/reconciliaciones', { noAuth: true, headers: [{ key: 'Authorization', value: 'Bearer token-falso-1234' }], test: status(401, errFmt) }),
  req('1.5 Permiso denegado a Operador', 'POST', '{{base_url}}/api/v1/reconciliaciones/ejecutar', { headers: [bearer('token_operador')], test: status(403, errFmt) }),
]};

const recon = { name: '2. Reconciliación de Inventario', item: [
  req('2.1 Ejecutar reconciliación (Admin)', 'POST', '{{base_url}}/api/v1/reconciliaciones/ejecutar', { headers: [bearer('token_admin')], test: status([200, 207], `pm.test("Reconciliación ejecutada correctamente", function () {
  const j = pm.response.json();
  pm.expect(j.ejecutada).to.eql(true);
  const c = j.contadores || j;
  ["por_sku", "propuestas_ia", "aplicadas", "pendientes"].forEach(k => pm.expect(c, k).to.have.property(k));
});`) }),
  req('2.2 Listar cola pendiente', 'GET', '{{base_url}}/api/v1/reconciliaciones?estado=pendiente', { headers: [bearer('token_operador')], test: status(200, `pm.test("Arreglo de propuestas pendientes", function () {
  const j = pm.response.json();
  const arr = Array.isArray(j) ? j : (j.data || j.datos || []);
  pm.expect(arr).to.be.an("array");
  if (arr.length > 0) {
    ${setVar('reconciliacion_id', 'arr[0].id')}
    if (arr.length > 1) { ${setVar('id_aprobado_por_admin', 'arr[1].id')} }
  }
});`) }),
  req('2.3 Aprobar propuesta pendiente', 'POST', '{{base_url}}/api/v1/reconciliaciones/{{reconciliacion_id}}/aprobar', { headers: [bearer('token_operador')], test: status(200, `pm.test("Estado aprobada", function () {
  const j = pm.response.json();
  const e = j.estado || (j.data && j.data.estado);
  pm.expect(e).to.match(/aprobad/i);
});`) }),
  req('2.3b Admin aprueba propuesta para prueba de revertir ajeno', 'POST', '{{base_url}}/api/v1/reconciliaciones/{{id_aprobado_por_admin}}/aprobar', { headers: [bearer('token_admin')], test: status(200) }),
  req('2.4 Operador intenta revertir decisión ajena', 'POST', '{{base_url}}/api/v1/reconciliaciones/{{id_aprobado_por_admin}}/revertir', { headers: [bearer('token_operador')], test: status(403, errFmt) }),
  req('2.5 Revertir decisión propia', 'POST', '{{base_url}}/api/v1/reconciliaciones/{{reconciliacion_id}}/revertir', { headers: [bearer('token_operador')], test: status(200, `pm.test("Vuelve a pendiente", function () {
  const j = pm.response.json();
  const e = j.estado || (j.data && j.data.estado);
  pm.expect(e).to.match(/pendiente/i);
});`) }),
  req('2.6 Rechazar propuesta pendiente', 'POST', '{{base_url}}/api/v1/reconciliaciones/{{reconciliacion_id}}/rechazar', { headers: [bearer('token_operador')], test: status(200, `pm.test("Estado rechazada", function () {
  const j = pm.response.json();
  const e = j.estado || (j.data && j.data.estado);
  pm.expect(e).to.match(/rechazad/i);
});`) }),
]};

const soap = { name: '3. Sistema Heredado SOAP', item: [
  req('3.1 Obtener contrato WSDL', 'GET', '{{heredado_url}}/index.php?wsdl', { noAuth: true, headers: [{ key: 'Accept', value: 'text/xml' }], test: status(200, `pm.test("WSDL con ListarInventario y soap:address HTTPS", function () {
  const b = pm.response.text();
  pm.expect(b).to.include("ListarInventario");
  pm.expect(b).to.match(/<soap:address[^>]+location="https:\\/\\//);
});`) }),
  req('3.2 Invocar ListarInventario', 'POST', '{{heredado_url}}/index.php', { noAuth: true, headers: xmlH('ListarInventario'), raw: soapEnv('ListarInventarioRequest'), test: status(200, `pm.test("Al menos 15 artículos", function () {
  const b = pm.response.text();
  const n = (b.match(/<(?:[\\w-]+:)?codigo>/g) || []).length;
  pm.expect(n).to.be.at.least(15);
  ["descripcion", "categoria", "existencias", "bodega"].forEach(t => pm.expect(b).to.match(new RegExp("<(?:[\\\\w-]+:)?" + t + ">")));
});`) }),
  req('3.3 Provocar SOAP Fault', 'POST', '{{heredado_url}}/index.php', { noAuth: true, headers: xmlH('Invalida'), raw: soapEnv('InvalidaRequest'), test: status(500, `pm.test("Respuesta XML con Fault (sin HTML)", function () {
  const b = pm.response.text();
  pm.expect(b).to.include("Fault");
  pm.expect(b).to.not.match(/<html/i);
});`) }),
]};

const okGet = (n, path) => req(n, 'GET', '{{base_url}}' + path, { headers: [bearer('token_operador')], test: status(200) });
const hmac = `const secret = pm.environment.get("webhook_secret") || pm.collectionVariables.get("webhook_secret") || "";
const body = pm.request.body.raw;
const sig = CryptoJS.enc.Base64.stringify(CryptoJS.HmacSHA256(body, secret));
pm.request.headers.upsert({ key: "X-WC-Webhook-Signature", value: sig });
pm.request.headers.upsert({ key: "X-WC-Webhook-Delivery-ID", value: "newman-" + Date.now() });`;
const hookBody = '{"id": 9001, "status": "processing", "total": 5200, "line_items": [{"sku": "CONTRATO-001", "name": "Repuesto prueba", "quantity": 1, "price": 5200, "subtotal": 5200}]}';
const regr = { name: '4. Regresión del Avance 2', item: [
  okGet('4.1 Consultar productos sincronizados', '/api/v1/productos'),
  okGet('4.2 Consultar pedidos', '/api/v1/pedidos/1001'),
  okGet('4.3 Consultar bitácora', '/api/v1/bitacora'),
  req('4.4 Webhook WooCommerce con firma inválida', 'POST', '{{base_url}}/api/v1/webhooks/woocommerce', { noAuth: true, json: hookBody, headers: [{ key: 'X-WC-Webhook-Signature', value: 'firma-invalida' }], test: status([401, 403]) }),
  req('4.5 Webhook WooCommerce con firma HMAC válida', 'POST', '{{base_url}}/api/v1/webhooks/woocommerce', { noAuth: true, json: hookBody, pre: hmac, test: status([200, 202]) }),
]};

const rate = { name: '5. Rate Limit (ejecutar al final)', item: [
  ...[1, 2, 3, 4, 5].map(i => req(`5.${i} Login inválido ${i}/5`, 'POST', '{{base_url}}/api/v1/tokens', { noAuth: true, json: '{\n  "email": "{{admin_email}}",\n  "password": "incorrecta-rate-limit"\n}', test: status([401, 422, 429]) })),
  req('1.6 Rate Limit en Login (> 5/min) → 429', 'POST', '{{base_url}}/api/v1/tokens', { noAuth: true, json: '{\n  "email": "{{admin_email}}",\n  "password": "incorrecta-rate-limit"\n}', test: `pm.test("Superar límite devuelve 429 con Retry-After", function () {
  pm.response.to.have.status(429);
  pm.response.to.have.header("Retry-After");
});` }),
]};

const vars = ['base_url', 'heredado_url', 'admin_email', 'admin_password', 'operador_email', 'operador_password', 'webhook_secret', 'token_admin', 'token_operador', 'reconciliacion_id', 'reconciliacion_id_rechazo', 'id_aprobado_por_admin'];

const col = {
  info: { name: 'Motor RDC Repuestos - Avance 3', schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json' },
  item: [auth, recon, soap, regr, rate],
  variable: vars.map(k => ({ key: k, value: '' })),
};
fs.writeFileSync('postman/motor.postman_collection.json', JSON.stringify(col, null, 2));

const env = {
  id: 'rdc-prod-env', name: 'RDC Repuestos - Produccion (Newman)',
  values: vars.map(k => ({ key: k, value: k === 'base_url' ? 'https://rdc-repuestos-motor.onrender.com' : k === 'heredado_url' ? 'https://proyecto-ventarepuestos.onrender.com' : '', enabled: true, type: /password|secret|token/.test(k) ? 'secret' : 'default' })),
  _postman_variable_scope: 'environment',
};
fs.writeFileSync('postman/entorno-prod.postman_environment.json', JSON.stringify(env, null, 2));
console.log('OK');