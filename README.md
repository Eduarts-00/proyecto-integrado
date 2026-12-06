# FarmaNet Pro — Sistema Web Farmacia Privada

**Proyecto Integrado — Ingeniería en Ciberseguridad (INACAP)**  
**Autores:** Diego Elgueta, Angel Lara  
**Profesor Guía:** Roberto Alexis Alveal Ortega  

---

## Descripción del Proyecto

**FarmaNet Pro** es una plataforma web integral desarrollada en **Laravel 12 (PHP 8.2+)** para la operación comercial, logística y regulatoria de un establecimiento farmacéutico privado en Chile, concebida bajo el principio de **Seguridad por Diseño (*Security by Design*)** y el paradigma arquitectónico **4+1 Vistas de Philippe Kruchten**.

### Módulos Principales
1. **Inicio de Sesión y Acceso Rápido por Rol (RBAC / NIST SP 800-63B)**: Validación de RUN chileno (Módulo 11), contraseñas hasheadas con Bcrypt, comparación en tiempo constante y selector rápido de turno validado con PIN de 4 dígitos.
2. **Terminal Punto de Venta (POS)**: Búsqueda reactiva por nombre comercial, principio activo o código de barras (con soporte de multiplicador láser `3*EAN`), asignación automática de lote por regla **FEFO (*First Expired, First Out*)** con bloqueo pesimista (`SELECT ... FOR UPDATE`), cálculo en vivo de copagos y bloqueo automático ante medicamentos sujetos a control del **ISP (Receta Retenida)**.
3. **Módulo de Convenios de Salud y Descuentos de Afiliación**: Administración diferenciada del programa propio de afiliación de la farmacia (con adición/retiro de medicamentos y productos de cuidado personal y porcentaje específico por ítem) y de los convenios institucionales (Fonasa A/B/C/D, GES/AUGE, Isapres y Cajas), incluyendo **sincronización en tiempo real** contra la API de Datos Abiertos del Gobierno de Chile (`datos.gob.cl` · MINSAL/ISP D.S. N° 500).
4. **Bandeja de Autorización de Recetas Retenidas (Químico Farmacéutico) y Libro Control ISP Digital**: Cola en vivo de validaciones pendientes, verificación de segundo factor mediante **PIN Criptográfico Q.F. (`4421`)**, aislamiento por medicamento/cantidad y generación de sello inmutable `SHA-256`.
5. **Panel de Gestión Logística de Inventario (FEFO)**: Segregación estricta entre **Bodega** y **Vitrina**, exclusión automática de lotes caducados, semáforo cromático de caducidad (`<20 días` crítico rojo, `20-30 días` alerta ámbar, `>30 días` óptimo verde), recepción de remesas, traspasos y bajas sanitarias (D.S. 466).
6. **Dashboard Gerencial y Analítica**: KPIs en tiempo real, gráficos de tendencias de ingresos y rotación Pareto, alertas FEFO y exportación de reportes a **PDF** y **Microsoft Excel (`.xlsx` OpenXML nativo)**.
7. **Mantenedor de Usuarios RBAC y Auditoría Forense (SHA-256)**: Administración de privilegios con Segregación de Funciones (SoD), exportación auditada (`.xlsx`, `.csv` protegido contra Formula Injection, `.json`, PDF) y verificación criptográfica de integridad de bloques.
8. **Clientes Afiliados y Verificación Directa por RUT en Carrito**: Campo único de RUT integrado en el carrito POS (vacío = venta particular sin convenio; con RUT = verificación instantánea de afiliación y convenios sin ventanas intrusivas), marcación visible de productos con descuento directo de socio incluso en ventas sin convenio para invitar al cliente, control de consentimiento *Opt-in* (Ley N° 19.628 / Ley N° 21.719) y envío auditado de campañas promocionales.

---

## Arquitectura del Repositorio

```text
├── app/
│   ├── Http/
│   │   ├── Controllers/       # Controladores HTTP desacoplados por contexto de negocio
│   │   └── Middleware/        # RBAC (EnsureRole), cabeceras OWASP/HTTPS (SecureHttp) y Anti-IDOR/XSS
│   ├── Mail/                  # Mailable transaccional para despacho de comprobantes en PDF
│   ├── Models/                # Modelos Eloquent, relaciones, cifrado AES-256 y reglas de entidad
│   ├── Providers/             # Definición de Gates RBAC, View Composers y blindaje en producción
│   ├── Services/              # Lógica de dominio (SaleService, InventoryService, AuditLogService, etc.)
│   └── View/Composers/        # AppLayoutComposer (inyección limpia de alertas globales en el layout)
├── config/                    # Configuración de aplicación, sesiones cifradas, correo y proxies
├── database/
│   ├── factories/             # UserFactory compatible con RUN Módulo 11 y estados por rol
│   ├── migrations/            # Esquema relacional e historial evolutivo versionado
│   └── seeders/               # Catálogo farmacéutico, cuidado personal, convenios y usuarios demo
├── docs/demo/                 # Demostración portátil autocontenida (HTML offline)
├── public/                    # Punto de entrada web, activos estáticos y catálogo fotográfico
├── resources/views/           # Vistas Blade responsivas, comprobantes térmicos (58/80 mm) y actas PDF
├── routes/                    # Rutas web firmadas/protegidas (web.php) y comandos CLI (console.php)
├── tests/                     # Suites automatizadas Unit y Feature (PHPUnit)
└── .github/workflows/ci.yml   # Pipeline CI automatizado (Composer, Laravel Pint, PHPUnit y Vite)
```

