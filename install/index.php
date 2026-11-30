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

            \Bitrix\Main\Config\Option::delete(
                $this->MODULE_ID
            );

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

    private const ROUTE_CONDITION =
        '#^/lead(?:/[^?]*)?(?:\?.*)?$#';

    private const ROUTE_PATH =
        '/bitrix/services/romb_leadtracker.php';

    /**
     * Файлы-переходники, принадлежащие модулю.
     */
    private function getInstalledFiles(): array
    {
        $root = rtrim(
            Application::getDocumentRoot(),
            '/'
        );

        return [
            __DIR__ . '/admin/romb_leadtracker_leads.php'
                => $root
                    . '/bitrix/admin/romb_leadtracker_leads.php',

            __DIR__ . '/services/romb_leadtracker.php'
                => $root . self::ROUTE_PATH,
        ];
    }

    /**
     * Поддерживается односайтовая установка
     * с сайтом в корневой директории.
     */
    private function getRouteSiteId(): string
    {
        $sites = \Bitrix\Main\SiteTable::getList([
            'select' => ['LID', 'DIR', 'DEF'],
            'filter' => ['=ACTIVE' => 'Y'],
        ])->fetchAll();

        if (
            count($sites) !== 1
            || $sites[0]['DIR'] !== '/'
            || $sites[0]['DEF'] !== 'Y'
        ) {
            throw new \RuntimeException(
                'LeadTracker requires one active root site.'
            );
        }

        $siteId = (string) $sites[0]['LID'];

        $siteRoot = realpath(
            \Bitrix\Main\SiteTable::getDocumentRoot(
                $siteId
            )
        );

        $documentRoot = realpath(
            Application::getDocumentRoot()
        );

        if (
            $siteRoot === false
            || $documentRoot === false
            || $siteRoot !== $documentRoot
        ) {
            throw new \RuntimeException(
                'Unexpected site document root.'
            );
        }

        return $siteId;
    }

    private function getRouteFields(): array
    {
        return [
            'CONDITION' => self::ROUTE_CONDITION,
            'RULE' => '',
            'ID' => null,
            'PATH' => self::ROUTE_PATH,
            'SORT' => 100,
        ];
    }

    private function getRelatedRoutes(
        string $siteId
    ): array {
        return array_values(array_filter(
            \Bitrix\Main\UrlRewriter::getList($siteId),
            static function (array $rule): bool {
                return (
                    ($rule['CONDITION'] ?? '')
                        === self::ROUTE_CONDITION
                    ||
                    ($rule['PATH'] ?? '')
                        === self::ROUTE_PATH
                );
            }
        ));
    }

    private function isOwnedRoute(
        array $rule
    ): bool {
        return ($rule['CONDITION'] ?? '')
                    === self::ROUTE_CONDITION
            && ($rule['PATH'] ?? '')
                    === self::ROUTE_PATH
            && ($rule['RULE'] ?? null) === ''
            && ($rule['ID'] ?? null) === null
            && (int) ($rule['SORT'] ?? 0) === 100;
    }

    /**
     * Проверка конфликтов с существующими маршрутами.
     */
    private function assertRouteAvailable(
        string $siteId
    ): void {
        $leadPath = rtrim(
            Application::getDocumentRoot(),
            '/'
        ) . '/lead';

        if (file_exists($leadPath) || is_link($leadPath)) {
            throw new \RuntimeException(
                'Physical /lead path conflicts with LeadTracker.'
            );
        }

        if ($this->getRelatedRoutes($siteId)) {
            throw new \RuntimeException(
                'LeadTracker route already exists.'
            );
        }

        $probes = [
            '/lead',
            '/lead/',
            '/lead/' . str_repeat('A', 25),
            '/lead/' . str_repeat('A', 25) . '?test=1',
            '/lead/invalid',
        ];

        foreach ($probes as $probe) {
            $matches = \Bitrix\Main\UrlRewriter::getList(
                $siteId,
                ['QUERY' => $probe]
            );

            if ($matches) {
                throw new \RuntimeException(
                    'Existing URL rewrite rule conflicts with LeadTracker.'
                );
            }
        }
    }

    /**
     * Удаление только принадлежащего модулю правила.
     */
    private function removeRoute(
        string $siteId
    ): void {
        $rules = $this->getRelatedRoutes($siteId);

        if (!$rules) {
            return;
        }

        if (
            count($rules) !== 1
            || !$this->isOwnedRoute($rules[0])
        ) {
            throw new \RuntimeException(
                'Refusing to remove a modified rewrite rule.'
            );
        }

        \Bitrix\Main\UrlRewriter::delete(
            $siteId,
            [
                'CONDITION' => self::ROUTE_CONDITION,
                'PATH' => self::ROUTE_PATH,
            ]
        );

        if ($this->getRelatedRoutes($siteId)) {
            throw new \RuntimeException(
                'Unable to remove LeadTracker rewrite rule.'
            );
        }
    }

    /**
     * Установка административного и публичного
     * файлов-переходников и маршрута.
     */
    public function InstallFiles()
    {
        $siteId = $this->getRouteSiteId();

        $files = $this->getInstalledFiles();

        $this->assertRouteAvailable($siteId);

        foreach ($files as $source => $target) {
            if (
                !is_file($source)
                || !is_readable($source)
                || !is_dir(dirname($target))
                || !is_writable(dirname($target))
            ) {
                throw new \RuntimeException(
                    'Invalid entry point source or destination.'
                );
            }

            if (file_exists($target) || is_link($target)) {
                throw new \RuntimeException(
                    'LeadTracker entry point already exists.'
                );
            }
        }

        $createdFiles = [];

        $routeAttempted = false;

        try {
            foreach ($files as $source => $target) {
                $content = file_get_contents($source);

                if ($content === false) {
                    throw new \RuntimeException(
                        'Unable to read entry point source.'
                    );
                }

                $handle = @fopen($target, 'xb');

                if ($handle === false) {
                    throw new \RuntimeException(
                        'Unable to create entry point.'
                    );
                }

                $createdFiles[] = $target;

                try {
                    if (
                        fwrite($handle, $content)
                            !== strlen($content)
                        || !fflush($handle)
                    ) {
                        throw new \RuntimeException(
                            'Unable to write entry point.'
                        );
                    }
                } finally {
                    fclose($handle);
                }
            }

            $routeAttempted = true;

            \Bitrix\Main\UrlRewriter::add(
                $siteId,
                $this->getRouteFields()
            );

            $rules = $this->getRelatedRoutes($siteId);

            if (
                count($rules) !== 1
                || !$this->isOwnedRoute($rules[0])
            ) {
                throw new \RuntimeException(
                    'Unable to register LeadTracker rewrite rule.'
                );
            }

        } catch (\Throwable $exception) {

            if ($routeAttempted) {
                try {
                    $this->removeRoute($siteId);
                } catch (\Throwable $rollbackException) {
                    error_log(
                        '[romb.leadtracker] Route rollback failed: '
                        . get_class($rollbackException)
                    );
                }
            }

            foreach (array_reverse($createdFiles) as $target) {
                if (
                    is_link($target)
                    || (
                        file_exists($target)
                        && !@unlink($target)
                    )
                ) {
                    error_log(
                        '[romb.leadtracker] File rollback failed.'
                    );
                }
            }

            throw $exception;
        }

        return true;
    }

    /**
     * Деинсталляция файлов и правила маршрутизации.
     *
     * Изменённые и посторонние файлы не удаляются.
     */
    public function UnInstallFiles()
    {
        $siteId = $this->getRouteSiteId();

        $files = $this->getInstalledFiles();

        // Сначала проверяем все файлы,
        // только затем начинаем удаление.
        foreach ($files as $source => $target) {
            if (is_link($target)) {
                throw new \RuntimeException(
                    'Entry point is a symbolic link.'
                );
            }

            if (!file_exists($target)) {
                continue;
            }

            if (
                !is_file($target)
                || !is_file($source)
                || hash_file('sha256', $target) === false
                || hash_file('sha256', $target)
                    !== hash_file('sha256', $source)
            ) {
                throw new \RuntimeException(
                    'Refusing to remove modified entry point.'
                );
            }
        }

        $this->removeRoute($siteId);

        foreach ($files as $target) {
            if (
                file_exists($target)
                && !@unlink($target)
            ) {
                throw new \RuntimeException(
                    'Unable to remove LeadTracker entry point.'
                );
            }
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

        EventManager::getInstance()
            ->registerEventHandlerCompatible(
                'main',
                'OnBeforeEventAdd',
                $this->MODULE_ID,
                \Romb\LeadTracker\Event\MailHandler::class,
                'onBeforeEventAdd',
                100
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

        EventManager::getInstance()
            ->unRegisterEventHandler(
                'main',
                'OnBeforeEventAdd',
                $this->MODULE_ID,
                \Romb\LeadTracker\Event\MailHandler::class,
                'onBeforeEventAdd'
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
