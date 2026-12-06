#!/usr/bin/env bash
set -euo pipefail

echo "============================================================"
echo "  Despliegue Automatizado FarmaNet Pro — AWS (EC2 / RDS)    "
echo "============================================================"

export DEBIAN_FRONTEND=noninteractive
export COMPOSER_ALLOW_SUPERUSER=1

APP_DIR="${APP_DIR:-/var/www/farmanet}"
REPO_URL="${REPO_URL:-https://github.com/Eduarts-00/proyecto-integrado.git}"
DB_HOST_TARGET="${DB_HOST:-127.0.0.1}"
DB_PORT_TARGET="${DB_PORT:-3306}"
DB_NAME="${DB_DATABASE:-farmanet_pro}"
DB_USER="${DB_USERNAME:-farmanet}"
DB_PASS="${DB_PASSWORD:-$(openssl rand -hex 16)}"
USE_LOCAL_DB=0
if [ "$DB_HOST_TARGET" = "127.0.0.1" ] || [ "$DB_HOST_TARGET" = "localhost" ]; then
    USE_LOCAL_DB=1
fi

# 1. Detectar sistema operativo (Ubuntu / Debian o Amazon Linux 2023)
if command -v apt-get >/dev/null 2>&1; then
    echo "[1/7] Instalando Apache, PHP 8.2+, Node.js y dependencias en Ubuntu/Debian..."
    apt-get update -y
    apt-get install -y software-properties-common curl git unzip zip acl openssl apache2 nodejs npm
    if [ "$USE_LOCAL_DB" -eq 1 ]; then
        apt-get install -y mariadb-server
    else
        apt-get install -y mariadb-client
    fi

    PHP_VER=$(apt-cache policy php | grep Candidate | grep -oE '[0-9]+\.[0-9]+' | head -n1 || echo "8.1")
    if [ "$PHP_VER" = "8.1" ] || [ "$PHP_VER" = "8.0" ] || [ "$PHP_VER" = "7.4" ]; then
        add-apt-repository ppa:ondrej/php -y
        apt-get update -y
        apt-get install -y php8.2 libapache2-mod-php8.2 php8.2-mysql php8.2-xml php8.2-mbstring php8.2-curl php8.2-zip php8.2-bcmath php8.2-intl php8.2-gd
    else
        apt-get install -y php libapache2-mod-php php-mysql php-xml php-mbstring php-curl php-zip php-bcmath php-intl php-gd
    fi

    WEB_USER="www-data"
    APACHE_SERVICE="apache2"
elif command -v dnf >/dev/null 2>&1; then
    echo "[1/7] Instalando Apache, PHP 8.2+, Node.js y dependencias en Amazon Linux 2023..."
    dnf install -y git unzip zip openssl httpd nodejs npm php8.2 php8.2-mysqlnd php8.2-xml php8.2-mbstring php8.2-pecl-zip php8.2-bcmath php8.2-intl php8.2-gd
    if [ "$USE_LOCAL_DB" -eq 1 ]; then
        dnf install -y mariadb105-server
    else
        dnf install -y mariadb105
    fi
    WEB_USER="apache"
    APACHE_SERVICE="httpd"
else
    echo "[ERROR] Gestor de paquetes no soportado." >&2
    exit 1
fi

# 2. Instalar Composer
if ! command -v composer >/dev/null 2>&1; then
    echo "[2/7] Instalando Composer..."
    curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

# 3. Configurar Base de Datos (MariaDB local o Amazon RDS remoto)
if [ "$USE_LOCAL_DB" -eq 1 ]; then
    echo "[3/7] Configurando MariaDB local y base de datos '${DB_NAME}'..."
    systemctl enable mariadb
    systemctl start mariadb

    if [ -f "${APP_DIR}/.env" ] && [ -z "${DB_PASSWORD:-}" ]; then
        EXISTING_DB_PASS=$(grep -E '^DB_PASSWORD=' "${APP_DIR}/.env" | cut -d '=' -f2- | tr -d '"' || true)
        if [ -n "$EXISTING_DB_PASS" ]; then
            DB_PASS="$EXISTING_DB_PASS"
        fi
    fi

    mysql -u root <<EOF
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
EOF
else
    echo "[3/7] Usando motor externo Amazon RDS en ${DB_HOST_TARGET}:${DB_PORT_TARGET}..."
fi

# 4. Clonar o actualizar el repositorio de forma segura
echo "[4/7] Sincronizando código fuente en ${APP_DIR}..."
IS_FIRST_DEPLOY=0
if [ -d "$APP_DIR/.git" ]; then
    cd "$APP_DIR"
    git fetch origin main
    git checkout main
    git pull --ff-only origin main
