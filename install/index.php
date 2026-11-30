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

            $this->InstallAgents();

            $this->InstallFiles();

            return true;

        } catch (\Throwable $exception) {

            error_log(
                '[romb.leadtracker] Install error: ' .
                $exception->getMessage()
            );

            // Компенсирующее удаление только той таблицы,
            // которая была создана в рамках данной установки.
            if ($tableCreated) {
                foreach ([
                    'UnInstallAgents',
                    'UnInstallEvents',
                    'UnInstallDB',
                ] as $method) {
                    try {
                        $this->$method();

                    } catch (\Throwable $rollbackException) {
                        error_log(
                            '[romb.leadtracker] Rollback error: ' .
                            $method . ': ' .
                            get_class($rollbackException)
                        );
                    }
                }

                try {
                    if (
                        ModuleManager::isModuleInstalled(
                            $this->MODULE_ID
                        )
                    ) {
                        ModuleManager::unRegisterModule(
                            $this->MODULE_ID
                        );
                    }
                } catch (\Throwable $rollbackException) {
                    error_log(
                        '[romb.leadtracker] Module rollback error: ' .
                        get_class($rollbackException)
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
            $this->UnInstallFiles();

            $this->UnInstallAgents();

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
     * Установка административной страницы.
     *
     * Существующие файлы не перезаписываются.
     */
    public function InstallFiles()
    {
        $source = __DIR__
            . '/admin/romb_leadtracker_leads.php';

        $target = rtrim(
            Application::getDocumentRoot(),
            '/'
        ) . '/bitrix/admin/romb_leadtracker_leads.php';

        if (file_exists($target) || is_link($target)) {
            throw new \RuntimeException(
                'LeadTracker admin entry already exists.'
            );
        }

        $content = file_get_contents($source);

        if ($content === false) {
            throw new \RuntimeException(
                'Unable to read admin entry source.'
            );
        }

        // Режим x не позволяет перезаписать чужой файл.
        $handle = @fopen($target, 'xb');

        if ($handle === false) {
            throw new \RuntimeException(
                'Unable to create admin entry.'
            );
        }

        $success = false;

        try {
            if (
                fwrite($handle, $content) !== strlen($content)
                || !fflush($handle)
            ) {
                throw new \RuntimeException(
                    'Unable to write admin entry.'
                );
            }

            $success = true;

        } finally {
            fclose($handle);

            if (!$success && is_file($target)) {
                if (!@unlink($target)) {
                    error_log(
                        '[romb.leadtracker] ' .
                        'Unable to remove incomplete admin entry.'
                    );
                }
            }
        }

        return true;
    }

    /**
     * Удаление установленной административной страницы.
     *
     * Изменённые и посторонние файлы не удаляются.
     */
    public function UnInstallFiles()
    {
        $source = __DIR__
            . '/admin/romb_leadtracker_leads.php';

        $target = rtrim(
            Application::getDocumentRoot(),
            '/'
        ) . '/bitrix/admin/romb_leadtracker_leads.php';

        if (is_link($target)) {
            throw new \RuntimeException(
                'Admin entry is a symbolic link.'
            );
        }

        if (!file_exists($target)) {
            return true;
        }

        if (
            !is_file($target)
            || !is_file($source)
            || hash_file('sha256', $target) === false
            || hash_file('sha256', $target)
                !== hash_file('sha256', $source)
        ) {
            throw new \RuntimeException(
                'Refusing to remove modified admin entry.'
            );
        }

        if (!@unlink($target)) {
            throw new \RuntimeException(
                'Unable to remove admin entry.'
            );
        }

        return true;
    }

    /**
     * Регистрация агента мониторинга.
     */
    public function InstallAgents()
    {
        if (!Loader::includeModule($this->MODULE_ID)) {
            throw new \RuntimeException(
                'Unable to load LeadTracker module.'
            );
        }

        $agentId = \CAgent::AddAgent(
            \Romb\LeadTracker\Agent::CALLBACK,
            $this->MODULE_ID,
            'N',
            \Romb\LeadTracker\Agent::INTERVAL_SECONDS,
            '',
            'Y',
            '',
            100
        );

        if ((int) $agentId <= 0) {
            throw new \RuntimeException(
                'Unable to register LeadTracker agent.'
            );
        }

        return true;
    }

    /**
     * Удаление агентов данного модуля.
     */
    public function UnInstallAgents()
    {
        \CAgent::RemoveModuleAgents($this->MODULE_ID);

        return true;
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
