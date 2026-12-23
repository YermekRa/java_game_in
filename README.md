# Основы Java в виде игры

Игра показывает, что происходит внутри Java. Готов первый уровень, про `HashMap`: игрок сам раскладывает пары по бакетам, разбирает коллизии, расширяет таблицу и ищет значения. После уровня есть песочница со своими ключами.

Сервер на PHP 8.1+, база MariaDB. Правила игры и проверка ответов на PHP, браузерный JavaScript только рисует и анимирует. Внешних библиотек нет.

## Запуск

С Docker:

```
docker compose up --build
```

Без Docker, если PHP (с `pdo_mysql` и `mbstring`) и MariaDB уже стоят. Сначала в консоли MariaDB:

```sql
CREATE DATABASE java_game CHARACTER SET utf8mb4;
CREATE USER 'java_game'@'localhost' IDENTIFIED BY 'java_game';
GRANT ALL ON java_game.* TO 'java_game'@'localhost';
```

Затем:

```
php bin/migrate.php
php -S localhost:8000 -t public
```

Игра откроется на http://localhost:8000. Другие параметры базы задаются переменными `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. Перед публикацией в интернете смените пароль.

## Где что лежит

- `src/JavaHashMap.php`: модель `java.util.HashMap`
- `src/HashMapLevel.php`: шаги, тексты и ответы уровня
- `src/Sandbox.php`: песочница
- `src/Progress.php`: прогресс игрока в MariaDB
- `public/`: страница, API, стили и анимации
- `sql/schema.sql`: таблицы

## Тесты

```
php tests/run.php
```

Тест сверяет модель с раскладкой настоящего `java.util.HashMap`, записанной в `tests/reference.txt`. Как её обновить, написано в `tests/JavaReference.java`.
