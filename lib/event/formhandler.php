<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Event;

use Romb\LeadTracker\Service\LeadService;

/**
 * Обработчики штатных событий веб-форм Битрикс.
 */
final class FormHandler
{
    /**
     * form:onAfterResultAdd
     *
     * Вызывается после сохранения результата веб-формы.
     */
    public static function onAfterResultAdd(
        $webformId,
        $resultId
    ): void {
        $webformId = (int) $webformId;
        $resultId = (int) $resultId;

        if ($webformId <= 0 || $resultId <= 0) {
            return;
        }

        try {
            LeadService::register(
                $webformId,
                $resultId,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            );

        } catch (\Throwable $exception) {

            // Ошибка дополнительного модуля не должна
            // прерывать работу штатной веб-формы.
            // Не записываем в журнал секретные CODE
            // или SQL-запросы с данными заявок.
            error_log(sprintf(
                '[romb.leadtracker] Form registration failed; ' .
                'WEBFORM_ID=%d; RESULT_ID=%d; ERROR=%s',
                $webformId,
                $resultId,
                get_class($exception)
            ));
        }
    }
}