else
    IS_FIRST_DEPLOY=1
    rm -rf "$APP_DIR"
    git clone "$REPO_URL" "$APP_DIR"
    cd "$APP_DIR"
fi

# 5. Configurar variables de entorno (.env), dependencias PHP y compilación Vite CSS
echo "[5/7] Configurando entorno de producción y compilando assets..."
IMDS_TOKEN=$(curl -s -X PUT "http://169.254.169.254/latest/api/token" -H "X-aws-ec2-metadata-token-ttl-seconds: 60" --max-time 2 || true)
if [ -n "$IMDS_TOKEN" ]; then
    PUBLIC_IP=$(curl -s -H "X-aws-ec2-metadata-token: $IMDS_TOKEN" "http://169.254.169.254/latest/meta-data/public-ipv4" --max-time 2 || true)
else
    PUBLIC_IP=$(curl -s --max-time 4 https://checkip.amazonaws.com | tr -d '[:space:]' || echo "localhost")
fi
if [ -z "${PUBLIC_IP:-}" ]; then
    PUBLIC_IP="localhost"
fi
APP_PUBLIC_URL="${APP_URL:-http://${PUBLIC_IP}}"

if [ ! -f .env ]; then
    cp .env.example .env
    sed -i "s|^APP_NAME=.*|APP_NAME=\"FarmaNet Pro\"|g" .env
    sed -i "s|^APP_ENV=.*|APP_ENV=production|g" .env
    sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|g" .env
    sed -i "s|^APP_TIMEZONE=.*|APP_TIMEZONE=America/Santiago|g" .env
    sed -i "s|^APP_URL=.*|APP_URL=${APP_PUBLIC_URL}|g" .env
    sed -i "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|g" .env
    sed -i "s|^DB_CONNECTION=.*|DB_CONNECTION=mysql|g" .env
    sed -i "s|^#* *DB_HOST=.*|DB_HOST=${DB_HOST_TARGET}|g" .env
    sed -i "s|^#* *DB_PORT=.*|DB_PORT=${DB_PORT_TARGET}|g" .env
    sed -i "s|^#* *DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|g" .env
    sed -i "s|^#* *DB_USERNAME=.*|DB_USERNAME=${DB_USER}|g" .env
    sed -i "s|^#* *DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS}|g" .env
    if [ -n "${TRUSTED_PROXIES:-}" ]; then
        sed -i "s|^#* *TRUSTED_PROXIES=.*|TRUSTED_PROXIES=${TRUSTED_PROXIES}|g" .env
    fi
    if [ -n "${CATALOG_DISK:-}" ]; then
        sed -i "s|^CATALOG_DISK=.*|CATALOG_DISK=${CATALOG_DISK}|g" .env
    fi
fi

composer install --no-dev --optimize-autoloader --no-interaction

if command -v npm >/dev/null 2>&1; then
    npm ci --no-audit --no-fund
    npm run build
fi

if ! grep -qE '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# 6. Ejecutar migraciones preservando datos y calentar cachés
echo "[6/7] Aplicando migraciones y optimizando cachés de producción..."
php artisan migrate --force

USER_COUNT=$(php artisan tinker --execute="echo \App\Models\User::count();" 2>/dev/null | tr -dc '0-9' || echo "0")
if [ "$IS_FIRST_DEPLOY" -eq 1 ] || [ "${USER_COUNT:-0}" -eq 0 ]; then
    echo "      Inicializando catálogo farmacéutico base (primera instalación)..."
    php artisan db:seed --force
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R "${WEB_USER}:${WEB_USER}" "$APP_DIR"
chmod 640 "$APP_DIR/.env"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

# 7. Configurar VirtualHost en Apache
echo "[7/7] Configurando servidor web Apache..."
if [ "$APACHE_SERVICE" = "apache2" ]; then
    cat >/etc/apache2/sites-available/farmanet.conf <<EOF
<VirtualHost *:80>
    DocumentRoot ${APP_DIR}/public
    <Directory ${APP_DIR}/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/farmanet_error.log
    CustomLog \${APACHE_LOG_DIR}/farmanet_access.log combined
</VirtualHost>
EOF
    a2enmod rewrite headers
    a2dissite 000-default.conf || true
    a2ensite farmanet.conf
    systemctl enable apache2
    systemctl restart apache2
else
    cat >/etc/httpd/conf.d/farmanet.conf <<EOF
<VirtualHost *:80>
    DocumentRoot ${APP_DIR}/public
    <Directory ${APP_DIR}/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
EOF
    systemctl enable httpd
    systemctl restart httpd
fi

echo "============================================================"
echo "  FarmaNet Pro desplegado exitosamente en AWS.              "
echo "  URL pública: ${APP_PUBLIC_URL}                            "
echo "  Health check ALB: ${APP_PUBLIC_URL}/up                    "
echo "============================================================"
