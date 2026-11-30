<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLogs;

class ActivityLogger
{
    /**
     * Write one audit event. Logging failures are reported to the PHP error log
     * and never propagated into the request that triggered the event.
     *
     * @param string $action The action being logged (e.g., 'user.login', 'order.created')
     * @param array<string, mixed> $event
     * @return bool True if the log was written successfully, false otherwise
     */
    public function log(string $action, array $event = []): bool
    {
        try {
            $user = \function_exists('current_user') ? \current_user() : null;
            $details = $event['details'] ?? [];
            $details = is_array($details) ? $this->removeSecrets($details) : [];
            $encodedDetails = $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR);

            $model = new ActivityLogs(DatabaseConnection::getConnectionInstance());
            $model->insertLog([
                    'user_id' => $event['user_id'] ?? $user['id'] ?? null,
                    'username' => $event['username'] ?? $user['username'] ?? null,
                    'level' => in_array($event['level'] ?? 'info', ['info', 'warning', 'error'], true)
                        ? ($event['level'] ?? 'info')
                        : 'info',
                    'action' => substr($action, 0, 50),
                    'entity_type' => isset($event['entity_type']) ? substr((string) $event['entity_type'], 0, 50) : null,
                    'entity_id' => isset($event['entity_id']) ? substr((string) $event['entity_id'], 0, 50) : null,
                    'description' => isset($event['description']) ? substr((string) $event['description'], 0, 500) : null,
                    'details' => $encodedDetails,
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
                ]);

            return true;
        } catch (\Throwable $exception) {
            $this->fallback($action, $exception);
            return false;
        }
    }

    /**
     * Keep callers of the earlier logger API working while they move to log().
     * @param ?int $userId
     * @param ?string $username
     * @param ?string $level
     * @param ?string $action
     * @param ?string $entity_type
     * @param ?string $entity_id
     * @param ?string $description
     * @param mixed $details
     * @param ?string $ip_address
     * @param ?string $user_agent
     * @return bool True if the log was written successfully, false otherwise
     */
    public function logActivity(
        ?int $userId = null,
        ?string $username = null,
        ?string $level = 'info',
        ?string $action = null,
        ?string $entity_type = null,
        ?string $entity_id = null,
        ?string $description = null,
        mixed $details = null,
        ?string $ip_address = null,
        ?string $user_agent = null
    ): bool {
        $decodedDetails = is_string($details) ? json_decode($details, true) : $details;
        if (!is_array($decodedDetails) || (is_string($details) && json_last_error() !== JSON_ERROR_NONE)) {
            $decodedDetails = [];
        }

        return $this->log($action ?? 'system.event', [
            'user_id' => $userId,
            'username' => $username,
            'level' => $level ?? 'info',
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'description' => $description,
            'details' => $decodedDetails,
        ]);
    }

    /**
     * Export activity logs to a CSV string.
     * @param array<string, string> $filters
     * @return string
     */
    public function logToCSV(array $filters): string
    {
        return (new ActivityLogs(DatabaseConnection::getConnectionInstance()))->exportToCsv($filters);
    }

    /**
     * Remove sensitive information from the given value.
     * @param mixed $value
     * @return mixed
     */
    private function removeSecrets(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $safe = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match('/password|passphrase|token|secret|credential|authorization|cookie|api[_-]?key|private[_-]?key|session[_-]?id/i', $key)) {
                continue;
            }
            $safe[$key] = $this->removeSecrets($item);
        }
        return $safe;
    }

    /**
     * Fallback logging mechanism in case the primary logging fails.
     * @param string $action
     * @param \Throwable $exception
     * @return void
     */
    private function fallback(string $action, \Throwable $exception): void
    {
        try {
            error_log(sprintf(
                'Activity log failure [%s]: %s: %s',
                substr($action, 0, 50),
                get_class($exception),
                $exception->getMessage()
            ));
        } catch (\Throwable) {
            // A broken PHP error-log destination must not break the original request either.
        }
    }
}
