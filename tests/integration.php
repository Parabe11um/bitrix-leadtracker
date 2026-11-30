<?php

declare(strict_types=1);

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Loader;
use Romb\LeadTracker\Admin\LeadList;
use Romb\LeadTracker\Agent;
use Romb\LeadTracker\ORM\LeadTable;
use Romb\LeadTracker\Service\StatusLink;
use Romb\LeadTracker\Service\StatusService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (
    $argc !== 3
    || $argv[2] !== '--confirm-empty-test-site'
) {
    fwrite(
        STDERR,
        "Usage: php integration.php DOCUMENT_ROOT "
        . "--confirm-empty-test-site\n"
    );

    exit(1);
}

$root = realpath($argv[1]);

if (
    $root === false
    || !is_file(
        $root . '/bitrix/modules/main/include/prolog_before.php'
    )
) {
    fwrite(STDERR, "Invalid document root.\n");
    exit(1);
}

$_SERVER['DOCUMENT_ROOT'] = $root;
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);

ob_start();

require $root
    . '/bitrix/modules/main/include/prolog_before.php';

ob_end_clean();

function check(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $name);
    }

    echo 'PASS: ' . $name . PHP_EOL;
}

check(
    Loader::includeModule('romb.leadtracker'),
    'MODULE_LOADED'
);

check(
    LeadList::count([]) === 0,
    'EMPTY_TEST_TABLE'
);

$connection = Application::getConnection();

$logDir = sys_get_temp_dir()
    . '/leadtracker-test-'
    . bin2hex(random_bytes(12));

$logFile = $logDir . '/overdue.log';

putenv('ROMB_LEADTRACKER_LOG_DIR=' . $logDir);

$failed = false;

$connection->startTransaction();

