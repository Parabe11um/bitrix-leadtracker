<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Service;

use Bitrix\Main\DB\SqlQueryException;
use Bitrix\Main\DB\SqlExpression;
use Romb\LeadTracker\ORM\LeadTable;

/**
 * Бизнес-логика регистрации заявок веб-форм.
 */
final class LeadService
{
    private const CODE_ALPHABET =
        '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    private const MAX_CODE_ATTEMPTS = 5;

    /**
     * Регистрация заявки.
     *
     * Повторная регистрация результата возвращает
     * идентификатор существующей заявки.
     */
    public static function register(
        int $webformId,
        int $resultId,
        string $ip = ''
    ): int {
        if ($webformId <= 0 || $resultId <= 0) {
            throw new \InvalidArgumentException(
                'Web form ID and result ID must be positive.'
            );
        }

        $ip = self::normalizeIp($ip);

        $existing = self::findByResultId($resultId);

        if ($existing !== null) {
            return self::getExistingId($existing, $webformId);
        }

        for (
            $attempt = 0;
            $attempt < self::MAX_CODE_ATTEMPTS;
            $attempt++
        ) {
            try {
                $result = LeadTable::add([
                    'CODE' => self::generateCode(),
                    'RESULT_ID' => $resultId,
                    'WEBFORM_ID' => $webformId,
                    'DATE_CREATED' => new SqlExpression(
                        '(SELECT DATE_CREATE
                          FROM b_form_result
                          WHERE ID = ?i AND FORM_ID = ?i)',
                        $resultId,
                        $webformId
                    ),
                    'STATUS_ID' => LeadTable::STATUS_NEW,
                    'IP' => $ip,
                ]);

                if (!$result->isSuccess()) {
                    throw new \RuntimeException(
                        'Lead creation failed: ' .
                        implode('; ', $result->getErrorMessages())
                    );
                }

                return (int) $result->getId();

            } catch (SqlQueryException $exception) {

                // Не скрываем ошибки БД, не связанные
                // с уникальными индексами.
                $message = $exception->getMessage();

                if (stripos($message, 'Duplicate entry') === false) {
                    throw $exception;
                }

                // Другой процесс мог зарегистрировать
                // тот же результат одновременно с нами.
                $existing = self::findByResultId($resultId);

                if ($existing !== null) {
                    return self::getExistingId(
                        $existing,
                        $webformId
                    );
                }

                // При коллизии CODE генерируем новый код.
                if (
                    stripos(
                        $message,
                        'ux_romb_leadtracker_code'
                    ) !== false
                ) {
                    continue;
                }

                throw $exception;
            }
        }

        throw new \RuntimeException(
            'Unable to generate a unique lead code.'
        );
    }

    /**
     * Поиск заявки по ID результата веб-формы.
     */
    public static function findByResultId(
        int $resultId
    ): ?array {
        if ($resultId <= 0) {
            return null;
        }

        $lead = LeadTable::getList([
            'filter' => [
                '=RESULT_ID' => $resultId,
            ],
            'limit' => 1,
        ])->fetch();

        return is_array($lead) ? $lead : null;
    }

    /**
     * Проверка соответствия существующей заявки веб-форме.
     */
    private static function getExistingId(
        array $lead,
        int $webformId
    ): int {
        if ((int) $lead['WEBFORM_ID'] !== $webformId) {
            throw new \LogicException(
                'Result ID belongs to another web form.'
            );
        }

        return (int) $lead['ID'];
    }

    /**
     * Криптографически стойкий код из 25 символов.
     */
    private static function generateCode(): string
    {
        $code = '';

        $maxIndex = strlen(self::CODE_ALPHABET) - 1;

        for ($i = 0; $i < LeadTable::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[
                random_int(0, $maxIndex)
            ];
        }

        return $code;
    }

    /**
     * Поддержка IPv4 и IPv6.
     */
    private static function normalizeIp(string $ip): string
    {
        $ip = trim($ip);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            ? $ip
            : '';
    }
}
