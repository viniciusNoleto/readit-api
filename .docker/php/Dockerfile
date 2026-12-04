# Versões fixas (atualizadas pelo Dependabot): o mesmo Dockerfile gera a mesma imagem amanhã.
# Imagem CLI: a API roda no Laravel Octane (RoadRunner), não no php-fpm. A fila, o Reverb e o scheduler usam a
# mesma imagem, então o PHP que serve a API é exatamente o que roda os processos de fundo e os testes no CI.
FROM php:8.5.12-cli

WORKDIR /var/www/html

# Dependências do sistema (só o necessário para Laravel + PostgreSQL + Redis)
RUN apt-get update && apt-get install -y \
    git \
    curl \
    unzip \
    zip \
    locales \
    locales-all \
    libzip-dev \
    libpq-dev \
    libonig-dev \
    libicu-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Extensões do PHP (opcache já vem embutido no PHP 8.5). `sockets`: conexão Bolt com o Neo4j;
# `pcntl`: testes de concorrência (fork) e sinais do Reverb e do worker da fila.
RUN docker-php-ext-install pdo pdo_pgsql pgsql zip mbstring bcmath intl pcntl sockets

# phpredis: fila, cache, rate limit e locks no Redis (`REDIS_CLIENT=phpredis`). Versão fixa; as perguntas
# do pecl (igbinary, lzf, zstd…) ficam no padrão (não).
ARG PHPREDIS_VERSION=6.3.0
RUN yes '' | pecl install redis-${PHPREDIS_VERSION} && docker-php-ext-enable redis

# Cobertura de testes, só quando pedida (`--build-arg INSTALL_PCOV=1`, usado pelo CI): a imagem de
# produção continua sem o pcov. Versão fixa, como o resto.
ARG INSTALL_PCOV=0
ARG PCOV_VERSION=1.0.12
RUN if [ "$INSTALL_PCOV" = "1" ]; then pecl install pcov-${PCOV_VERSION} && docker-php-ext-enable pcov; fi

# Composer
COPY --from=composer:2.10.3 /usr/bin/composer /usr/local/bin/composer

# RoadRunner: o servidor HTTP do Octane (`php artisan octane:start --server=roadrunner`). Binário fixo, da imagem
# oficial; o `octane:start` o encontra no PATH (sem download na subida do container).
COPY --from=ghcr.io/roadrunner-server/roadrunner:2025.1.15 /usr/bin/rr /usr/local/bin/rr

# Usuário com o mesmo uid/gid do host: arquivos criados pelo container (vendor, logs) continuam editáveis
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} www && useradd -u ${UID} -ms /bin/bash -g www www && chown -R www:www /var/www

ENV LC_ALL=pt_BR.UTF-8
ENV LANG=pt_BR.UTF-8
ENV LANGUAGE=pt_BR.UTF-8

USER www
RUN echo 'alias pa="php artisan "' >> ~/.bashrc

EXPOSE 8000

# A API (Octane + RoadRunner). Os containers `queue`, `reverb` e `scheduler` trocam o comando no compose.
# `--rpc-host=127.0.0.1`: sem ele, a RPC do RoadRunner (reset dos workers) escuta no mesmo endereço do HTTP
# (0.0.0.0) e qualquer container da rede poderia reiniciar os workers. `octane:reload` alcança o 127.0.0.1.
# `--max-requests`: cada worker é trocado por um novo depois de 500 requisições (memória que cresce devagar).
CMD ["php", "artisan", "octane:start", "--server=roadrunner", "--host=0.0.0.0", "--port=8000", "--rpc-host=127.0.0.1", "--workers=auto", "--max-requests=500"]
