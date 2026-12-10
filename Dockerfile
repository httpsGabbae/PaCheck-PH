FROM php:8.2-apache-bookworm

ENV DEBIAN_FRONTEND=noninteractive
ENV PCPH_APP_ENV=production
ENV PCPH_TRUSTED_PROXY_IPS=private
ENV PATH="/opt/venv/bin:${PATH}"

WORKDIR /app

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        ffmpeg \
        libglib2.0-0 \
        libgomp1 \
        python3 \
        python3-pip \
        python3-venv \
    && rm -rf /var/lib/apt/lists/*

RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir --upgrade pip \
    && /opt/venv/bin/pip install --no-cache-dir \
        nudenet==3.4.2 \
        numpy \
        onnxruntime \
        opencv-python-headless

RUN printf '#!/bin/sh\nexec /opt/venv/bin/python "$@"\n' > /usr/local/bin/python \
    && chmod +x /usr/local/bin/python

RUN { \
        echo "upload_max_filesize = 8M"; \
        echo "post_max_size = 10M"; \
        echo "max_execution_time = 120"; \
        echo "memory_limit = 256M"; \
        echo "display_errors = Off"; \
        echo "log_errors = On"; \
        echo "expose_php = Off"; \
        echo "date.timezone = Asia/Manila"; \
        echo "session.save_path = \"/app/private_storage/php_sessions\""; \
        echo "session.gc_maxlifetime = 604800"; \
        echo "session.cookie_lifetime = 604800"; \
    } > /usr/local/etc/php/conf.d/pacheck_ph_production.ini

RUN a2dismod mpm_event mpm_worker 2>/dev/null || true \
    && rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* \
    && a2enmod mpm_prefork headers \
    && { \
        echo "ServerTokens Prod"; \
        echo "ServerSignature Off"; \
        echo "ServerName localhost"; \
        echo 'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1'; \
        echo 'Header always set X-Content-Type-Options "nosniff"'; \
        echo 'Header always set X-Frame-Options "DENY"'; \
        echo 'Header always set Referrer-Policy "strict-origin-when-cross-origin"'; \
        echo 'Header always set Permissions-Policy "microphone=(), payment=(), usb=()"'; \
        echo 'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" "expr=%{HTTP:X-Forwarded-Proto} == '\''https'\'' || %{HTTPS} == '\''on'\''"'; \
    } > /etc/apache2/conf-available/pacheck_ph_security.conf \
    && a2enconf pacheck_ph_security \
    && apache2ctl -t

COPY database /app/database
COPY public /app/public
COPY scripts /app/scripts
COPY shared /app/shared

RUN sed -i 's/\r$//' /app/scripts/start_pacheck_ph_production_container.sh \
    && chmod +x /app/scripts/start_pacheck_ph_production_container.sh \
    && mkdir -p /app/private_storage/blurred_recon_videos /app/private_storage/raw_uploads_temp /app/private_storage/beta_apk /app/private_storage/openfreemap_tile_cache /app/private_storage/php_sessions \
    && chown -R www-data:www-data /app/private_storage

RUN php -r "foreach (['pdo_sqlite','curl','mbstring','fileinfo','openssl','session','json'] as \$extension_name) { if (!extension_loaded(\$extension_name)) { fwrite(STDERR, 'Missing PHP extension: ' . \$extension_name . PHP_EOL); exit(1); } }" \
    && python -c "import cv2, numpy, onnxruntime; from nudenet import NudeDetector; NudeDetector()"

EXPOSE 8080

CMD ["/app/scripts/start_pacheck_ph_production_container.sh"]
