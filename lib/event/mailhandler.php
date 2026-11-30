<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Event;

use Bitrix\Main\Loader;
use Romb\LeadTracker\Service\LeadService;
use Romb\LeadTracker\Service\StatusLink;

/**
 * Подстановка STATUS_LINK в почтовое событие веб-формы.
 */
final class MailHandler
{
    /**
     * Совместимый обработчик OnBeforeEventAdd.
     *
     * Значения полей почтового события передаются по ссылке.
     */
    public static function onBeforeEventAdd(
        &$event,
        &$lid,
        &$fields
    ): void {
        if (
            !is_string($event)
            || !is_array($fields)
        ) {
            return;
        }

        $webformId = filter_var(
            $fields['RS_FORM_ID'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        $resultId = filter_var(
            $fields['RS_RESULT_ID'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        if (
            $webformId === false
            || $resultId === false
        ) {
            return;
        }

        try {
            if (!Loader::includeModule('form')) {
                return;
            }

            $formResult = \CForm::GetByID($webformId);

            $form = $formResult
                ? $formResult->Fetch()
                : false;

            if (!$form) {
                return;
            }

            $expectedEvent = (string) (
                $form['MAIL_EVENT_TYPE'] ?? ''
            );

            // Не подставляем секретную ссылку
            // в посторонние почтовые события.
            if (
                $expectedEvent === ''
                || $event !== $expectedEvent
            ) {
                return;
            }

            $fields['STATUS_LINK'] = '';

            $lead = LeadService::findByResultId(
                $resultId
            );

            if (
                !$lead
                || (int) $lead['WEBFORM_ID']
                    !== $webformId
            ) {
                return;
            }

            $fields['STATUS_LINK'] = StatusLink::build(
                (string) $lead['CODE']
            );

        } catch (\Throwable $exception) {

            // Ошибка подстановки ссылки не должна
            // блокировать штатное почтовое событие.
            error_log(sprintf(
                '[romb.leadtracker] MailHandler failed; ' .
                'WEBFORM_ID=%d RESULT_ID=%d ERROR=%s',
                $webformId,
                $resultId,
                get_class($exception)
            ));
        }
    }
}