try {
    echo "\n===== ORM =====\n";

    $codes = [];
    $ids = [];

    for ($i = 0; $i < 25; $i++) {
        $hours = match ($i) {
            0 => 7,
            1 => 8,
            2 => 9,
            3 => 10,
            default => 0,
        };

        $code = 'A' . bin2hex(random_bytes(12));

        $result = LeadTable::add([
            'CODE' => $code,
            'RESULT_ID' => 2147483600 + $i,
            'WEBFORM_ID' => 2147483647,
            'DATE_CREATED' => new SqlExpression(
                'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ?i HOUR)',
                $hours
            ),
            'STATUS_ID' => $i === 3 ? 1 : 0,
            'IP' => '192.0.2.' . ($i + 1),
        ]);

        check(
            $result->isSuccess(),
            'TEST_RECORD_CREATED_' . ($i + 1)
        );

        $ids[] = (int) $result->getId();
        $codes[] = $code;
    }

    check(
        LeadList::count([]) === 25,
        'TOTAL_25_RECORDS'
    );

    echo "\n===== FILTERING AND PAGINATION =====\n";

    check(
        LeadList::count(
            LeadList::buildFilter([
                'LEAD_STATUS' => 'NEW',
            ])
        ) === 24,
        'NEW_FILTER'
    );

    check(
        LeadList::count(
            LeadList::buildFilter([
                'LEAD_STATUS' => 'PROCESSED',
            ])
        ) === 1,
        'PROCESSED_FILTER'
    );

    $pageIds = [];

    foreach ([0, 10, 20] as $offset) {
        $rows = LeadList::fetchPage(
            [],
            ['ID' => 'DESC'],
            $offset,
            10
        );

        check(
            count($rows) === ($offset === 20 ? 5 : 10),
            'PAGE_OFFSET_' . $offset
        );

        foreach ($rows as $row) {
            if (array_key_exists('CODE', $row)) {
                throw new RuntimeException(
                    'FAIL: SECRET_CODE_SELECTED'
                );
            }

            $pageIds[] = (int) $row['ID'];
        }
    }

    check(
        $pageIds === array_reverse($ids),
        'PAGINATION_COMPLETE_AND_ORDERED'
    );

    echo "PASS: SECRET_CODE_NOT_SELECTED\n";

    check(
        LeadList::normalizeOrder([
            'CODE' => 'ASC',
            'UNKNOWN' => 'DESC',
        ]) === ['ID' => 'DESC'],
        'SORT_WHITELIST'
    );

    echo "\n===== AGENT =====\n";

    check(
        Agent::logOverdueLeads() === 2,
        'TWO_OVERDUE_LEADS'
    );

    check(
        is_file($logFile),
        'LOG_CREATED'
    );

    $lines = file(
        $logFile,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    check(
        is_array($lines) && count($lines) === 2,
        'TWO_LOG_LINES'
    );

    $content = implode("\n", $lines);

    foreach ([1, 2] as $i) {
        check(
            str_contains(
                $content,
                'LEAD_ID=' . $ids[$i] . ' '
            ),
            'OVERDUE_LEAD_INCLUDED_' . $i
        );
    }

    foreach ([0, 3] as $i) {
        check(
            !str_contains(
                $content,
                'LEAD_ID=' . $ids[$i] . ' '
            ),
            'NON_OVERDUE_OR_PROCESSED_EXCLUDED_' . $i
        );
    }

    foreach ($codes as $code) {
        if (str_contains($content, $code)) {
            throw new RuntimeException(
                'FAIL: SECRET_CODE_LOGGED'
            );
        }
    }

    echo "PASS: SECRET_CODES_NOT_LOGGED\n";

    check(
        (fileperms($logDir) & 0777) === 0700,
        'LOG_DIRECTORY_PRIVATE'
    );

    check(
        (fileperms($logFile) & 0777) === 0600,
        'LOG_FILE_PRIVATE'
    );

    echo "\n===== STATUS LINK =====\n";

    check(
        StatusLink::build($codes[1])
            === StatusLink::getBaseUrl()
                . '/lead/'
                . $codes[1],
        'STATUS_LINK_GENERATED'
    );

    check(
        StatusService::markProcessed('invalid')
            === StatusService::NOT_FOUND,
        'INVALID_CODE_REJECTED'
    );

    $wrongCase = 'a' . substr($codes[1], 1);

    check(
        StatusService::markProcessed($wrongCase)
            === StatusService::NOT_FOUND,
        'CODE_CASE_SENSITIVE'
    );

    check(
        StatusService::markProcessed($codes[1])
            === StatusService::PROCESSED,
        'FIRST_PROCESSING'
    );

    check(
        StatusService::markProcessed($codes[1])
            === StatusService::ALREADY_PROCESSED,
        'REPEATED_PROCESSING'
    );

    $row = LeadTable::getByPrimary(
        $ids[1]
    )->fetch();

    check(
        (int) $row['STATUS_ID'] === 1,
        'STATUS_PERSISTED'
    );

    check(
        Agent::logOverdueLeads() === 1,
        'PROCESSED_LEAD_EXCLUDED'
    );

    check(
        LeadList::count([]) === 25,
        'NO_EXTRA_RECORDS'
    );

} catch (\Throwable $exception) {

    echo "TEST_FAILED: "
        . get_class($exception)
        . PHP_EOL;

    if (
        $exception instanceof RuntimeException
        && str_starts_with(
            $exception->getMessage(),
            'FAIL: '
        )
    ) {
        echo $exception->getMessage() . PHP_EOL;
    }

    $failed = true;

} finally {

    $connection->rollbackTransaction();

    echo "\nPASS: TRANSACTION_ROLLED_BACK\n";

    if (is_file($logFile)) {
        if (!unlink($logFile)) {
            $failed = true;
        }
    }

    if (is_dir($logDir)) {
        if (!rmdir($logDir)) {
            $failed = true;
        }
    }

    putenv('ROMB_LEADTRACKER_LOG_DIR');
}

check(
    LeadList::count([]) === 0,
    'FINAL_TABLE_EMPTY'
);

check(
    !file_exists($logDir),
    'TEMPORARY_LOG_REMOVED'
);

if ($failed) {
    exit(1);
}

echo "\n===== LEADTRACKER_INTEGRATION_TEST_PASSED =====\n";
