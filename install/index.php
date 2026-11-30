<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class romb_leadtracker extends CModule
{
    public function __construct()
    {
        $arModuleVersion = [];

        require __DIR__ . '/version.php';

        $this->MODULE_ID = 'romb.leadtracker';

        $this->MODULE_VERSION =
            $arModuleVersion['VERSION'];

        $this->MODULE_VERSION_DATE =
            $arModuleVersion['VERSION_DATE'];

        $this->MODULE_NAME =
            Loc::getMessage('ROMB_LEADTRACKER_MODULE_NAME');

        $this->MODULE_DESCRIPTION =
            Loc::getMessage('ROMB_LEADTRACKER_MODULE_DESCRIPTION');

        $this->PARTNER_NAME =
            Loc::getMessage('ROMB_LEADTRACKER_PARTNER_NAME');

        $this->PARTNER_URI = '';

        $this->MODULE_GROUP_RIGHTS = 'N';
    }

    /**
     * Установка модуля.
     */
    public function DoInstall()
    {
        global $APPLICATION;

        if (!Loader::includeModule('form')) {
            $APPLICATION->ThrowException(
                Loc::getMessage('ROMB_LEADTRACKER_FORM_REQUIRED')
            );

            return false;
        }

        if (!ModuleManager::isModuleInstalled($this->MODULE_ID)) {
            ModuleManager::registerModule($this->MODULE_ID);
        }

        return true;
    }

    /**
     * Удаление модуля.
     */
    public function DoUninstall()
    {
        if (ModuleManager::isModuleInstalled($this->MODULE_ID)) {
            ModuleManager::unRegisterModule($this->MODULE_ID);
        }

        return true;
    }
}
