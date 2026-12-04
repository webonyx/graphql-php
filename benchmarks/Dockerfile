FROM php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13

RUN apt-get update \
  && apt-get install --yes --no-install-recommends \
    git \
    libonig-dev \
    unzip \
  && docker-php-ext-install mbstring \
  && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer

WORKDIR /app/benchmarks
