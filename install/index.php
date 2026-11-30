<?php

use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class romb_leadtracker extends CModule
{
    private const TABLE_NAME = 'b_romb_leadtracker_lead';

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
     * Штатная установка модуля.
     */
    public function DoInstall()
    {
        global $APPLICATION;

        if (ModuleManager::isModuleInstalled($this->MODULE_ID)) {
            return true;
        }

        if (!Loader::includeModule('form')) {
            $APPLICATION->ThrowException(
                Loc::getMessage('ROMB_LEADTRACKER_FORM_REQUIRED')
            );

            return false;
        }

        $connection = Application::getConnection();

        $tableCreated = false;

        try {
            if ($connection->isTableExists(self::TABLE_NAME)) {
                $APPLICATION->ThrowException(
                    Loc::getMessage('ROMB_LEADTRACKER_TABLE_EXISTS')
                );

                return false;
            }

            $this->InstallDB();

            $tableCreated = true;

            $this->InstallEvents();

            ModuleManager::registerModule($this->MODULE_ID);

            return true;

        } catch (\Throwable $exception) {

            error_log(
                '[romb.leadtracker] Install error: ' .
                $exception->getMessage()
            );

            // Компенсирующее удаление только той таблицы,
            // которая была создана в рамках данной установки.
            if (
                $tableCreated
                && !ModuleManager::isModuleInstalled($this->MODULE_ID)
            ) {
                try {
                    $this->UnInstallEvents();

                    $this->UnInstallDB();

                } catch (\Throwable $rollbackException) {
                    error_log(
                        '[romb.leadtracker] Rollback error: ' .
                        $rollbackException->getMessage()
                    );
                }
            }

            $APPLICATION->ThrowException(
                Loc::getMessage('ROMB_LEADTRACKER_INSTALL_ERROR')
            );

            return false;
        }
    }

    /**
     * Штатное удаление модуля.
     */
    public function DoUninstall()
    {
        global $APPLICATION;

        if (!ModuleManager::isModuleInstalled($this->MODULE_ID)) {
            return true;
        }

        try {
            $this->UnInstallEvents();

            $this->UnInstallDB();

            ModuleManager::unRegisterModule($this->MODULE_ID);

            return true;

        } catch (\Throwable $exception) {

            error_log(
                '[romb.leadtracker] Uninstall error: ' .
                $exception->getMessage()
            );

            $APPLICATION->ThrowException(
                Loc::getMessage('ROMB_LEADTRACKER_UNINSTALL_ERROR')
            );

            return false;
        }
    }

    /**
     * Регистрация обработчиков событий.
     */
    public function InstallEvents()
    {
        EventManager::getInstance()->registerEventHandlerCompatible(
            'form',
            'onAfterResultAdd',
            $this->MODULE_ID,
            \Romb\LeadTracker\Event\FormHandler::class,
            'onAfterResultAdd',
            10
        );

        return true;
    }

    /**
     * Удаление обработчиков событий.
     */
    public function UnInstallEvents()
    {
        EventManager::getInstance()->unRegisterEventHandler(
            'form',
            'onAfterResultAdd',
            $this->MODULE_ID,
            \Romb\LeadTracker\Event\FormHandler::class,
            'onAfterResultAdd'
        );

        return true;
    }

    /**
     * Создание таблиц модуля.
     */
    public function InstallDB()
    {
        $this->executeSqlFile(
            __DIR__ . '/db/mysql/install.sql'
        );

        return true;
    }

    /**
     * Удаление таблиц модуля.
     */
    public function UnInstallDB()
    {
        $this->executeSqlFile(
            __DIR__ . '/db/mysql/uninstall.sql'
        );

        return true;
    }

    /**
     * Выполнение SQL-файла, содержащего один DDL-запрос.
     */
    private function executeSqlFile(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException(
                'SQL file is not readable: ' . basename($file)
            );
        }

        $sql = file_get_contents($file);

        if ($sql === false || trim($sql) === '') {
            throw new \RuntimeException(
                'SQL file is empty: ' . basename($file)
            );
        }

        Application::getConnection()->queryExecute($sql);
    }
}
