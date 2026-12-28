# Пролив

Бронирование мест на рейсы Керчь — Тамань: кабинет пассажира, рабочее место сотрудника (`/staff/easyadmin`) и панель администратора (`/admin`).

Symfony 8.2, PHP 8.4, PostgreSQL 16, React 19 (сборка esbuild).

## Запуск на компьютере

Нужны PHP 8.4.1+ (pdo_pgsql, gd, intl), Composer, Symfony CLI, Node.js и PostgreSQL 16 либо Docker.

База называется `parom`. Если PostgreSQL стоит на компьютере, создайте её один раз:

```bash
psql -h 127.0.0.1 -U postgres -c "CREATE ROLE parom LOGIN PASSWORD 'parom'" -c "CREATE DATABASE parom OWNER parom"
```

С Docker вместо этого выполните `docker compose up -d`: база создастся сама. Порт 5432 при этом должен быть свободен.

Дальше:

```bash
composer install
npm ci && npm run build

bin/console doctrine:migrations:migrate -n
bin/console app:install        # настройки, транспорт, расписание на 90 дней
bin/console lexik:jwt:generate-keypair --skip-if-exists   # ключи токенов REST API
bin/console app:user name@example.ru --role=owner         # первый владелец, пароль спросит сама

symfony serve --no-tls --port=8010
```

Вместо миграций и `app:install` можно загрузить в пустую базу копию тестового сервера со всеми таблицами. Адреса пассажиров в ней тестовые:

```bash
gunzip -c database/parom.sql.gz | psql -h 127.0.0.1 -U parom -d parom
```

Команды `bin/console` запускайте на PHP 8.4. Если по умолчанию стоит другая версия: `symfony console ...`.

`symfony serve` сам запускает фоновый обработчик. Обработчик снимает просроченные резервы, каждую ночь дополняет расписание, отправляет письма, в 18:00 напоминает о завтрашних рейсах и удаляет почту из старых билетов:

```bash
bin/console messenger:consume async scheduler_default   # отдельный запуск
```

## Настройки

Значения по умолчанию лежат в `.env`, свои укажите в `.env.local`.

| Переменная | Назначение |
|---|---|
| `DATABASE_URL` | Подключение к PostgreSQL |
| `MAILER_DSN` | SMTP. При `null://null` письма не отправляются |
| `MAIL_FROM` | Адрес отправителя |
| `APP_DEMO` | `1`: тестовый режим, код входа виден на экране, билеты помечены «ДЕМО». Для рабочего сервера `0` |
| `API_DOC` | `1`: открыть описание API по адресу `/api/doc` |
| `STAFF_SECRET`, `ADMIN_SECRET` | Пароли тестовой записи `admin@admin.ru` для панели персонала и `/admin`. Действуют только при `APP_DEMO=1` |
| `DEFAULT_URI` | Адрес сайта для ссылок в письмах |
| `SMARTCAPTCHA_CLIENT_KEY`, `SMARTCAPTCHA_SERVER_KEY` | Ключи Yandex SmartCaptcha. Без них показываем картинку с цифрами |
| `TICKET_RETENTION_DAYS` | Через сколько дней после рейса удаляем почту пассажира из билета, по умолчанию 365 |
| `NO_SHOW_MINUTES` | Через сколько минут после отправления сотрудник может отметить неявку, по умолчанию 120 |
| `JWT_PASSPHRASE` | Пароль закрытого ключа токенов, может быть пустым |
| `APP_SECRET` | Секрет приложения, на рабочем сервере обязателен |
| `TRUSTED_PROXIES` | Адреса прокси перед приложением, по умолчанию частные сети. Прокси должен передавать `X-Forwarded-Proto` |

### Вход

Пассажиры лежат в таблице `client`, сотрудники в `user`. Сеанс и токен действуют 1 час.

| | Тестовый режим, `APP_DEMO=1` | Рабочий режим, `APP_DEMO=0` |
|---|---|---|
| Пассажир | тестовый адрес назначает страница, код виден на экране | своя почта, код из письма |
| Сотрудник | `admin@admin.ru` и пароль кабинета | почта и пароль |
| Администратор, владелец | `admin@admin.ru` и пароль кабинета | почта и пароль, затем код из письма |

После 5 ошибок в пароле вход закрыт на 15 минут. На одну почту уходит не больше 5 кодов в час (число меняется в EasyAdmin, раздел «Лимиты»), на один код даём 5 попыток. Пароль сотруднику задаёт администратор в EasyAdmin, в разделе «Сотрудники», владельцу и в запасном случае: `bin/console app:user`.

Без `MAILER_DSN` в рабочем режиме войдёт только сотрудник: пассажиру и администратору нужен код из письма. На компьютере пароли тестовой записи лежат в `.env.dev`, свои укажите в `.env.dev.local`.

## Устройство

