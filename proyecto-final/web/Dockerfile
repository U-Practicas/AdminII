FROM php:8.2-apache

# Instalar extensiones necesarias
RUN docker-php-ext-install pdo pdo_mysql

# Copiar el código fuente a /var/www/src
COPY src/ /var/www/src/

# Copiar la carpeta public completa a /var/www/
COPY public/ /var/www/public/

# Cambiar el DocumentRoot de Apache a /var/www/public
RUN echo '<VirtualHost *:80>\n    DocumentRoot /var/www/public\n    <Directory /var/www/public>\n        AllowOverride All\n        Require all granted\n    </Directory>\n</VirtualHost>' > /etc/apache2/sites-enabled/000-default.conf

# Dar permisos
RUN chown -R www-data:www-data /var/www/
