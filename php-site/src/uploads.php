<?php
declare(strict_types=1);

const COVER_MAX_BYTES = 5 * 1024 * 1024;
const COVER_ALLOWED_MIME_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

function cover_directory(): string
{
    return dirname(__DIR__) . '/public/uploads/covers';
}

function ensure_cover_directory(): void
{
    $directory = cover_directory();
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Не удалось создать папку для обложек.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('У сервера нет прав записи в папку uploads/covers.');
    }
}

function handle_cover_upload(array $file): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'Файл больше лимита загрузки на сервере.',
            UPLOAD_ERR_FORM_SIZE => 'Файл больше лимита формы.',
            UPLOAD_ERR_PARTIAL => 'Загрузка файла прервалась.',
            UPLOAD_ERR_NO_TMP_DIR => 'На сервере не настроена временная папка.',
            UPLOAD_ERR_CANT_WRITE => 'Сервер не смог записать файл.',
            UPLOAD_ERR_EXTENSION => 'Загрузка запрещена настройками PHP.',
        ];
        throw new RuntimeException($messages[$error] ?? 'Не удалось загрузить файл.');
    }

    $temporaryPath = $file['tmp_name'] ?? '';
    $size = filter_var($file['size'] ?? null, FILTER_VALIDATE_INT);
    if (!is_string($temporaryPath) || $temporaryPath === '' || $size === false || $size < 1 || $size > COVER_MAX_BYTES) {
        throw new RuntimeException('Выбери изображение размером не более 5 МБ.');
    }
    if (!is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('Не удалось проверить загруженный файл.');
    }

    $image = @getimagesize($temporaryPath);
    if ($image === false || !isset(COVER_ALLOWED_MIME_TYPES[$image['mime'] ?? ''])) {
        throw new RuntimeException('Разрешены только настоящие изображения JPG, PNG, WebP или GIF.');
    }
    $width = (int) ($image[0] ?? 0);
    $height = (int) ($image[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 6000 || $height > 6000 || $width * $height > 25000000) {
        throw new RuntimeException('Размеры изображения слишком большие. Максимум — 6000 × 6000 пикселей.');
    }

    ensure_cover_directory();
    $filename = bin2hex(random_bytes(16)) . '.' . COVER_ALLOWED_MIME_TYPES[$image['mime']];
    if (!move_uploaded_file($temporaryPath, cover_directory() . '/' . $filename)) {
        throw new RuntimeException('Не удалось сохранить обложку. Проверь права папки uploads/covers.');
    }
    @chmod(cover_directory() . '/' . $filename, 0644);

    return '/uploads/covers/' . $filename;
}

function delete_cover(?string $url): void
{
    if (!is_string($url) || preg_match('~^/uploads/covers/[a-f0-9]{32}\.(?:jpg|png|webp|gif)$~D', $url) !== 1) {
        return;
    }

    $path = cover_directory() . '/' . basename($url);
    if (is_file($path)) {
        @unlink($path);
    }
}
