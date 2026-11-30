<?php

declare(strict_types=1);

namespace Romb\LeadTracker;

use Bitrix\Main\ORM\Fields\ExpressionField;
use Romb\LeadTracker\ORM\LeadTable;
use Romb\LeadTracker\Service\OverdueLogger;

/**
 * Штатный агент мониторинга необработанных заявок.
 */
final class Agent
{
    public const CALLBACK = '\\' . self::class . '::run();';

    public const INTERVAL_SECONDS = 3600;

    public const OVERDUE_HOURS = 8;

    /**
     * Точка входа для планировщика Битрикс.
     */
    public static function run(): string
    {
        try {
            self::logOverdueLeads();

        } catch (\Throwable $exception) {

            // Ошибка не должна приводить к остановке
            // последующих запусков агента.
            error_log(sprintf(
                '[romb.leadtracker] Agent failed; ERROR=%s',
                get_class($exception)
            ));
        }

        return self::CALLBACK;
    }

    /**
     * Поиск и логирование просроченных заявок.
     *
     * Возвращает количество записанных строк.
     */
    public static function logOverdueLeads(): int
    {
        $query = LeadTable::query();

        $query->setSelect([
            'ID',
            'RESULT_ID',
            'WEBFORM_ID',
        ]);

        $query->registerRuntimeField(
            new ExpressionField(
                'AGE_SECONDS',
                'TIMESTAMPDIFF(SECOND, %s, CURRENT_TIMESTAMP)',
                ['DATE_CREATED']
            )
        );

        $query->addSelect('AGE_SECONDS');

        $query->where(
            'STATUS_ID',
            LeadTable::STATUS_NEW
        );

        // Возраст заявки рассчитывается по времени БД.
        // Условие допускает использование составного индекса.
        $query->whereExpr(
            '%s <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL '
                . self::OVERDUE_HOURS . ' HOUR)',
            ['DATE_CREATED']
        );

        $query->setOrder([
            'DATE_CREATED' => 'ASC',
            'ID' => 'ASC',
        ]);

        $result = $query->exec();

        $logged = 0;

        while ($lead = $result->fetch()) {
            OverdueLogger::append(
                (int) $lead['ID'],
                (int) $lead['RESULT_ID'],
                (int) $lead['WEBFORM_ID'],
                (int) $lead['AGE_SECONDS']
            );

            $logged++;
        }

        return $logged;
    }
}
