<?php

use Bitrix\Main\Grid\Options as GridOptions;
use Bitrix\Main\UI\Filter\Options as FilterOptions;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\Loader;
use Bitrix\Main\Text\HtmlFilter;
use Romb\LeadTracker\Admin\LeadList;
use Romb\LeadTracker\ORM\LeadTable;

if (!defined('ROMB_LEADTRACKER_ADMIN_ENTRY')) {
    http_response_code(404);
    exit;
}

require $_SERVER['DOCUMENT_ROOT']
    . '/bitrix/modules/main/include/prolog_admin_before.php';

global $APPLICATION, $USER;

// Проверка доступа выполняется до любых запросов
// к таблице LeadTracker.
if (!is_object($USER) || !$USER->IsAdmin()) {
    http_response_code(403);
    $APPLICATION->AuthForm('Доступ запрещён.');
    exit;
}

if (!Loader::includeModule('romb.leadtracker')) {
    http_response_code(404);
    exit('LeadTracker module is not installed.');
}

$APPLICATION->SetTitle('LeadTracker — заявки веб-форм');

$gridId = LeadList::GRID_ID;

$statusLabels = [
    LeadTable::STATUS_NEW => 'Не обработана',
    LeadTable::STATUS_PROCESSED => 'Обработана',
];

$filterFields = [
    [
        'id' => 'LEAD_STATUS',
        'name' => 'Статус заявки',
        'type' => 'list',
        'items' => [
            'NEW' => 'Не обработана',
            'PROCESSED' => 'Обработана',
        ],
        'params' => [
            'multiple' => 'N',
        ],
        'default' => true,
    ],
];

$filterOptions = new FilterOptions($gridId);

$filter = LeadList::buildFilter(
    $filterOptions->getFilter($filterFields)
);

$gridOptions = new GridOptions($gridId);

$sorting = $gridOptions->getSorting([
    'sort' => ['ID' => 'DESC'],
    'vars' => [
        'by' => 'by',
        'order' => 'order',
    ],
]);

$order = LeadList::normalizeOrder(
    $sorting['sort'] ?? []
);

$navParams = $gridOptions->getNavParams([
    'nPageSize' => LeadList::DEFAULT_PAGE_SIZE,
]);

$pageSize = LeadList::normalizePageSize(
    (int) ($navParams['nPageSize']
        ?? LeadList::DEFAULT_PAGE_SIZE)
);

$navigation = new PageNavigation($gridId);

$navigation
    ->allowAllRecords(false)
    ->setPageSize($pageSize)
    ->initFromUri();

$totalCount = LeadList::count($filter);

$navigation->setRecordCount($totalCount);

// Не запрашиваем страницу за пределами результата.
$lastPage = max(
    1,
    (int) ceil(
        $totalCount / $navigation->getPageSize()
    )
);

if ($navigation->getCurrentPage() > $lastPage) {
    $navigation->setCurrentPage($lastPage);
}

$records = LeadList::fetchPage(
    $filter,
    $order,
    $navigation->getOffset(),
    $navigation->getLimit()
);

$columns = [
    [
        'id' => 'ID',
        'name' => 'ID',
        'sort' => 'ID',
        'default' => true,
    ],
    [
        'id' => 'RESULT_ID',
        'name' => 'ID результата',
        'sort' => 'RESULT_ID',
        'default' => true,
    ],
    [
        'id' => 'WEBFORM_ID',
        'name' => 'ID веб-формы',
        'sort' => 'WEBFORM_ID',
        'default' => true,
    ],
    [
        'id' => 'DATE_CREATED',
        'name' => 'Дата создания',
        'sort' => 'DATE_CREATED',
        'default' => true,
    ],
    [
        'id' => 'STATUS_ID',
        'name' => 'Статус',
        'sort' => 'STATUS_ID',
        'default' => true,
    ],
    [
        'id' => 'IP',
        'name' => 'IP-адрес',
        'sort' => 'IP',
        'default' => true,
    ],
];

$rows = [];

