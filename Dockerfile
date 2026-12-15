# Servicio WEB de TermoPlast (PHP 8.2 + Apache)
FROM php:8.2-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends libonig-dev \
 && docker-php-ext-install pdo pdo_mysql mbstring \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*
# Habilita los .htaccess (protegen config/, includes/ y los .sql). Sin esto quedan accesibles.
# Detras del proxy de Codespaces el trafico llega por HTTP: confiamos en X-Forwarded-Proto
# para que PHP vea HTTPS=on (cookie de sesion Secure, HSTS y QR con https).
RUN printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\nSetEnvIf X-Forwarded-Proto "^https$" HTTPS=on\n' \
      > /etc/apache2/conf-available/termoplast.conf && a2enconf termoplast
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html
EXPOSE 80
