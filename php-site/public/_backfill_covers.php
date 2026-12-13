<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = app_db();
$rows = $pdo->query(
    "SELECT id, url FROM playlists
     WHERE (cover_url = '' OR cover_url IS NULL)
       AND url LIKE 'https://%'"
)->fetchAll();

$fixed = 0;
$failed = 0;
foreach ($rows as $row) {
    $cover = auto_cover_from_url((string) $row['url']);
    if ($cover !== null) {
        $pdo->prepare('UPDATE playlists SET cover_url = ? WHERE id = ?')
            ->execute([$cover, (int) $row['id']]);
        $fixed++;
        echo "OK #{$row['id']}\n";
    } else {
        $failed++;
        echo "FAIL #{$row['id']}: {$row['url']}\n";
    }
    usleep(300_000); // 0.3 сек — вежливо к API
}
echo "\nГотово. Обновлено: {$fixed}, не удалось: {$failed}\n";