#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKEND_DIR="$ROOT_DIR/jardin-sonore-backend"
DEPLOY_ENV_FILE="$ROOT_DIR/.env.deploy.local"
RUN_MIGRATIONS_OVERRIDE="${CPANEL_BACKEND_RUN_MIGRATIONS:-}"

if [[ -f "$DEPLOY_ENV_FILE" ]]; then
  set -a
  # shellcheck source=/dev/null
  source "$DEPLOY_ENV_FILE"
  set +a
fi

if [[ -n "$RUN_MIGRATIONS_OVERRIDE" ]]; then
  CPANEL_BACKEND_RUN_MIGRATIONS="$RUN_MIGRATIONS_OVERRIDE"
fi

: "${CPANEL_SSH_HOST:?Missing CPANEL_SSH_HOST. Set it in .env.deploy.local or in the shell environment.}"
: "${CPANEL_SSH_USER:?Missing CPANEL_SSH_USER. Set it in .env.deploy.local or in the shell environment.}"
: "${CPANEL_SSH_PORT:=22}"
: "${CPANEL_BACKEND_PATH:?Missing CPANEL_BACKEND_PATH. Set it in .env.deploy.local or in the shell environment.}"
: "${CPANEL_PHP_BIN:=php}"
: "${CPANEL_COMPOSER_BIN:=composer}"
: "${CPANEL_PORTAL_PUBLIC_URL:=${CPANEL_PUBLIC_SITE_URL:-https://jardin-sonore.fr}}"
: "${CPANEL_BACKEND_RUN_MIGRATIONS:=1}"
: "${CPANEL_BACKEND_STOP_MESSENGER_WORKERS:=1}"

SSH_KEY_OPTION=()
if [[ -n "${CPANEL_SSH_KEY:-}" ]]; then
  SSH_KEY_OPTION=(-i "$CPANEL_SSH_KEY")
fi

SSH_COMMAND=(ssh -p "$CPANEL_SSH_PORT" "${SSH_KEY_OPTION[@]}")
REMOTE="$CPANEL_SSH_USER@$CPANEL_SSH_HOST"

cd "$BACKEND_DIR"

composer validate --strict

if ! "${SSH_COMMAND[@]}" "$REMOTE" 'crontab -l' | bash "$ROOT_DIR/scripts/check-email-worker-cron.sh" "$CPANEL_BACKEND_PATH"; then
  printf '%s\n' 'Deployment stopped: configure dedicated async and emails cron workers with separate flock locks before deploying. See jardin-sonore-backend/docs/mailing.md.' >&2
  exit 1
fi

"${SSH_COMMAND[@]}" "$REMOTE" "mkdir -p '$CPANEL_BACKEND_PATH'"

rsync -az --delete \
  -e "${SSH_COMMAND[*]}" \
  --exclude '.env.local' \
  --exclude '.env.*.local' \
  --exclude 'public/assets/' \
  --exclude 'public/uploads/' \
  --exclude 'var/' \
  --exclude 'vendor/' \
  --exclude '.php-cs-fixer.cache' \
  --exclude 'data/' \
  "$BACKEND_DIR/" \
  "$REMOTE:$CPANEL_BACKEND_PATH/"

REMOTE_COMMANDS=(
  "set -euo pipefail"
  "cd '$CPANEL_BACKEND_PATH'"
  "if grep -q '^PORTAL_PUBLIC_URL=' .env.local; then sed -i 's|^PORTAL_PUBLIC_URL=.*|PORTAL_PUBLIC_URL=$CPANEL_PORTAL_PUBLIC_URL|' .env.local; else printf '%s\\n' 'PORTAL_PUBLIC_URL=$CPANEL_PORTAL_PUBLIC_URL' >> .env.local; fi"
  "mkdir -p '$CPANEL_BACKEND_PATH/public/uploads/media/resources' '$CPANEL_BACKEND_PATH/public/uploads/media/images' '$CPANEL_BACKEND_PATH/public/uploads/session/recommendations' '$CPANEL_BACKEND_PATH/public/uploads/mailing/banners' '$CPANEL_BACKEND_PATH/public/uploads/mailing/content' '$CPANEL_BACKEND_PATH/public/uploads/mailing/recommendations'"
  "chmod -R ug+rwX '$CPANEL_BACKEND_PATH/public/uploads'"
  "mkdir -p var/log"
  "chmod ug+rwX var/log"
  'if [[ -d var/cache/prod ]]; then mv var/cache/prod "var/cache/prod.previous.$(date +%s)"; fi'
  "$CPANEL_COMPOSER_BIN install --no-dev --prefer-dist --no-interaction --optimize-autoloader"
  "$CPANEL_PHP_BIN bin/console asset-map:compile --env=prod --no-debug"
)

if [[ "$CPANEL_BACKEND_RUN_MIGRATIONS" == "1" ]]; then
  REMOTE_COMMANDS+=("$CPANEL_PHP_BIN bin/console doctrine:migrations:migrate --no-interaction --env=prod --no-debug")
fi

REMOTE_COMMANDS+=(
  "$CPANEL_PHP_BIN bin/console cache:clear --env=prod --no-debug"
)

if [[ "$CPANEL_BACKEND_STOP_MESSENGER_WORKERS" == "1" ]]; then
  REMOTE_COMMANDS+=("$CPANEL_PHP_BIN bin/console messenger:stop-workers --env=prod --no-debug")
fi

"${SSH_COMMAND[@]}" "$REMOTE" "$(printf '%s && ' "${REMOTE_COMMANDS[@]}") true"

printf 'Backend deployed to %s:%s\n' "$REMOTE" "$CPANEL_BACKEND_PATH"
