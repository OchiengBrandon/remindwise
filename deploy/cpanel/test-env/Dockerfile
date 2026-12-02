# cPanel-like shared hosting for end-to-end deploy tests (spec 24 §9):
# Apache + PHP-FPM 8.4 + MariaDB + SSH, one unprivileged account, cron simulated by the CI job.
# Deliberately absent: Redis, Node, Supervisor, Chrome.
# BASE_IMAGE lets restricted networks supply a base with their proxy CA already trusted.
ARG BASE_IMAGE=php:8.4-fpm-bookworm
FROM ${BASE_IMAGE}

ARG ACCOUNT=cpuser

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      apache2 mariadb-server openssh-server curl unzip ca-certificates \
      libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" bcmath exif gd intl pdo_mysql zip opcache \
 && apt-get purge -y --auto-remove libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && rm -rf /var/lib/apt/lists/*

# Shared-hosting style limits (spec 24 §1).
RUN { \
      echo 'memory_limit=256M'; \
      echo 'upload_max_filesize=20M'; \
      echo 'post_max_size=25M'; \
      echo 'max_execution_time=60'; \
      echo 'opcache.enable=1'; \
    } > "$PHP_INI_DIR/conf.d/zz-hosting.ini" \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# The hosting account: home directory layout as on cPanel, FPM runs as the account.
RUN useradd --create-home --shell /bin/bash "$ACCOUNT" \
 && install -d -o "$ACCOUNT" -g "$ACCOUNT" -m 700 "/home/$ACCOUNT/.ssh" \
 && install -d -o "$ACCOUNT" -g "$ACCOUNT" "/home/$ACCOUNT/remindwise/releases" "/home/$ACCOUNT/remindwise/shared" \
 && ln -s "/home/$ACCOUNT/remindwise/current/public" "/home/$ACCOUNT/public_html" \
 && chown -h "$ACCOUNT:$ACCOUNT" "/home/$ACCOUNT/public_html" \
 && chmod 711 "/home/$ACCOUNT" \
 && sed -i "s/^user = .*/user = $ACCOUNT/; s/^group = .*/group = $ACCOUNT/" /usr/local/etc/php-fpm.d/www.conf \
 && mkdir -p /run/sshd \
 && sed -i 's/^#\?PasswordAuthentication .*/PasswordAuthentication no/' /etc/ssh/sshd_config

COPY apache-site.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite proxy_fcgi setenvif headers >/dev/null

COPY entrypoint.sh /usr/local/bin/hosting-entrypoint
RUN chmod +x /usr/local/bin/hosting-entrypoint

ENV ACCOUNT=$ACCOUNT
EXPOSE 80 22
ENTRYPOINT ["hosting-entrypoint"]
