<?php

use Bitrix\Main\Loader;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    return;
}

Loader::registerAutoLoadClasses(
    'romb.leadtracker',
    [
        'Romb\LeadTracker\ORM\LeadTable' =>
            'lib/orm/leadtable.php',

        'Romb\LeadTracker\Service\LeadService' =>
            'lib/service/leadservice.php',

        'Romb\LeadTracker\Event\FormHandler' =>
            'lib/event/formhandler.php',
    ]
);
