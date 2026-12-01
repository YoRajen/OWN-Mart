<?php

declare(strict_types=1);

use App\Models\ActivityLogs;
use App\Services\ActivityLogger;

require_once __DIR__ . '/bootstrap.php';
require_role('admin');

$esc = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$model = new ActivityLogs();
$pageSize = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageError = '';
$flash = $_SESSION['logs_flash'] ?? null;
unset($_SESSION['logs_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'purge') {
    $days = filter_var($_POST['retention_days'] ?? null, FILTER_VALIDATE_INT);
    if (!csrf_valid(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $_SESSION['logs_flash'] = ['type' => 'error', 'message' => 'The request expired. Please try again.'];
    } elseif ($days === false || $days < 30 || $days > 3650) {
        $_SESSION['logs_flash'] = ['type' => 'error', 'message' => 'Retention must be between 30 and 3650 days.'];
    } else {
        try {
            $deleted = $model->purgeOlderThan($days);
            activity_log('logs.retention_purge', [
                'description' => 'Old activity logs were purged by an administrator.',
                'details' => ['retention_days' => $days, 'deleted_count' => $deleted],
            ]);
            $_SESSION['logs_flash'] = [
                'type' => 'success',
                'message' => number_format($deleted) . ' log entries older than ' . $days . ' days were removed.',
            ];
        } catch (Throwable $exception) {
            error_log('Activity log retention purge failed: ' . get_class($exception));
            $_SESSION['logs_flash'] = ['type' => 'error', 'message' => 'Log retention could not be completed. Please try again.'];
        }
    }

    redirect('logs.php');
}

$dateFilterIsValid = static function (string $value): bool {
    if ($value === '') {
        return true;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year);
};

$filters = [
    'date_from' => is_string($_GET['date_from'] ?? null) ? trim($_GET['date_from']) : '',
    'date_to' => is_string($_GET['date_to'] ?? null) ? trim($_GET['date_to']) : '',
    'username' => is_string($_GET['username'] ?? null) ? trim($_GET['username']) : '',
    'level' => is_string($_GET['level'] ?? null) ? trim($_GET['level']) : '',
    'action' => is_string($_GET['action'] ?? null) ? trim($_GET['action']) : '',
    'entity_type' => is_string($_GET['entity_type'] ?? null) ? trim($_GET['entity_type']) : '',
    'entity_id' => is_string($_GET['entity_id'] ?? null) ? trim($_GET['entity_id']) : '',
];

if (!in_array($filters['level'], ['', 'info', 'warning', 'error'], true)) {
    $filters['level'] = '';
}
if (!$dateFilterIsValid($filters['date_from']) || !$dateFilterIsValid($filters['date_to'])
    || ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to'])) {
    $pageError = 'The date range is invalid. Enter valid dates with the start date on or before the end date.';
    $filters['date_from'] = '';
    $filters['date_to'] = '';
}

$filterOptions = ['users' => [], 'actions' => [], 'entities' => []];
$logs = [];
$total = 0;
$totalPages = 1;
$export = ($_GET['export'] ?? '') === 'csv' && $pageError === '';

try {
    $filterOptions = $model->getFilterOptions();
    $total = $model->countFilteredLogs($filters);
    $totalPages = max(1, (int) ceil($total / $pageSize));
    $page = min($page, $totalPages);

    if ($export) {
        $csv = (new ActivityLogger())->logToCSV($filters);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="activity-logs-' . date('Y-m-d') . '.csv"');
        echo $csv;
        exit;
    }

    $logs = $model->getFilteredLogs($filters, $pageSize, ($page - 1) * $pageSize);
} catch (Throwable $exception) {
    error_log('Activity log page query failed: ' . get_class($exception));
    $pageError = 'Activity logs could not be loaded. Check the database connection and try again.';
}

$queryFilters = array_filter($filters, static fn(string $value): bool => $value !== '');
$exportUrl = 'logs.php?' . http_build_query($queryFilters + ['export' => 'csv']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OWN Mart -- Log Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $esc($tbBase) ?>/assets/css/styles.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/styles.css') ?>">
    <style>
        .logs_page { width: min(1500px, 100%); margin: 0 auto; padding: 24px; }
        .logs_heading, .logs_toolbar, .logs_pager { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .logs_heading h1 { margin: 0; font-size: 24px; }
        .logs_card { margin-top: 18px; padding: 18px; background: var(--color-white); border: var(--retro-border-thick); box-shadow: var(--retro-shadow); }
        .logs_filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr)); gap: 12px; align-items: end; }
        .logs_filters label, .retention_form label { display: grid; gap: 5px; font-size: 12px; font-weight: 700; }
        .logs_filters input, .logs_filters select, .retention_form input { width: 100%; min-height: 38px; padding: 7px; border: var(--retro-border); background: var(--color-white); }
        .logs_button, .logs_pager a { display: inline-block; padding: 9px 13px; border: var(--retro-border); background: var(--color-orange); color: var(--color-black); font-weight: 700; text-decoration: none; cursor: pointer; }
        .logs_button.secondary { background: var(--color-white); }
        .logs_table_wrap { overflow-x: auto; margin-top: 16px; }
        .logs_table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .logs_table th, .logs_table td { padding: 10px 8px; border-bottom: 1px solid rgba(35, 61, 77, .2); text-align: left; vertical-align: top; }
        .logs_table th { background: var(--color-slate); color: var(--color-white); white-space: nowrap; }
        .logs_table td { overflow-wrap: anywhere; }
        .logs_level { display: inline-block; padding: 2px 6px; border: 1px solid currentColor; font: 700 11px var(--font-mono); text-transform: uppercase; }
        .logs_level.warning { color: #8a4b00; }
        .logs_level.error { color: #a32020; }
        .logs_details summary { cursor: pointer; font-weight: 700; }
        .logs_details pre { max-width: 380px; white-space: pre-wrap; overflow-wrap: anywhere; font: 11px var(--font-mono); }
        .logs_notice { margin: 14px 0; padding: 11px; border: var(--retro-border); background: #e7f4e8; }
        .logs_notice.error { background: #ffe3d6; }
        .logs_empty { text-align: center !important; padding: 28px !important; }
        .logs_pager { justify-content: center; margin-top: 16px; }
        .logs_pager a[aria-current="page"] { background: var(--color-slate); color: var(--color-white); }
        .retention_form { display: flex; align-items: end; gap: 12px; flex-wrap: wrap; }
        .retention_form label { width: 180px; }
        @media (max-width: 600px) { .logs_page { padding: 14px; } .logs_card { padding: 12px; } }
    </style>
</head>

<body>
    <?php require __DIR__ . '/includes/topbar.php'; ?>
    <main class="logs_page">
        <div class="logs_heading">
            <div>
                <h1>Activity Logs</h1>
                <p>Append-only audit history. <?= number_format($total) ?> matching entries.</p>
            </div>
            <a class="logs_button" href="<?= $esc($exportUrl) ?>">Export filtered CSV</a>
        </div>

        <?php if (is_array($flash)): ?>
            <div class="logs_notice<?= ($flash['type'] ?? '') === 'error' ? ' error' : '' ?>" role="status"><?= $esc($flash['message'] ?? '') ?></div>
        <?php endif; ?>
        <?php if ($pageError !== ''): ?>
            <div class="logs_notice error" role="alert"><?= $esc($pageError) ?></div>
        <?php endif; ?>

        <section class="logs_card" aria-label="Filter activity logs">
            <form method="get" class="logs_filters">
                <label>Date from
                    <input type="date" name="date_from" value="<?= $esc($filters['date_from']) ?>">
                </label>
                <label>Date to
                    <input type="date" name="date_to" value="<?= $esc($filters['date_to']) ?>">
                </label>
                <label>User
                    <select name="username">
                        <option value="">All users</option>
                        <?php foreach ($filterOptions['users'] as $username): ?>
                            <option value="<?= $esc($username) ?>"<?= $filters['username'] === $username ? ' selected' : '' ?>><?= $esc($username) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Level
                    <select name="level">
                        <option value="">All levels</option>
                        <?php foreach (['info', 'warning', 'error'] as $level): ?>
                            <option value="<?= $level ?>"<?= $filters['level'] === $level ? ' selected' : '' ?>><?= ucfirst($level) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Action
                    <select name="action">
                        <option value="">All actions</option>
                        <?php foreach ($filterOptions['actions'] as $action): ?>
                            <option value="<?= $esc($action) ?>"<?= $filters['action'] === $action ? ' selected' : '' ?>><?= $esc($action) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Entity type
                    <select name="entity_type">
                        <option value="">All entities</option>
                        <?php foreach ($filterOptions['entities'] as $entity): ?>
                            <option value="<?= $esc($entity) ?>"<?= $filters['entity_type'] === $entity ? ' selected' : '' ?>><?= $esc($entity) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Entity ID
                    <input type="text" name="entity_id" maxlength="50" value="<?= $esc($filters['entity_id']) ?>">
                </label>
                <div class="logs_toolbar">
                    <button class="logs_button" type="submit">Apply filters</button>
                    <a class="logs_button secondary" href="logs.php">Clear</a>
                </div>
            </form>
        </section>

        <section class="logs_card" aria-label="Activity log entries">
            <div class="logs_table_wrap">
                <table class="logs_table">
                    <thead>
                        <tr>
                            <th>Time</th><th>User</th><th>Level</th><th>Action</th>
                            <th>Entity</th><th>Description</th><th>Details</th><th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs === []): ?>
                            <tr><td class="logs_empty" colspan="8">No activity logs match these filters.</td></tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <?php
                                $decodedDetails = is_string($log['details'] ?? null)
                                    ? json_decode($log['details'], true)
                                    : $log['details'];
                                $detailText = is_array($decodedDetails)
                                    ? json_encode($decodedDetails, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                    : (string) ($log['details'] ?? '');
                                ?>
                                <tr>
                                    <td><?= $esc($log['created_at'] ?? '') ?></td>
                                    <td><?= $esc($log['username'] ?? 'Guest') ?></td>
                                    <td><span class="logs_level <?= $esc($log['level'] ?? '') ?>"><?= $esc($log['level'] ?? '') ?></span></td>
                                    <td><?= $esc($log['action'] ?? '') ?></td>
                                    <td><?= $esc(trim((string) ($log['entity_type'] ?? '') . ' ' . (string) ($log['entity_id'] ?? ''))) ?></td>
                                    <td><?= $esc($log['description'] ?? '') ?></td>
                                    <td>
                                        <?php if ($detailText !== ''): ?>
                                            <details class="logs_details">
                                                <summary>View</summary>
                                                <pre><?= $esc($detailText) ?></pre>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $esc($log['ip_address'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <nav class="logs_pager" aria-label="Log pages">
                    <?php for ($number = 1; $number <= $totalPages; $number++): ?>
                        <?php $pageUrl = 'logs.php?' . http_build_query($queryFilters + ['page' => $number]); ?>
                        <a href="<?= $esc($pageUrl) ?>"<?= $number === $page ? ' aria-current="page"' : '' ?>><?= $number ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </section>

        <section class="logs_card" aria-label="Log retention">
            <h2>Retention</h2>
            <p>Remove entries older than the selected period. This is the only supported log deletion.</p>
            <form method="post" class="retention_form" onsubmit="return confirm('Permanently remove logs older than this retention period?');">
                <input type="hidden" name="csrf" value="<?= $esc(csrf_token()) ?>">
                <input type="hidden" name="action" value="purge">
                <label>Keep logs for (days)
                    <input type="number" name="retention_days" min="30" max="3650" value="365" required>
                </label>
                <button class="logs_button" type="submit">Purge older logs</button>
            </form>
        </section>
    </main>
</body>
</html>
