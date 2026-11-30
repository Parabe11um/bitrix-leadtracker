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

        'Romb\LeadTracker\Agent' =>
            'lib/agent.php',

        'Romb\LeadTracker\Service\OverdueLogger' =>
            'lib/service/overduelogger.php',

        'Romb\LeadTracker\Admin\LeadList' =>
            'lib/admin/leadlist.php',

        'Romb\LeadTracker\Service\StatusService' =>
            'lib/service/statusservice.php',

        'Romb\LeadTracker\Service\StatusLink' =>
            'lib/service/statuslink.php',

        'Romb\LeadTracker\Event\MailHandler' =>
            'lib/event/mailhandler.php',
    ]
);