Para conocer en detalle los controles defensivos del sistema, revisa [SECURITY.md](SECURITY.md).  
Para instrucciones de puesta en producción en la nube (EC2, ALB + HTTPS, RDS, S3 y SES), revisa [docs/AWS_DEPLOYMENT.md](docs/AWS_DEPLOYMENT.md).

---

## Credenciales de Demostración

| Rol Institucional | Nombre | RUN | Contraseña | PIN Turno | PIN Q.F. |
| :--- | :--- | :--- | :--- | :---: | :---: |
| **Vendedor (POS)** | Ana Torres | `12.345.678-5` | `Password123!` | `1234` | — |
| **Químico Farmacéutico** | Químico Carlos Vega | `11.222.333-4` | `Password123!` | `1234` | `4421` |
| **Bodeguero (FEFO)** | Luis Pinto | `15.432.876-5` | `Password123!` | `1234` | — |
| **Administrador General** | María Salinas | `10.111.222-3` | `Password123!` | `1234` | — |

---

## Requisitos e Instalación Local

### Requisitos Previos
- **PHP >= 8.2** con extensiones `bcmath`, `ctype`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql` / `pdo_sqlite`, `xml`, `zip`.
- **Composer >= 2.x**.
- **MySQL 8.0+ / MariaDB 10.5+** (por defecto en `.env.example`) o **SQLite** para ejecución ligera.
- *(Opcional)* **Node.js >= 20 LTS** para compilación de assets con Vite.

### Instalación Paso a Paso

```bash
# 1. Instalar dependencias de PHP
composer install

# 2. Configurar variables de entorno y llave maestra AES-256
cp .env.example .env
php artisan key:generate

# 3A. Opción MySQL / MariaDB (configura DB_DATABASE, DB_USERNAME y DB_PASSWORD en .env)
php artisan migrate:fresh --seed

# 3B. Opción SQLite rápida (cambia DB_CONNECTION=sqlite en .env y comenta DB_DATABASE)
# touch database/database.sqlite && php artisan migrate:fresh --seed

# 4. Iniciar servidor de desarrollo
php artisan serve
```

Acceder en el navegador a: `http://127.0.0.1:8000`

*(En entornos Windows con XAMPP también puedes usar `iniciar_farmanet.bat` y `detener_farmanet.bat`).*

Para actualizar una instalación existente sin perder ventas ni existencias, ejecuta `php artisan migrate` y luego `php artisan db:seed --class=PersonalCareSeeder`.

---

## Funcionalidad Operativa Destacada

### Catálogo y Comprobantes Internos
- En **Punto de Venta → Belleza y cuidado** puedes filtrar shampoo, acondicionador, cuidado infantil, higiene, cuidado facial y corporal, maquillaje y protección solar. El origen referencial de cada imagen está documentado en `public/catalogo/fuentes.json`.
- Al cobrar, puedes emitir **Boleta interna** o **Factura interna** (con datos del receptor cifrados en reposo). Cada comprobante posee un folio `FNP-` compatible con lectores láser Code 39 e impresión térmica en **58 mm** u **80 mm**, además de descarga directa en **PDF**.
- Los comprobantes son internos de demostración y carecen de validez tributaria ante el SII.

### Promoción 2x1 en Belleza
- Aplica inicialmente sábados y domingos según zona horaria `America/Santiago`. El administrador puede reprogramar días o pausar la promoción en **Punto de Venta → Configurar 2x1** (toda modificación queda auditada con `SHA-256`). Por cada par del mismo artículo de cuidado personal se cobra una unidad y se descuentan ambas del stock FEFO.

### Envío de Comprobantes por Correo y Copia Administrativa
- Configura `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS` en `.env` para habilitar el despacho de PDFs al cliente.
- Define `MAIL_INVOICE_RECIPIENT` en `.env` para enviar automáticamente una copia administrativa tras cada venta confirmada, con soporte de reintento idempotente.

### Despliegue Seguro bajo HTTPS
- Configura TLS en tu servidor web o proxy inverso y define `APP_URL=https://tu-dominio.cl`. `SecureHttp` fuerza redirección `308` en lecturas HTTP, rechaza escrituras en texto plano, activa `HSTS` y cookies seguras. Si TLS termina en un balanceador, registra su IP/CIDR en `TRUSTED_PROXIES`.

---

## Aseguramiento de Calidad, Estilo de Código y Auditoría CLI

El proyecto dispone de scripts estandarizados en `composer.json` integrados con **GitHub Actions** (`.github/workflows/ci.yml`):

```bash
# Ejecutar verificación completa (estilo PSR-12 + suite de pruebas PHPUnit)
composer check

# Ejecutar únicamente el plan de pruebas automatizadas (Unit + Feature)
composer test

# Verificar formato de código con Laravel Pint (modo estricto sin cambios)
composer lint

# Formatear automáticamente el código según el estándar oficial de Laravel
composer format

# Verificar desde consola la integridad criptográfica SHA-256 de la bitácora de logs
composer verify-audit
```
