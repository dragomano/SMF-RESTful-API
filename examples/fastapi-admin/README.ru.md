# Управление форумом SMF через FastAPI и Vue

[English version](README.md)

Пример запускает в Docker форум SMF 2.1.8 с модом RESTful API и панель на
Python, FastAPI и Vue 3. Он использует те же сервисы форума и демо-данные,
что и [MoonShine](../moonshine-admin/README.ru.md), в отдельном проекте
Compose со своими томами БД и форума.

В панели можно просматривать, создавать, редактировать и удалять
пользователей, группы, категории, разделы и темы. Порядок категорий и
соседних разделов можно менять перетаскиванием или стрелками. По умолчанию
панель открывается на английском. Переключатель на экране входа и в верхней
панели позволяет выбрать русский язык. Браузер запоминает выбор.

В меню **Оформление** можно выбрать системную, тёмную или светлую тему и
настроить цвет акцента. Настройки сохраняются в браузере.

В формах тем SCEditor открывается в визуальном режиме. Кнопка
**Показать код** переключает редактор на исходный BBCode.

![Панель FastAPI и Vue с данными форума SMF](preview.png)

## Документация API

Документация API панели доступна в [Swagger UI](http://localhost:8180/docs)
и [ReDoc](http://localhost:8180/redoc). Пункт **Документация API** в боковом
меню открывает Swagger UI. Перед проверкой запросов к ресурсам войдите в
[панель](http://localhost:8180/).

![Swagger UI со списком маршрутов сессии и ресурсов](swagger-ui.png)

## Запуск

1. Используйте Docker Compose 2.24.4 или новее. Из корня репозитория
   перейдите в `examples/fastapi-admin`.
2. Сохраните официальный архив [SMF](https://download.simplemachines.org/)
   `smf_2-1-8_install.zip` в [../moonshine-admin/dockerfiles/downloads/](../moonshine-admin/dockerfiles/downloads/).
   Если архив уже скачан для MoonShine, используйте его.
3. Скопируйте `.env.example` в `.env` и проверьте порты и пароли.
4. Соберите мод из текущего `src/` и запустите сервисы:

   ```sh
   docker compose run --rm mod-build
   docker compose up -d --build --wait
   ```

5. Откройте [панель Vue](http://localhost:8180/) с паролем из
   `PANEL_PASSWORD` (по умолчанию `change-me`). Войдите в
   [форум SMF](https://localhost:8543/) как `Test` с паролем `test`.
   Форум использует самоподписанный сертификат, как в примере MoonShine.

FastAPI отдаёт собранный интерфейс Vue и отправляет запросы к SMF по адресу
`http://nginx:8081/api/v1/`. Ключ форума передаётся из Python в заголовке
Bearer. Браузер использует HTTP-only cookie сессии панели. Форум и панель
доступны только с локального компьютера.

`docker compose ps` показывает состояние сервисов. Маршрут `/health`
проверяет ответ форума на запрос к REST API. Логи запуска доступны через
`docker compose logs panel nginx php db`.

`docker compose down` останавливает сервисы с сохранением томов. Начальный
API-ключ загружается при создании базы. Чтобы сменить ключ действующего
форума, создайте его в SMF, обновите `SMF_API_KEY` в `.env` и пересоздайте
контейнер панели.

Чтобы применить изменения из `src/` в существующем томе форума, выполните
из `examples/fastapi-admin`:

```sh
docker compose run --rm mod-build
docker compose cp ../moonshine-admin/dockerfiles/downloads/smf_restful_api.zip php:/var/www/html/Packages/smf_restful_api.zip
docker compose exec php sh -c 'unzip -q -o /var/www/html/Packages/smf_restful_api.zip -d /var/www/html'
```
