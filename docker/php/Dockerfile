# PHP 8系 (8.2) の FPM イメージをベースにする
FROM php:8.2-fpm-alpine

RUN apk add --no-cache \
	build-base \
	$PHPIZE_DEPS \
	freetype-dev \
	libjpeg-turbo-dev \
	libpng-dev \
	libzip-dev \
	oniguruma-dev
# Laravel に必要な PHP 拡張機能をインストール
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl gd zip

# Composer (PHPのパッケージ管理ツール) をインストール
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# 作業ディレクトリ
WORKDIR /var/www/html

COPY src/. /var/www/html/
