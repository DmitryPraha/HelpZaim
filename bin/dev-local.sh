#!/bin/zsh

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
JAVA_HEALTH_URL="${JAVA_HEALTH_URL:-http://127.0.0.1:8080/api/v1/internal/health}"
DRY_RUN="${1:-}"
DEV_PHP_UPLOAD_MAX_FILESIZE="${DEV_PHP_UPLOAD_MAX_FILESIZE:-20M}"
DEV_PHP_POST_MAX_SIZE="${DEV_PHP_POST_MAX_SIZE:-512M}"
DEV_PHP_MAX_FILE_UPLOADS="${DEV_PHP_MAX_FILE_UPLOADS:-50}"
DEV_SERVER_HOST="${DEV_SERVER_HOST:-127.0.0.1}"
DEV_SERVER_PORT="${DEV_SERVER_PORT:-8000}"
PHP_SERVER_ROUTER="$ROOT_DIR/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

if [[ -x "/opt/homebrew/bin/mvn" ]]; then
  MVN_BIN="/opt/homebrew/bin/mvn"
elif [[ -x "/usr/local/bin/mvn" ]]; then
  MVN_BIN="/usr/local/bin/mvn"
else
  MVN_BIN="$(command -v mvn || true)"
fi

php_command="cd \"$ROOT_DIR/public\" && php -d upload_max_filesize=${DEV_PHP_UPLOAD_MAX_FILESIZE} -d post_max_size=${DEV_PHP_POST_MAX_SIZE} -d max_file_uploads=${DEV_PHP_MAX_FILE_UPLOADS} -S ${DEV_SERVER_HOST}:${DEV_SERVER_PORT} \"$PHP_SERVER_ROUTER\""
queue_command="php artisan queue:listen --tries=1 --timeout=0"
vite_command="npm run dev"
java_command="cd java-refund-service && ${MVN_BIN:-mvn} -DskipTests -Dspring-boot.run.profiles=bridge-local spring-boot:run"

typeset -a process_names
typeset -a process_colors
typeset -a process_commands

process_names+=("server")
process_colors+=("#93c5fd")
process_commands+=("$php_command")

process_names+=("queue")
process_colors+=("#fbbf24")
process_commands+=("$queue_command")

process_names+=("vite")
process_colors+=("#c4b5fd")
process_commands+=("$vite_command")

java_running="false"
if curl -fsS --max-time 2 "$JAVA_HEALTH_URL" >/dev/null 2>&1; then
  java_running="true"
else
  process_names+=("java")
  process_colors+=("#86efac")
  process_commands+=("$java_command")
fi

if [[ "$DRY_RUN" == "--dry-run" ]]; then
  echo "ROOT_DIR=$ROOT_DIR"
  echo "JAVA_HEALTH_URL=$JAVA_HEALTH_URL"
  echo "JAVA_ALREADY_RUNNING=$java_running"
  echo "DEV_PHP_UPLOAD_MAX_FILESIZE=$DEV_PHP_UPLOAD_MAX_FILESIZE"
  echo "DEV_PHP_POST_MAX_SIZE=$DEV_PHP_POST_MAX_SIZE"
  echo "DEV_PHP_MAX_FILE_UPLOADS=$DEV_PHP_MAX_FILE_UPLOADS"
  echo "DEV_SERVER_HOST=$DEV_SERVER_HOST"
  echo "DEV_SERVER_PORT=$DEV_SERVER_PORT"
  idx=1
  while [[ $idx -le ${#process_commands[@]} ]]; do
    echo "[$idx] ${process_names[$idx]} :: ${process_commands[$idx]}"
    idx=$((idx + 1))
  done
  exit 0
fi

cd "$ROOT_DIR"

echo "Starting local development stack..."
echo "Laravel:  http://${DEV_SERVER_HOST}:${DEV_SERVER_PORT}"
if [[ "$java_running" == "true" ]]; then
  echo "Java analysis service already отвечает: $JAVA_HEALTH_URL"
else
  echo "Java analysis service will be started automatically."
fi

exec npx concurrently \
  --kill-others \
  --names "${(j:,:)process_names}" \
  -c "${(j:,:)process_colors}" \
  "${process_commands[@]}"
