<?php

use Bitrix\Main\ModuleManager;

if (!defined('B_PROLOG_INCLUDED')
    || B_PROLOG_INCLUDED !== true
) {
    return false;
}

global $USER;

if (
    !is_object($USER)
    || !$USER->IsAdmin()
    || !ModuleManager::isModuleInstalled(
        'romb.leadtracker'
    )
) {
    return false;
}

return [
    'parent_menu' => 'global_menu_services',
    'section' => 'romb_leadtracker',
    'sort' => 500,
    'text' => 'LeadTracker',
    'title' => 'Контроль заявок веб-форм',
    'icon' => 'form_menu_icon',
    'page_icon' => 'form_page_icon',
    'items_id' => 'menu_romb_leadtracker',
    'module_id' => 'romb.leadtracker',
    'items' => [
        [
            'text' => 'Заявки веб-форм',
            'title' => 'Список заявок LeadTracker',
            'url' => 'romb_leadtracker_leads.php?lang='
                . rawurlencode(LANGUAGE_ID),
        ],
    ],
];