| Папка | Содержимое |
|---|---|
| `src/Controller` | Страницы, экраны EasyAdmin и вход сотрудника |
| `src/Api` | Разбор запроса, права на действия, ответ для интерфейса |
| `src/Rest` | REST API `/api/v1` для сайта, панели `/admin` и внешних программ |
| `src/Service` | Бронирование, резервы, расписание, лимиты, вход |
| `src/Entity`, `src/Migrations` | Таблицы PostgreSQL |
| `assets` | Интерфейс на React: запросы к API в `api`, сайт в `site`, окна билета в `dialogs`, разделы кабинета в `cabinet`, общие компоненты в `ui` |

Сайт `/` работает через REST API (`assets/api/rest.js`). Токен страница хранит в `localStorage` один час, выход завершает сеансы на всех устройствах.

Окна сайта имеют адреса: `/login`, `/tickets`, `/tickets/{номер}`, `/tickets/{номер}/move`, `/tickets/{номер}/cancel` (`assets/lib/address.js`). Все они отдают одну страницу.

Панель `/admin` работает через `/api/v1/admin` (`assets/api/admin.js`). Вход хранится в куке, которую скрипты страницы прочитать не могут. Правила и блокировки у сайта и панели общие (`src/Api/ApiHandler.php`).

### EasyAdmin

Administrators and owners can open `/admin/easyadmin` and sign in through `/admin` with a password and an email code. Staff work in EasyAdmin at `/staff/easyadmin` and sign in at `/staff/easyadmin-login` with a password. The staff EasyAdmin panel shows departures and tickets of the assignment, the holds of that employee, and QR-контроль. Staff can move a ticket, mark an absence, resend a letter, request a hold and release their own hold. Ticket issuing and reports are available only in `/admin`.

The Employees section lists staff accounts. An administrator can add a user, change the role and the password, and mark a user as deleted. An administrator can block another administrator or a staff account, and can unblock any blocked account. A blocked or deleted user stays in the list and cannot sign in. The list shows active users first. Only the owner can assign the administrator role. The owner account cannot be changed in the panel. An administrator cannot block their own account.

The EasyAdmin menu uses the same names as `/admin` where both panels have the item: Schedule, Vehicles, Schedule templates, Limits and Staff. Directories stay grouped: transport types, directions and boarding points. Slots stay as a separate item. QR-контроль in EasyAdmin uses the same boarding check as `/admin`.

An administrator can add a type and change its name, slug, icon, visibility and day limit. The icon is an image file in `public/transport_type`. A hidden type stays in the table and in staff lists. The type card shows its boarding points and vehicles. An administrator can add a direction and change its origin, destination and priority. The direction name is built from those two places. The direction card shows boarding points and vehicles. The admin list and the site show directions from the higher priority to the lower one. An administrator can add a boarding point and change its direction, transport type, place, parking and photo links. A vehicle has a code, a name, a transport type, a capacity, directions, duration, preparation time, a day limit and a pause flag. A type, a direction, a boarding point or a vehicle used by trips cannot be deleted from the panel.

The Schedule item lists departures. The list shows free seats and held seats of each departure, the same numbers as `/admin`. A departure card shows tickets and seat holds. On an existing departure the direction and the transport type are read-only. The date and the time can change. A slot, a template and a limit rule can be added and changed. An empty direction or transport on a limit rule means every direction or every type.

An administrator can set the assignment of a staff account: direction, transport type, boarding point and departure. An empty value means no limit.

The Site section lists contacts. An administrator can add a contact, change its type, value, hours, places and order, and delete a contact. A disabled contact stays in the list and is hidden on the site. The site shows at most 50 contacts.

The Site section also lists trip steps. An administrator can add a step, change its text, icon and order, and delete a step. A disabled step stays in the list and is hidden on the site. The site shows at most 50 steps.

The Site section also lists content blocks. The four places are fixed: the hero, the booking note, the steps heading and the boarding heading. An administrator can change the title, the text and the enabled flag. A disabled block stays in the list and is hidden on the site.

The Site section also lists announcements. An administrator can add an announcement, change its text and display window, and delete an announcement. The end must be later than the start. Times in the form are Moscow time. A disabled announcement stays in the list and is hidden on the site. The site shows at most 50 announcements.

The Site section also lists questions and answers. An administrator can add a question, change its text, answer and order, and delete a question. A disabled question stays in the list and is hidden on the site. The site shows at most 50 questions. While the list is empty, the site hides the section.

The Site section also lists documents. The two positions are fixed: the terms of use and the personal data policy. An administrator can change the name and upload a PDF up to 240 KB. A new file increases the version and changes the site link to `/documents/{position}/{version}.pdf`.

