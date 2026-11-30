<?php

declare(strict_types=1);

use Bitrix\Main\Loader;
use Romb\LeadTracker\Service\StatusService;

if (!defined('ROMB_LEADTRACKER_PUBLIC_ENTRY')) {
    http_response_code(404);
    exit;
}

/**
 * Формирование ответа без раскрытия данных заявки.
 */
function rombLeadTrackerResponse(
    int $status,
    string $title,
    string $message
): void {
    http_response_code($status);

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    header(
        "Content-Security-Policy: default-src 'none'; " .
        "style-src 'unsafe-inline'; frame-ancestors 'none'; " .
        "base-uri 'none'; form-action 'none'"
    );

    if ($status === 405) {
        header('Allow: GET');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') {
        exit;
    }

    $title = htmlspecialchars(
        $title,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $message = htmlspecialchars(
        $message,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $accent = match ($status) {
        200 => '#18794e',
        404 => '#b42318',
        default => '#475467',
    };

    echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            font-family: Arial, sans-serif;
            background: #f5f7fa;
            color: #17212b;
        }

        main {
            width: 100%;
            max-width: 520px;
            padding: 36px;
            background: #fff;
            border: 1px solid #e4e7ec;
            border-radius: 16px;
        }

        .brand {
            color: #667085;
            font-size: 13px;
            font-weight: 600;
            letter-spacing: 1px;
            margin-bottom: 24px;
        }

        h1 {
            margin: 0 0 16px;
            font-size: 26px;
            color: {$accent};
        }

        p {
            color: #475467;
            font-size: 16px;
            line-height: 1.6;
            margin: 0;
        }
    </style>
</head>
<body>
    <main>
        <div class="brand">ROMB LEADTRACKER</div>
        <h1>{$title}</h1>
        <p>{$message}</p>
    </main>
</body>
</html>
HTML;

    exit;
}

$requestUri = (string) (
    $_SERVER['REQUEST_URI'] ?? ''
);

$path = parse_url(
    $requestUri,
    PHP_URL_PATH
);

// Код извлекается исключительно из пути URL.
// Query string не может подменить код заявки.
if (
    !is_string($path)
    || preg_match(
        '#\A/lead/([A-Za-z0-9]{25})\z#',
        $path,
        $matches
    ) !== 1
) {
    rombLeadTrackerResponse(
        404,
        'Заявка не найдена',
        'Ссылка недействительна или содержит неверный код.'
    );
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    rombLeadTrackerResponse(
        405,
        'Метод не поддерживается',
        'Для обработки заявки необходимо открыть ссылку.'
    );
}

$code = $matches[1];

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);

$bufferLevel = ob_get_level();

ob_start();

try {
    require $_SERVER['DOCUMENT_ROOT']
        . '/bitrix/modules/main/include/prolog_before.php';

    if (!Loader::includeModule('romb.leadtracker')) {
        throw new RuntimeException(
            'LeadTracker module is unavailable.'
        );
    }

    $result = StatusService::markProcessed($code);

} catch (\Throwable $exception) {

    // Не записываем в PHP-журнал секретный CODE
    // или полный текст SQL-запроса.
    error_log(sprintf(
        '[romb.leadtracker] Status endpoint failed; ERROR=%s',
        get_class($exception)
    ));

    $result = 'ERROR';

} finally {
    while (ob_get_level() > $bufferLevel) {
        if (!ob_end_clean()) {
            break;
        }
    }
}

// При ошибке загрузки модуля класс StatusService
// может быть недоступен.
if ($result === 'ERROR') {
    rombLeadTrackerResponse(
        500,
        'Временная ошибка',
        'Не удалось обработать заявку. Попробуйте позже.'
    );
}

switch ($result) {
    case StatusService::PROCESSED:
        rombLeadTrackerResponse(
            200,
            'Заявка обработана',
            'Статус заявки успешно изменён.'
        );
        break;

    case StatusService::ALREADY_PROCESSED:
        rombLeadTrackerResponse(
            200,
            'Заявка уже обработана',
            'Эта заявка была обработана ранее.'
        );
        break;

    case StatusService::NOT_FOUND:
        rombLeadTrackerResponse(
            404,
            'Заявка не найдена',
            'Ссылка недействительна или заявка отсутствует.'
        );
        break;

    default:
        rombLeadTrackerResponse(
            500,
            'Временная ошибка',
            'Не удалось обработать заявку. Попробуйте позже.'
        );
}
