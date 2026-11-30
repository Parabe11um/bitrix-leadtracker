<?php

declare(strict_types=1);

namespace Romb\LeadTracker\Service;

use Bitrix\Main\Application;

/**
 * Запись просроченных заявок в закрытый текстовый журнал.
 */
final class OverdueLogger
{
    private const LOG_FILENAME = 'overdue.log';

    /**
     * Получение пути к журналу.
     *
     * Пользовательский путь задаётся переменной окружения
     * ROMB_LEADTRACKER_LOG_DIR.
     */
    public static function getLogPath(): string
    {
        $documentRoot = realpath(
            Application::getDocumentRoot()
        );

        if ($documentRoot === false) {
            throw new \RuntimeException(
                'Unable to resolve document root.'
            );
        }

        $configuredDirectory = getenv(
            'ROMB_LEADTRACKER_LOG_DIR'
        );

        $directory = (
            $configuredDirectory !== false
            && $configuredDirectory !== ''
        )
            ? $configuredDirectory
            : rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
                . '/romb.leadtracker-'
                . substr(hash('sha256', $documentRoot), 0, 24);

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);

        if ($directory === '' || $directory[0] !== '/') {
            throw new \RuntimeException(
                'Log directory must be an absolute path.'
            );
        }

        $parent = realpath(dirname($directory));

        if ($parent === false || !is_dir($parent)) {
            throw new \RuntimeException(
                'Log directory parent does not exist.'
            );
        }

        $directory = rtrim($parent, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . basename($directory);

        self::assertOutsideDocumentRoot(
            $directory,
            $documentRoot
        );

        if (is_link($directory)) {
            throw new \RuntimeException(
                'Log directory must not be a symbolic link.'
            );
        }

        if (!is_dir($directory)) {
            if (
                !@mkdir($directory, 0700)
                && !is_dir($directory)
            ) {
                throw new \RuntimeException(
                    'Unable to create log directory.'
                );
            }
        }

        $resolvedDirectory = realpath($directory);

        if (
            $resolvedDirectory === false
            || is_link($directory)
        ) {
            throw new \RuntimeException(
                'Unable to resolve log directory.'
            );
        }

        self::assertOutsideDocumentRoot(
            $resolvedDirectory,
            $documentRoot
        );

        $permissions = fileperms($resolvedDirectory);

        if (
            $permissions === false
            || ($permissions & 0077) !== 0
            || !is_writable($resolvedDirectory)
        ) {
            throw new \RuntimeException(
                'Log directory must be private and writable.'
            );
        }

        $path = $resolvedDirectory
            . DIRECTORY_SEPARATOR
            . self::LOG_FILENAME;

        if (is_link($path)) {
            throw new \RuntimeException(
                'Log file must not be a symbolic link.'
            );
        }

        if (file_exists($path)) {
            $permissions = fileperms($path);

            if (
                !is_file($path)
                || $permissions === false
                || ($permissions & 0077) !== 0
            ) {
                throw new \RuntimeException(
                    'Log file must be a private regular file.'
                );
            }
        }

        return $path;
    }

    /**
     * Добавление одной записи в журнал.
     */
    public static function append(
        int $leadId,
        int $resultId,
        int $webformId,
        int $ageSeconds
    ): void {
        $line = sprintf(
            "[%s] OVERDUE LEAD_ID=%d RESULT_ID=%d " .
            "WEBFORM_ID=%d AGE_SECONDS=%d\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            $leadId,
            $resultId,
            $webformId,
            $ageSeconds
        );

        $path = self::getLogPath();

        $previousUmask = umask(0077);

        try {
            $written = @file_put_contents(
                $path,
                $line,
                FILE_APPEND | LOCK_EX
            );

            if ($written !== strlen($line)) {
                throw new \RuntimeException(
                    'Unable to write overdue lead log.'
                );
            }
        } finally {
            umask($previousUmask);
        }
    }

    private static function assertOutsideDocumentRoot(
        string $path,
        string $documentRoot
    ): void {
        $root = rtrim($documentRoot, DIRECTORY_SEPARATOR);

        if (
            $path === $root
            || str_starts_with(
                $path,
                $root . DIRECTORY_SEPARATOR
            )
        ) {
            throw new \RuntimeException(
                'Log directory must be outside document root.'
            );
        }
    }
}
