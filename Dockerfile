FROM php:8.3-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev ffmpeg \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install gd pdo_mysql exif \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*
RUN sed -ri 's!/var/www/html!/var/www/channel/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/channel/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-available/channel.conf \
 && a2enconf channel \
 && printf 'upload_max_filesize=8M\npost_max_size=10M\nexpose_php=Off\ndisplay_errors=Off\nlog_errors=On\n' > /usr/local/etc/php/conf.d/channel.ini
WORKDIR /var/www/channel
COPY . /var/www/channel
RUN mkdir -p data public/uploads && chown -R www-data:www-data data public/uploads
