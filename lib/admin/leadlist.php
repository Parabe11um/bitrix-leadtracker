<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Admin;

use Romb\LeadTracker\ORM\LeadTable;

/**
 * Подготовка данных административного списка заявок.
 */
final class LeadList
{
    public const GRID_ID = 'ROMB_LEADTRACKER_LEADS';

    public const DEFAULT_PAGE_SIZE = 20;

    public const PAGE_SIZES = [10, 20, 50, 100];

    public const FIELDS = [
        'ID',
        'RESULT_ID',
        'WEBFORM_ID',
        'DATE_CREATED',
        'STATUS_ID',
        'IP',
    ];

    /**
     * Преобразование значений UI-фильтра в ORM-фильтр.
     */
    public static function buildFilter(array $values): array
    {
        $filter = [];

        switch ($values['LEAD_STATUS'] ?? null) {
            case 'NEW':
                $filter['=STATUS_ID'] =
                    LeadTable::STATUS_NEW;
                break;

            case 'PROCESSED':
                $filter['=STATUS_ID'] =
                    LeadTable::STATUS_PROCESSED;
                break;
        }

        return $filter;
    }

    /**
     * Проверка допустимых полей и направления сортировки.
     */
    public static function normalizeOrder(array $order): array
    {
        $normalized = [];

        foreach ($order as $field => $direction) {
            if (
                !in_array($field, self::FIELDS, true)
                || !is_string($direction)
            ) {
                continue;
            }

            $direction = strtoupper($direction);

            if (
                !in_array(
                    $direction,
                    ['ASC', 'DESC'],
                    true
                )
            ) {
                continue;
            }

            $normalized[$field] = $direction;
        }

        // Стабильная сортировка для корректной пагинации.
        if (!isset($normalized['ID'])) {
            $normalized['ID'] = 'DESC';
        }

        return $normalized;
    }

    public static function normalizePageSize(
        int $pageSize
    ): int {
        return in_array(
            $pageSize,
            self::PAGE_SIZES,
            true
        )
            ? $pageSize
            : self::DEFAULT_PAGE_SIZE;
    }

    /**
     * Количество записей с учётом фильтра.
     */
    public static function count(array $filter): int
    {
        return (int) LeadTable::getCount($filter);
    }

    /**
     * Получение одной страницы данных.
     *
     * CODE намеренно не выбирается из базы данных.
     */
    public static function fetchPage(
        array $filter,
        array $order,
        int $offset,
        int $limit
    ): array {
        return LeadTable::getList([
            'select' => self::FIELDS,
            'filter' => $filter,
            'order' => self::normalizeOrder($order),
            'offset' => max(0, $offset),
            'limit' => self::normalizePageSize($limit),
        ])->fetchAll();
    }
}
