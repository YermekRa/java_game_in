<?php

declare(strict_types=1);

$asset = static fn (string $file): string => "assets/$file?v=" . filemtime(__DIR__ . "/assets/$file");
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HashMap изнутри</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="<?= $asset('style.css') ?>">
</head>
<body>
<header class="top">
    <h1>HashMap изнутри</h1>
    <nav class="tabs" aria-label="Режим">
        <button type="button" data-mode="level" aria-pressed="true">Уровень</button>
        <button type="button" data-mode="sandbox" aria-pressed="false">Песочница</button>
    </nav>
    <div class="progress" id="progress"></div>
</header>

<main>
    <section class="task" id="task" aria-live="polite"></section>

    <section class="board" aria-label="Таблица HashMap">
        <div class="stats" id="stats"></div>
        <div class="tray" id="tray"></div>
        <div class="buckets" id="buckets"></div>
    </section>

    <section class="code" id="code" aria-label="Код Java"></section>
</main>
<noscript>Для игры нужен JavaScript.</noscript>
<script type="module" src="<?= $asset('game.js') ?>"></script>
</body>
</html>
