## Автотесты

Тесты лежат в `shared/homeless/tests` и написаны на PHPUnit с тестовым клиентом Symfony: запросы идут прямо в приложение, без браузера и веб-сервера.

Сейчас тесты проверяют:

* без входа открываются только страницы входа, сброса пароля и версии, а остальные перенаправляют на `/login`;
* вход через форму: верный пароль, неверный пароль, несуществующий пользователь, выход;
* основные страницы и разделы админки открываются у суперадмина без ошибок;
* обычный сотрудник открывает рабочие страницы, но получает 403 в настройках;
* карточка клиента и все ее разделы (документы, файлы, сервисные планы, справки и т. д.).

Тесты идут автоматически в GitHub Actions на каждый PR и push в `master` (workflow `CI: Tests`).

### Тестовая база данных

Тестам нужен MySQL 8. Перед запуском тестов `tests/bootstrap.php` сам создает базу `homeless_test`, если ее нет, и накатывает все миграции. Миграции добавляют справочники и пользователя `admin`, которого используют тесты.

Каждый тест выполняется в транзакции, которая после теста откатывается, поэтому данные из тестов в базе не остаются.

Имя базы всегда `homeless_test`, даже если в окружении задан другой `DB_NAME`: так тесты не могут случайно попасть в рабочую базу. Если имя базы не заканчивается на `_test`, тесты не запустятся.

> Не используйте в тестах реальные данные клиентов и сотрудников: только выдуманные.

### Запуск в Docker (локальное окружение из `docker-compose-dev.yml`)

Тестам нужен пользователь MySQL с правом создать базу `homeless_test`, поэтому подключаемся под `root`. `$MYSQL_ROOT_PASSWORD` подставится из файла `.env`, если он загружен в текущий shell (например, `set -a; . ./.env; set +a`); иначе подставьте пароль вручную.

```shell
# один раз: установить зависимости вместе с dev-пакетами
docker-compose -f docker-compose-dev.yml exec php composer install

# запуск всех тестов
docker-compose -f docker-compose-dev.yml exec \
    -e DB_USER=root -e DB_PASSWORD="$MYSQL_ROOT_PASSWORD" \
    php bin/phpunit
```

### Запуск без Docker

Нужны PHP 8.3+ с расширениями `intl`, `pdo_mysql`, `gd`, `zip`, `bcmath`, `mbstring`, `xml` и запущенный MySQL 8.

```shell
cd shared/homeless
composer install

# по умолчанию тесты подключаются к 127.0.0.1:3306 под root без пароля;
# другие параметры задаются переменными окружения
DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASSWORD=secret bin/phpunit
```

### Полезные команды

```shell
# только один класс или один тест
bin/phpunit --filter LoginTest
bin/phpunit --filter testLoginWithWrongPassword

# не проверять миграции перед запуском (быстрее, если база уже подготовлена)
MKS_TEST_SKIP_DB_SETUP=1 bin/phpunit

# пересоздать тестовую базу с нуля: удалить ее, при следующем запуске она создастся заново
mysql -uroot -p -e 'DROP DATABASE homeless_test'
```

Первый запуск на пустой базе занимает примерно полминуты из-за миграций, следующие — около 20 секунд.

### Как добавить тест

1. Создайте класс в `shared/homeless/tests/Functional`, унаследуйте его от `AppWebTestCase`.
2. Для входа используйте `$this->loginAsAdmin()` (суперадмин) или `$this->loginAsEmployee()` (обычный сотрудник).
3. Тестовые данные создавайте через хелперы `createUser()` и `createClientRecord()` или `persist()` **до** входа в систему.

```php
<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Functional;

final class MyPageTest extends AppWebTestCase
{
    public function testPageOpens(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/app/my-clients');

        self::assertResponseIsSuccessful();
    }
}
```
