# FarmaNet Pro — Sistema Web Farmacia Privada

**Proyecto Integrado — Ingeniería en Ciberseguridad (INACAP)**  
**Autores:** Diego Elgueta, Angel Lara  
**Profesor Guía:** Roberto Alexis Alveal Ortega  

---

## Descripción del Proyecto

**FarmaNet Pro** es una plataforma web integral desarrollada en **Laravel 11 (PHP 8.3)** para la simulación operativa, logística y regulatoria de un establecimiento farmacéutico privado en Chile, concebida bajo el principio de **Seguridad por Diseño (*Security by Design*)** y el paradigma arquitectónico **4+1 Vistas de Philippe Kruchten**.

### Módulos Principales
1. **Inicio de Sesión y Acceso Rápido por Rol (RBAC / NIST SP 800-63B)**: Validación de RUN chileno (Módulo 11), contraseñas hasheadas con Bcrypt/Argon2id y selector rápido de demostración para los 4 perfiles institucionales.
2. **Terminal Punto de Venta (POS)**: Búsqueda reactiva por nombre comercial, principio activo o código de barras, asignación automática de lote por regla **FEFO (*First Expired, First Out*)** con bloqueo pesimista (`SELECT ... FOR UPDATE`), cálculo en vivo de copagos de salud y bloqueo automático ante medicamentos sujetos a control del **ISP (Receta Retenida)**.
3. **Módulo de Convenios de Salud y Copagos**: Gestión de convenios públicos y privados (Fonasa A/B/C/D, Isapres Banmédica, Colmena, Cruz Blanca y garantías GES/AUGE).
4. **Bandeja de Autorización de Recetas Retenidas (Químico Farmacéutico) y Libro Control ISP Digital**: Cola en vivo de validaciones pendientes, verificación de segundo factor mediante **PIN Criptográfico Q.F. (`4421`)** y generación de sello inmutable `SHA-256`.
5. **Panel de Gestión Logística de Inventario (FEFO)**: Segregación física estricta entre **Bodega** y **Vitrina**, semáforo cromático de caducidad (`<20 días` crítico rojo, `20-30 días` alerta ámbar, `>30 días` óptimo verde), recepción de remesas y traspaso asistido Bodega → Vitrina con bloqueo de insumos vencidos.
6. **Dashboard Gerencial y Analítica**: KPIs en tiempo real, gráficos de tendencias de ingresos y rotación Pareto, alertas FEFO y exportación de reportes a **PDF vectorial** y **Excel (CSV)**.
7. **Mantenedor de Usuarios RBAC y Auditoría Forense NoSQL (MongoDB / JSON-BSON)**: Administración de privilegios y visor de documentos inmutables de auditoría forense encadenados con `SHA-256`.

---

## Credenciales de Demostración

| Rol Institucional | Nombre | RUN | Contraseña | PIN Q.F. |
| :--- | :--- | :--- | :--- | :--- |
| **Vendedor (POS)** | Ana Torres | `12.345.678-5` | `Password123!` | — |
| **Químico Farmacéutico** | Químico Carlos Vega | `11.222.333-4` | `Password123!` | `4421` |
| **Bodeguero (FEFO)** | Luis Pinto | `15.432.876-5` | `Password123!` | — |
| **Administrador General** | María Salinas | `10.111.222-3` | `Password123!` | — |

---

## Instalación y Ejecución Local

```bash
# 1. Instalar dependencias de PHP
composer install

# 2. Configurar variables de entorno y clave de cifrado AES-256
cp .env.example .env
php artisan key:generate

# 3. Crear base de datos SQLite (o configurar MySQL 8.0 en .env) y ejecutar migraciones + seeders
php artisan migrate:fresh --seed

# 4. Iniciar servidor de desarrollo
php artisan serve
```

Acceder en el navegador a: `http://127.0.0.1:8000`

