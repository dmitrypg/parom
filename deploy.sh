#!/bin/sh
# Обновление сайта из git: ставит то, что лежит в main на GitHub.
# С компьютера скрипт сам заходит на сервер. Адрес: DEPLOY_HOST, по умолчанию myrus из ~/.ssh/config.
set -eu
if ! id proliv >/dev/null 2>&1; then
  exec ssh "${DEPLOY_HOST:-myrus}" /var/www/proliv/deploy.sh
fi
[ "$(id -u)" = 0 ] || { echo "На сервере запускайте от root" >&2; exit 1; }
umask 027
cd "$(dirname "$(readlink -f "$0")")"

APP_USER=proliv
BACKUPS=/root/backup-proliv
console() { runuser -u "$APP_USER" -- php8.4 bin/console "$@" --no-interaction; }

# Всё в функции: git pull может заменить этот файл во время работы.
main() {
  exec 9>/run/lock/proliv-deploy.lock
  flock -n 9 || { echo "Обновление уже идёт" >&2; exit 1; }

  echo "== Код"
  git pull --ff-only

  echo "== Зависимости"
  COMPOSER_ALLOW_SUPERUSER=1 php8.4 "$(command -v composer)" install \
    --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts

  # Код доступен приложению только для чтения, посторонним закрыт. Писать можно только в var.
  install -d -m 750 var config/jwt
  chown -R "root:$APP_USER" .
  chown -R "$APP_USER:$APP_USER" var
  find . -path ./var -prune -o -path ./.git -prune -o -exec chmod u=rwX,g=rX,o= {} +
  chmod 700 .git

  echo "== Кеш"
  console cache:clear --quiet
  # Ключи токенов у каждого сервера свои и создаются один раз.
  php8.4 bin/console lexik:jwt:generate-keypair --skip-if-exists --quiet
  php8.4 bin/console assets:install public --quiet
  chown -R "root:$APP_USER" config/jwt public
  find config/jwt public -exec chmod u=rwX,g=rX,o= {} +
  chown -R "$APP_USER:$APP_USER" var

  echo "== Копия базы"
  install -d -m 700 "$BACKUPS"
  copy="$BACKUPS/parom-$(date +%F-%H%M%S).dump"
  runuser -u postgres -- pg_dump -Fc parom > "$copy"
  chmod 600 "$copy"
  # Храним десять последних копий.
  ls -1t "$BACKUPS"/parom-*.dump | tail -n +11 | xargs -r rm --

  echo "== Миграции"
  console doctrine:migrations:migrate --allow-no-migration

  echo "== Перезапуск"
  systemctl reload php8.4-fpm
  systemctl restart proliv-worker

  echo "Готово: $(git log -1 --format='%h %s')"
}

main "$@"
exit
