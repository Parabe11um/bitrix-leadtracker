<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Service;

use Bitrix\Main\Application;
use Romb\LeadTracker\ORM\LeadTable;

/**
 * Атомарное изменение статуса заявки.
 */
final class StatusService
{
    public const PROCESSED = 'PROCESSED';

    public const ALREADY_PROCESSED = 'ALREADY_PROCESSED';

    public const NOT_FOUND = 'NOT_FOUND';

    public static function isValidCode(string $code): bool
    {
        return strlen($code) === LeadTable::CODE_LENGTH
            && preg_match(
                '/\A[A-Za-z0-9]{25}\z/',
                $code
            ) === 1;
    }

    /**
     * Обработка заявки по секретному коду.
     */
    public static function markProcessed(string $code): string
    {
        if (!self::isValidCode($code)) {
            return self::NOT_FOUND;
        }

        $connection = Application::getConnection();

        $helper = $connection->getSqlHelper();

        $escapedCode = $helper->forSql(
            $code,
            LeadTable::CODE_LENGTH
        );

        $table = LeadTable::getTableName();

        $newStatus = LeadTable::STATUS_NEW;

        $processedStatus = LeadTable::STATUS_PROCESSED;

        // Условное обновление выполняется атомарно.
        // Предварительная выборка не требуется.
        $connection->queryExecute(
            "UPDATE {$table}
             SET STATUS_ID = {$processedStatus}
             WHERE CODE = '{$escapedCode}'
               AND STATUS_ID = {$newStatus}"
        );

        $affectedRows = $connection->getAffectedRowsCount();

        if ($affectedRows === 1) {
            return self::PROCESSED;
        }

        if ($affectedRows !== 0) {
            throw new \RuntimeException(
                'Unexpected affected rows count.'
            );
        }

        $lead = LeadTable::getList([
            'select' => ['ID', 'STATUS_ID'],
            'filter' => [
                '=CODE' => $code,
            ],
            'limit' => 1,
        ])->fetch();

        if (!$lead) {
            return self::NOT_FOUND;
        }

        if (
            (int) $lead['STATUS_ID']
            === LeadTable::STATUS_PROCESSED
        ) {
            return self::ALREADY_PROCESSED;
        }

        throw new \RuntimeException(
            'Unexpected lead status.'
        );
    }
}
