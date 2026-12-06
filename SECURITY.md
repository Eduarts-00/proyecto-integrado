# Política y Arquitectura de Seguridad (Security by Design)

**FarmaNet Pro** ha sido diseñado e implementado bajo principios de **Seguridad por Diseño (*Security by Design*)**, defensa en profundidad y cumplimiento normativo sanitario chileno (D.S. N° 404/405 y D.S. N° 466 MINSAL/ISP).

---

## Controles de Seguridad Implementados

### 1. Autenticación y Gestión de Sesiones (NIST SP 800-63B)
- **Hashing Criptográfico**: Contraseñas almacenadas con `Bcrypt` (`BCRYPT_ROUNDS=12`), PINs de cambio de turno y PINs sanitarios Q.F. almacenados exclusivamente como hashes irreversibles.
- **Mitigación de Ataques de Temporización (*Timing Attacks*)**: Comparación en tiempo constante mediante hash señuelo cuando se consulta un identificador inexistente o inactivo.
- **Protección contra Fuerza Bruta**: Limitación de tasa (`throttle`) dedicada en endpoints críticos (`/login`, `/login/demo/{role}`, `/auth/validate-mfa`, `/autorizaciones/{id}/aprobar`, envío de comprobantes).
- **Higiene de Sesión**: Regeneración de ID de sesión tras autenticación, cifrado de sesión (`SESSION_ENCRYPT=true`), cookies `HttpOnly`, `SameSite=Lax`, cabeceras `Cache-Control: private, no-store` e invalidación inmediata si una cuenta es deshabilitada.
- **Primer Ingreso Seguro**: Detección automática de credenciales iniciales temporales (`farmacia123` / PIN `1234`) forzando su reemplazo por claves robustas.

### 2. Autorización RBAC, Anti-IDOR y Segregación de Funciones (SoD)
- **RBAC de Mínimo Privilegio (`EnsureRole` + `Gates`)**: Separación estricta entre `vendedor`, `quimico_farmaceutico`, `bodeguero` y `administrador`.
- **Segregación Sanitaria de Funciones (*Separation of Duties*)**:
  - Exclusivamente el **Químico Farmacéutico** puede autorizar/rechazar recetas retenidas ISP, modificar la condición de Receta Retenida o ejecutar bajas sanitarias de lotes.
  - El **Administrador General** tiene bloqueado sobrescribir el PIN criptográfico activo de un Químico Farmacéutico o degradar su propio rol en sesión.
- **Protección Anti-IDOR / BOLA**:
  - Comprobantes protegidos por URLs firmadas criptográficamente (`signed`) y aislamiento por operador.
  - Validación de rangos enteros en parámetros de ruta (`SanitizeAndSecureMiddleware`) y bloqueo auditado ante manipulación de identificadores ajenos (`/perfil/{id}`, `/comprobantes/{venta}`).
- **Aislamiento de Autorizaciones ISP**: Cada autorización aprobada en el Libro Control ISP está ligada de forma atómica (`SELECT ... FOR UPDATE`) al medicamento específico, cantidad máxima autorizada y venta única (`id_venta IS NULL`), impidiendo reutilización o escalamiento hacia otros psicotrópicos.

### 3. Integridad Transaccional, Cifrado de Datos y Trazabilidad Forense
- **Concurrencia ACID y Bloqueo Pesimista**: Descuento de inventario FEFO mediante `lockForUpdate()` evitando condiciones de carrera (*race conditions*) o sobreventa.
- **Cifrado en Reposo**: Datos tributarios del receptor en facturas internas cifrados transparentemente con `AES-256-CBC` (`encrypted:array`).
- **Cadena Inmutable SHA-256 (`AuditLogService`)**: Cada evento de sesión, seguridad, modificación o firma sanitaria Q.F. se encadena con el hash del bloque previo (`previous_hash` → `hash_bloque`) bajo bloqueo exclusivo de archivo (`LOCK_EX`), verificable en panel web y mediante CLI (`php artisan farmanet:verify-audit`).

### 4. Transporte HTTP, Sanitización y Prevención de Inyección (OWASP Top 10)
- **Cabeceras de Seguridad (`SecureHttp`)**: `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` y `Strict-Transport-Security` (HSTS) bajo HTTPS con validación de `TRUSTED_PROXIES`.
- **Prevención de XSS, SQLi y CSV Formula Injection**:
  - Consultas parametrizadas Eloquent/PDO y blindaje global de `QueryException` en `bootstrap/app.php` para jamás exponer trazas SQL al cliente.
  - Saneamiento recursivo de etiquetas HTML y bytes nulos en entradas de usuario.
  - Neutralización de celdas con prefijos ejecutables (`=`, `+`, `-`, `@`) al exportar reportes CSV.

---

## Reporte de Vulnerabilidades

Si detectas un hallazgo o mejora de seguridad en este repositorio:
1. **No publiques** credenciales reales ni *exploits* activos en issues públicos.
2. Documenta los pasos de reproducción, ruta o componente afectado e impacto estimado (CVSS / categoría OWASP).
3. Contacta directamente al equipo mantenedor del proyecto para su validación y remediación controlada.
