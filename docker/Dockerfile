# Image de test locale : Apache + mod_php 8.3 sur Alpine (proche du mutualisé o2switch)
FROM alpine:3.20

ARG UID=1000
ARG GID=1000

RUN apk add --no-cache \
        apache2 php83 php83-apache2 php83-pdo_sqlite php83-sqlite3 php83-gd php83-exif \
        php83-mbstring php83-iconv php83-openssl php83-ctype msmtp tzdata \
    && ln -sf /usr/bin/php83 /usr/bin/php && ln -sf /usr/bin/php83 /usr/local/bin/php \
    && addgroup -g ${GID} app && adduser -D -u ${UID} -G app app \
    && mkdir -p /run/apache2 \
    && sed -ri \
        -e 's/^#(LoadModule (rewrite|headers|deflate)_module)/\1/' \
        -e 's/^User apache/User app/' -e 's/^Group apache/Group app/' \
        -e 's#^ErrorLog .*#ErrorLog /dev/stderr#' \
        -e 's#^(\s*)CustomLog .*#\1CustomLog /dev/stdout combined#' \
        -e 's#^ServerSignature .*#ServerSignature Off#' \
        -e 's#^\#?ServerName .*#ServerName localhost#' \
        /etc/apache2/httpd.conf

COPY apache.conf /etc/apache2/conf.d/zz-singularite.conf
COPY php.ini     /etc/php83/conf.d/99-singularite.ini
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod 755 /usr/local/bin/entrypoint.sh

WORKDIR /var/www/singularite
EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["httpd", "-DFOREGROUND"]