Para actualizar una instalación existente, ejecuta `php artisan migrate` y luego `php artisan db:seed --class=PersonalCareSeeder` para cargar la ampliación del catálogo de demostración. El semillero agrega los productos que faltan y conserva las ventas y existencias registradas.

## Catálogo y comprobantes

- En **Punto de Venta → Belleza y cuidado** puedes filtrar shampoo, acondicionador, cuidado infantil, higiene, cuidado facial y corporal, maquillaje y protección solar. El surtido se basa en las categorías de Cruz Verde y Salcobrand. Los códigos EAN, precios y existencias del surtido agregado son de demostración.
- El catálogo muestra fotos de envases publicadas por farmacias y fabricantes. Si falta una coincidencia verificable, la ficha muestra **Sin foto**. Cuando se muestra un envase de otro laboratorio o mercado, la ficha lo identifica como **Envase referencial**. El origen de cada imagen está en el [registro de fuentes](public/catalogo/fuentes.json).
- Al cobrar, puedes elegir **Boleta interna** o **Factura interna**. La factura requiere los datos del receptor. Los comprobantes se mantienen en el historial y tienen un folio `FNP-` que puedes escribir o escanear con un lector USB compatible con Code 39.
- En **Boletas y facturas** puedes buscar por folio, tipo o fechas, descargar el resultado en Excel y abrir un comprobante. Para imprimir, elige 58 u 80 mm y selecciona la impresora con ese tamaño de papel en el diálogo del navegador. Desde el mismo diálogo puedes guardar como PDF.
- Los comprobantes son internos y carecen de validez tributaria. La emisión oficial requiere una integración habilitada por el SII.

## Promoción 2x1 en belleza

El punto de venta muestra los días programados y destaca el 2x1 cuando está activo. Inicialmente aplica los sábados y domingos, según la hora de Chile. El administrador puede cambiar los días o pausar la oferta en **Punto de Venta → Configurar 2x1**. Por cada par del mismo producto de belleza se cobra una unidad y ambas se descuentan del inventario.

## Envío de comprobantes por correo

Abre **Ver e imprimir comprobante** y usa **Enviar por correo** para escribir la dirección del cliente. El comprobante se adjunta como PDF con un mensaje de FarmaNet Pro. El envío y la descarga siguen los permisos del historial.

Configura `MAIL_INVOICE_RECIPIENT` en el `.env` del servidor para recibir una copia de cada boleta y factura interna nueva. El envío automático se realiza después de guardar el cobro. Si queda pendiente, abre el comprobante y pulsa **Reintentar envío al administrador**.

Para habilitarlo, configura `MAIL_MAILER=smtp` y los valores `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS` en el `.env` del servidor. Usa un remitente autorizado en tu proveedor. El puerto 587 usa STARTTLS y el 465 usa TLS implícito. Si la configuración está en caché, ejecuta `php artisan config:clear`. Para un remitente Gmail, usa `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587` y la contraseña de aplicación de la cuenta remitente en `MAIL_PASSWORD`. El destinatario puede usar Gmail u otro proveedor. Con el transporte `log`, el formulario avisa que falta un remitente para el envío directo.

En **Usuarios → Editar**, el administrador puede guardar el correo real de cada empleado. Los buzones y los alias se crean en el proveedor de correo de la organización.

## HTTPS en un servidor

Configura TLS en el servidor web o en un proxy inverso y fija `APP_URL` a la URL pública con esquema `https://`. FarmaNet redirige las solicitudes de lectura recibidas por HTTP, rechaza los envíos por HTTP y activa HSTS y cookies seguras. Si TLS termina en un proxy, este debe preservar el `Host` público, establecer `X-Forwarded-Proto` y aparecer en `TRUSTED_PROXIES` con su IP o CIDR. El servidor de desarrollo ligado a `127.0.0.1` sigue funcionando con su configuración HTTP local.

---

## Ejecución del Plan de Pruebas (QA — PHPUnit)

El proyecto incluye los casos de prueba automatizados documentados en el Capítulo 8 (`CP-01` a `CP-05`):

```bash
php artisan test
```
