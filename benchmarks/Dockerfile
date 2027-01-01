FROM php:8.6-cli@sha256:a0db6ef9e38b73a8f87ea30c1797bbb7425f4213488c98d43a25d989916b0a50

RUN apt-get update \
  && apt-get install --yes --no-install-recommends \
    git \
    libonig-dev \
    unzip \
  && docker-php-ext-install mbstring \
  && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer

WORKDIR /app/benchmarks
