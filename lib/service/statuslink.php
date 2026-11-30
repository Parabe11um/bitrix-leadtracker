<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\SiteTable;

/**
 * Формирование абсолютной технической ссылки.
 *
 * HTTP_HOST и другие входящие заголовки не используются.
 */
final class StatusLink
{
    public const MODULE_ID = 'romb.leadtracker';

    public const URL_PREFIX = '/lead/';

    /**
     * Получение базового URL из доверенной конфигурации.
     */
    public static function getBaseUrl(): string
    {
        $baseUrl = trim(
            Option::get(
                self::MODULE_ID,
                'base_url',
                ''
            )
        );

        if ($baseUrl === '') {
            $site = SiteTable::getList([
                'select' => [
                    'LID',
                    'SERVER_NAME',
                ],
                'filter' => [
                    '=ACTIVE' => 'Y',
                    '=DEF' => 'Y',
                ],
                'limit' => 1,
            ])->fetch();

            $serverName = trim(
                (string) ($site['SERVER_NAME'] ?? '')
            );

            if ($serverName === '') {
                $serverName = trim(
                    Option::get(
                        'main',
                        'server_name',
                        ''
                    )
                );
            }

            if ($serverName === '') {
                throw new \RuntimeException(
                    'Site base URL is not configured.'
                );
            }

            $baseUrl = 'https://' . $serverName;
        }

        $baseUrl = rtrim($baseUrl, '/');

        $parts = parse_url($baseUrl);

        if (
            $parts === false
            || !in_array(
                strtolower($parts['scheme'] ?? ''),
                ['http', 'https'],
                true
            )
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || !empty($parts['path'])
            || filter_var(
                $baseUrl,
                FILTER_VALIDATE_URL
            ) === false
        ) {
            throw new \RuntimeException(
                'Invalid site base URL.'
            );
        }

        return $baseUrl;
    }

    public static function build(string $code): string
    {
        if (!StatusService::isValidCode($code)) {
            throw new \InvalidArgumentException(
                'Invalid lead code.'
            );
        }

        return self::getBaseUrl()
            . self::URL_PREFIX
            . $code;
    }
}