foreach ($records as $record) {
    $id = (int) $record['ID'];
    $resultId = (int) $record['RESULT_ID'];
    $webformId = (int) $record['WEBFORM_ID'];
    $status = (int) $record['STATUS_ID'];

    $date = $record['DATE_CREATED']
        ->format('d.m.Y H:i:s');

    $resultUrl = '/bitrix/admin/form_result_view.php?'
        . http_build_query([
            'lang' => LANGUAGE_ID,
            'WEB_FORM_ID' => $webformId,
            'RESULT_ID' => $resultId,
        ]);

    $statusColor = match ($status) {
        LeadTable::STATUS_NEW => '#946200',
        LeadTable::STATUS_PROCESSED => '#287d38',
        default => '#555555',
    };

    $statusLabel = $statusLabels[$status]
        ?? 'Неизвестный статус';

    $rows[] = [
        'id' => (string) $id,

        'data' => [
            'ID' => $id,
            'RESULT_ID' => $resultId,
            'WEBFORM_ID' => $webformId,
            'DATE_CREATED' => $date,
            'STATUS_ID' => $statusLabel,
            'IP' => (string) $record['IP'],
        ],

        'columns' => [
            'ID' => (string) $id,

            'RESULT_ID' =>
                '<a href="'
                . HtmlFilter::encode($resultUrl)
                . '">'
                . $resultId
                . '</a>',

            'WEBFORM_ID' => (string) $webformId,

            'DATE_CREATED' => HtmlFilter::encode($date),

            'STATUS_ID' =>
                '<span style="font-weight:600;color:'
                . $statusColor
                . '">'
                . HtmlFilter::encode($statusLabel)
                . '</span>',

            'IP' => HtmlFilter::encode(
                (string) $record['IP']
            ),
        ],
    ];
}

$pageSizes = [];

foreach (LeadList::PAGE_SIZES as $size) {
    $pageSizes[] = [
        'NAME' => (string) $size,
        'VALUE' => (string) $size,
    ];
}

require $_SERVER['DOCUMENT_ROOT']
    . '/bitrix/modules/main/include/prolog_admin_after.php';

?>

<div class="adm-info-message-wrap">
    <div class="adm-info-message">
        Здесь отображаются заявки, зарегистрированные
        модулем LeadTracker после его установки.
        Даты приведены во временной системе базы данных.
    </div>
</div>

<div style="margin-bottom: 15px;">
    <?php

    $APPLICATION->IncludeComponent(
        'bitrix:main.ui.filter',
        '',
        [
            'FILTER_ID' => $gridId,
            'GRID_ID' => $gridId,
            'FILTER' => $filterFields,
            'ENABLE_LABEL' => true,
            'ENABLE_LIVE_SEARCH' => false,
            'DISABLE_SEARCH' => true,
        ],
        false
    );

    ?>
</div>

<?php

$APPLICATION->IncludeComponent(
    'bitrix:main.ui.grid',
    '',
    [
        'GRID_ID' => $gridId,

        'COLUMNS' => $columns,
        'ROWS' => $rows,

        'AJAX_MODE' => 'Y',
        'AJAX_ID' => \CAjax::getComponentID(
            'bitrix:main.ui.grid',
            '.default',
            ''
        ),
        'AJAX_OPTION_JUMP' => 'N',
        'AJAX_OPTION_HISTORY' => 'N',
        'AJAX_OPTION_STYLE' => 'Y',

        'NAV_OBJECT' => $navigation,
        'TOTAL_ROWS_COUNT' => $totalCount,
        'CURRENT_PAGE' => $navigation->getCurrentPage(),

        'PAGE_SIZES' => $pageSizes,
        'DEFAULT_PAGE_SIZE' => LeadList::DEFAULT_PAGE_SIZE,

        'SHOW_PAGINATION' => true,
        'SHOW_NAVIGATION_PANEL' => true,
        'SHOW_TOTAL_COUNTER' => true,
        'SHOW_PAGESIZE' => true,

        'SHOW_GRID_SETTINGS_MENU' => true,

        'SHOW_ROW_CHECKBOXES' => false,
        'SHOW_CHECK_ALL_CHECKBOXES' => false,
        'SHOW_ROW_ACTIONS_MENU' => false,
        'SHOW_SELECTED_COUNTER' => false,
        'SHOW_ACTION_PANEL' => false,
        'SHOW_MORE_BUTTON' => false,

        'ALLOW_SORT' => true,
        'ALLOW_COLUMNS_SORT' => true,
        'ALLOW_COLUMNS_RESIZE' => true,
        'ALLOW_HORIZONTAL_SCROLL' => true,
        'ALLOW_INLINE_EDIT' => false,
        'ALLOW_ROWS_SORT' => false,
        'ALLOW_CONTEXT_MENU' => false,
        'ALLOW_PIN_HEADER' => true,
    ],
    false
);

require $_SERVER['DOCUMENT_ROOT']
    . '/bitrix/modules/main/include/epilog_admin.php';
