# The Droost Cockpit as one image: FrankenPHP serving public/, with the
# cockpit's code and its packages inside.
#
# The ddev add-on builds it for a project (docker-compose.droost-cockpit.yaml)
# and compose.yaml builds it to stand alone. It listens on plain HTTP, port
# 8787: put TLS in front of it (ddev's router does; so does any proxy).
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_mysql intl opcache apcu sodium \
 && apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    SERVER_NAME=":8787" \
    TRUSTED_PROXIES=private_ranges

WORKDIR /app

# The packages first, so a change to the code does not fetch them again.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-progress --no-interaction --prefer-dist

COPY .env ./
COPY bin bin
COPY config config
COPY docker docker
COPY migrations migrations
COPY public public
COPY skills skills
COPY src src
COPY templates templates

# extensions/ is a cockpit's own and is mounted over this empty folder, so
# the autoloader looks classes up as they are asked for.
RUN mkdir -p extensions var/state \
 && composer dump-autoload --no-dev --optimize \
 && chmod +x docker/entrypoint.sh bin/console bin/cockpit

EXPOSE 8787
HEALTHCHECK --interval=10s --timeout=5s --start-period=40s --retries=12 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8787/health") === false ? 1 : 0);'

ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