The Settings item edits the single settings row. An administrator can change the site title and description, the mail intro and signature, the ticket title, the ticket sources and the booking limits. The limits include tickets per email on one departure and tickets per email per day. A limit that no longer covers sold seats or holds is rejected. Saving limits also resets the expiry of open holds.

The Notification subjects item lists the email kinds. The kind is read-only. An administrator can change the subject of a letter. A subject cannot be empty and cannot be longer than 200 characters.

The Tickets item lists tickets. Ticket fields are read-only. An administrator can search by ticket number and email. From the list and the ticket card an administrator can send the letter again, move the ticket to another departure of the same direction, offer a move, mark a no-show, cancel a valid ticket and undo boarding. A new ticket is not issued in this section.

The Seat holds item lists employee seat holds. Hold fields are read-only. An administrator can filter holds by status, including holds waiting for approval. From the list and the hold card an administrator can approve or reject a pending request, revoke a pending request and release an active hold. A new hold is not requested in this section. Seat checks stay in the hold service.

The Notifications item lists the mail queue. An administrator can open a letter record and filter the list by kind and status. The list is read-only: a letter is not sent again from this section. Times are Moscow time.

The Action log item lists audit records. An administrator can open a record and search or filter by actor and operation. The list is read-only. Times are Moscow time. Operation names stay as stored, for example `approve` or `releaseHold`.

```bash
symfony console app:user admin@example.org --role=ADMIN
symfony console app:user staff@example.org --role=STAFF
```

The command asks for a password. Press Enter to generate one. For an existing email, the command changes the role and password and revokes active sessions.

### REST API и Swagger

- Swagger: `/api/doc`, описание OpenAPI: `/api/doc.json`. Открыты только при `API_DOC=1`.
- Адреса начинаются с `/api/v1`. Код лежит в `src/Rest`: `Controller`, `Input` (запросы), `Output` (ответы).
- Вход: `POST /captcha`, `POST /auth/code`, затем `POST /auth/code/login`. Полученный `token` передают в заголовке `Authorization: Bearer ...`.
- Администратор: адреса `/api/v1/admin/...`, вход по паролю и коду, сеанс в куке. Операций сотрудника в API нет, он работает в EasyAdmin.
- Заголовок `Idempotency-Key` (UUID) защищает от повторного выполнения. Повторное бронирование вернёт тот же билет, остальные повторы ответят 204.
- Ошибки: 401 нужен вход, 403 нет прав, 409 отказ по правилам, 422 неверные поля.

### Данные

| Область | Таблицы |
|---|---|
| Справочники | `direction`, `transport_type`, `boarding_point`, `notification_template` |
| Расписание | `vehicle`, `vehicle_direction`, `schedule_slot`, `schedule_template`, `departure` |
| Продажи | `ticket`, `occupied_seat`, `seat_hold`, `limit_rule`, `boarding_event` |
| Люди | `user`, `client`, `user_session`, `login_code`, `consent` |
| Тексты сайта | `contact`, `trip_step`, `content_block`, `announcement`, `faq_item`, `site_document` |
| Служебные | `settings`, `notification`, `audit_log`, `processed_operation`, `service_day`, `captcha_challenge` |

### Защита от продажи лишних мест

Суточные лимиты общие для многих рейсов, поэтому операции на одну дату выполняются по очереди (`src/Service/Transaction.php`), а на разные даты параллельно. Изменение расписания и лимитов ненадолго останавливает остальные операции. Повторную продажу места дополнительно запрещает первичный ключ таблицы `occupied_seat`.

### Расписание

Базовые отправления хранятся в `schedule_slot`, из них `ScheduleFiller` создаёт рейсы. Слоты, шаблоны, суда и отдельные рейсы правятся в EasyAdmin.

## Рабочий сервер

Проект на сервере лежит в git, обновляет его `deploy.sh`:

```bash
npm run build                                  # если меняли assets
git add -A && git commit && git push
./deploy.sh
```

С компьютера `deploy.sh` сам заходит на сервер. Ваш SSH-ключ должен быть на сервере, а адрес сервера в `~/.ssh/config` под именем `parom`:

```
Host parom
    HostName <адрес сервера>
    User root
    IdentityFile ~/.ssh/id_new
```

Без этой настройки укажите адрес в команде: `DEPLOY_HOST=root@<адрес сервера> ./deploy.sh`.

Скрипт забирает `main` через `git pull`, ставит зависимости (`composer install`), чистит кеш, делает копию базы, накатывает миграции и перезапускает PHP и фоновый обработчик. При ошибке останавливается.

- Собранный интерфейс `public/build` храним в git, поэтому Node.js серверу не нужен.
- Настройки сервера лежат в `.env.local`, ключи токенов в `config/jwt`. В git их нет, у каждого сервера они свои.
- Копии базы: `/root/backup-proliv`, десять последних.
- Корень сайта: `public/`. Обработчик `messenger:consume` работает как служба `proliv-worker`.
