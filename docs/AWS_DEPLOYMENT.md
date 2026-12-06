# Guía de Despliegue en Amazon Web Services (AWS)

**FarmaNet Pro** está preparado nativamente para desplegarse en **AWS** en dos modalidades según la etapa del proyecto:

1. **Modalidad A — Instancia Única EC2 (AWS Academy / Laboratorio / Demo)**: Servidor web Apache + PHP 8.2 + Vite compilado + MariaDB local o RDS.
2. **Modalidad B — Arquitectura Profesional Multi-Capa (Producción Escalable)**: Application Load Balancer (ALB + ACM HTTPS) + EC2 en subred privada + Amazon RDS (MySQL 8.0) + Amazon S3 + Amazon SES.

---

## Arquitectura Recomendada en AWS (Producción)

```text
Internet (HTTPS 443)
        │
        ▼
[ AWS Certificate Manager (TLS) + Application Load Balancer (ALB) ]
        │  Health Check interno: GET /up (HTTP 80 -> 200 OK)
        ▼
[ Instancias EC2 (Ubuntu 24.04 / Amazon Linux 2023 - Subred Privada) ]
   ├── Sesiones, Caché y Colas ────────► [ Amazon RDS MySQL 8.0 (Multi-AZ) ]
   ├── Fotografías nuevas catálogo ────► [ Amazon S3 Bucket (CATALOG_DISK=s3) ]
   ├── Envío de Boletas/Facturas PDF ──► [ Amazon SES (SMTP / IAM Role) ]
   └── Bitácora Forense SHA-256 ───────► [ Amazon EFS montado o Disco EBS ]
```

---

## Modalidad A: Despliegue Rápido en una Instancia EC2

1. Lanza una instancia **Ubuntu 24.04 LTS** o **Amazon Linux 2023** (`t3.small` recomendado para compilar Vite cómodamente, o `t3.micro` con 1 GB de swap).
2. En el **Security Group**, habilita entrada en:
   - `TCP 22` (SSH, restringido a tu IP)
   - `TCP 80` (HTTP) y `TCP 443` (HTTPS)
3. Conéctate por SSH y ejecuta el instalador automatizado:

```bash
sudo bash deploy_aws.sh
```

El script instala PHP 8.2+, Composer, Node.js, compila el CSS de producción con **Vite + Tailwind** (`public/build`), genera credenciales aleatorias seguras para la base de datos, aplica migraciones sin borrar datos previos en redespliegues y activa `config:cache`, `route:cache` y `view:cache`.

---

## Modalidad B: Producción con RDS, ALB (HTTPS) y S3

### 1. Base de Datos Relacional en Amazon RDS
- Crea una instancia **Amazon RDS MySQL 8.0** (codificación `utf8mb4`, subred privada, Security Group permitiendo `TCP 3306` únicamente desde el Security Group de EC2).
- Como las sesiones (`SESSION_DRIVER=database`), la caché/rate-limiting (`CACHE_STORE=database`) y las colas (`QUEUE_CONNECTION=database`) ya están configuradas sobre base de datos, múltiples instancias EC2 comparten estado automáticamente sin perder sesiones.
- Para ejecutar `deploy_aws.sh` apuntando directamente a RDS (sin instalar MariaDB local):

```bash
sudo APP_URL="https://farmanet.tudominio.cl" \
     TRUSTED_PROXIES="*" \
     DB_HOST="tu-instancia.xxxx.us-east-1.rds.amazonaws.com" \
     DB_DATABASE="farmanet_pro" \
     DB_USERNAME="farmanet_admin" \
     DB_PASSWORD="TuPasswordSeguroRDS" \
     bash deploy_aws.sh
```

*(Opcional TLS hacia RDS)*: Descarga `/etc/ssl/certs/rds-global-bundle.pem` y define `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/rds-global-bundle.pem` en `.env`.

### 2. Balanceador de Carga (ALB) y HTTPS (ACM)
- Crea un certificado TLS gratuito en **AWS Certificate Manager (ACM)** para tu dominio y asígnalo al listener `HTTPS:443` del **Application Load Balancer**.
- En el **Target Group** del ALB, configura el *Health Check* hacia:
  - **Protocol**: `HTTP`
  - **Path**: `/up`
  - **Success codes**: `200`
  *(El middleware `SecureHttp` permite explícitamente `/up` sobre HTTP interno del ALB sin devolver `308`, mientras fuerza HTTPS `308` y `HSTS` para todo el tráfico externo).*
- Restringe el Security Group de EC2 para aceptar tráfico en el puerto `80` **únicamente desde el Security Group del ALB**, y configura en `.env`:

```dotenv
APP_URL=https://farmanet.tudominio.cl
TRUSTED_PROXIES=*
```

Gracias a la configuración de `TrustProxies` (`X-Forwarded-Proto`, `X-Forwarded-Port` y `X-Forwarded-AWS-ELB`), las rutas firmadas criptográficamente (`URL::signedRoute` en boletas y facturas) validarán su firma correctamente detrás del balanceador.

### 3. Fotografías del Catálogo en Amazon S3 (`CATALOG_DISK=s3`)
Si usas más de una instancia EC2 o deseas desacoplar archivos subidos del disco local:
1. Instala el adaptador oficial S3 en el servidor:
   ```bash
   composer require league/flysystem-aws-s3-v3 "^3.0"
   ```
2. Asigna un **IAM Role (Instance Profile)** a la instancia EC2 con permisos `s3:PutObject`, `s3:GetObject`, `s3:DeleteObject` sobre tu bucket (evitando guardar `AWS_ACCESS_KEY_ID` estáticas en `.env`).
3. Configura en `.env`:
   ```dotenv
   CATALOG_DISK=s3
   AWS_DEFAULT_REGION=us-east-1
   AWS_BUCKET=farmanet-pro-catalogo
   # Opcional si sirves el bucket detrás de CloudFront:
   # AWS_URL=https://d111111abcdef8.cloudfront.net
   ```
   - `Medication` consultará primero Amazon S3 y hará *fallback* transparente a las 77 fotografías semilla incluidas en `public/catalogo/fotos`.
   - `SecureHttp` autoriza dinámicamente el dominio del bucket S3 / CloudFront en la cabecera `Content-Security-Policy` (`img-src`).

### 4. Correo Transaccional con Amazon SES
Para despachar boletas y copias administrativas en PDF desde AWS:
```dotenv
MAIL_MAILER=smtp
MAIL_HOST=email-smtp.us-east-1.amazonaws.com
MAIL_PORT=587
MAIL_USERNAME=TU_SMTP_USER_SES
MAIL_PASSWORD=TU_SMTP_PASS_SES
MAIL_FROM_ADDRESS=no-reply@tudominio.cl
MAIL_INVOICE_RECIPIENT=administracion@tudominio.cl
```

### 5. Recarga de Caché tras Cambios en `.env`
En producción, cada vez que modifiques `.env`, ejecuta:
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
