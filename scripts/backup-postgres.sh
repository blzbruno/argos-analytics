#!/usr/bin/env bash
#
# Gera um dump do banco PostgreSQL de tracking (tabela events particionada) usando as
# credenciais PG_DB_* de App/Config.php.
#
# Uso:
#   ./scripts/backup-postgres.sh              # salva em ./backups/
#   ./scripts/backup-postgres.sh /outro/dir   # salva no diretório informado
#
# Formato: custom do pg_dump (-Fc), já comprimido. Para restaurar:
#   pg_restore -h HOST -p PORTA -U USUARIO -d BANCO --clean --if-exists --no-owner ARQUIVO.dump
#
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CONFIG="$ROOT/App/Config.php"
DEST="${1:-$ROOT/backups}"

config_const() {
    php -r 'require $argv[1]; echo constant("App\\Config::" . $argv[2]);' "$CONFIG" "$1"
}

PG_HOST="$(config_const PG_DB_HOST)"
PG_PORT="$(config_const PG_DB_PORT)"
PG_NAME="$(config_const PG_DB_NAME)"
PG_USER="$(config_const PG_DB_USER)"
export PGPASSWORD="$(config_const PG_DB_PASSWORD)"

mkdir -p "$DEST"
FILE="$DEST/${PG_NAME}_$(date +%Y%m%d_%H%M%S).dump"

echo "Gerando dump de ${PG_NAME}@${PG_HOST}:${PG_PORT} em ${FILE}..."

pg_dump \
    --host="$PG_HOST" \
    --port="$PG_PORT" \
    --username="$PG_USER" \
    --dbname="$PG_NAME" \
    --format=custom \
    --no-password \
    --file="$FILE.tmp"

mv "$FILE.tmp" "$FILE"

# Valida que o arquivo é um dump legível antes de declarar sucesso
pg_restore --list "$FILE" > /dev/null

echo "OK: $FILE ($(du -h "$FILE" | cut -f1))"
