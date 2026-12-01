<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DatabaseConnection;

class ActivityLogs extends BaseModel
{
    public function __construct(?DatabaseConnection $dbConnection = null)
    {
        $this->dbConnection = $dbConnection ?? DatabaseConnection::getConnectionInstance();
    }

    /**
     * Insert a new activity log entry into the database.
     * @param array<string, mixed> $log
     * @return void
     */
    public function insertLog(array $log): void
    {
        $this->dbConnection->query(
            'INSERT INTO activity_logs (
                user_id, username, level, action, entity_type, entity_id,
                description, details, ip_address, user_agent
             ) VALUES (
                :user_id, :username, :level, :action, :entity_type, :entity_id,
                :description, :details, :ip_address, :user_agent
             )',
            $log
        );
    }

    /**
     * Fetch activity logs from the database based on filters, with optional limit and offset.
     * @param array<string, string> $filters
     * @return array<int, array<string, mixed>>
     */
    public function getFilteredLogs(array $filters, ?int $limit = null, int $offset = 0): array
    {
        [$where, $params] = $this->buildFilterQuery($filters);
        $sql = 'SELECT * FROM activity_logs' . $where . ' ORDER BY created_at DESC, id DESC';

        if ($limit !== null) {
            $limit = max(1, min($limit, 500));
            $offset = max(0, $offset);
            $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }

        $this->dbConnection->query($sql, $params);
        return $this->dbConnection->getFetchResults();
    }

    /**
     * Count the number of activity logs that match the given filters.
     * @param array<string, string> $filters
     * @return int
     */
    public function countFilteredLogs(array $filters): int
    {
        [$where, $params] = $this->buildFilterQuery($filters);
        $this->dbConnection->query('SELECT COUNT(*) AS total FROM activity_logs' . $where, $params);
        return (int) ($this->dbConnection->getFetchResults()[0]['total'] ?? 0);
    }

    /** 
     * Export activity logs to a CSV string.
     * @param array<string, string> $filters
     * @return string
     */
    public function exportToCsv(array $filters): string
    {
        $rows = $this->getFilteredLogs($filters);
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Unable to allocate a CSV export stream.');
        }

        $headers = ['id', 'created_at', 'username', 'user_id', 'level', 'action', 'entity_type', 'entity_id', 'description', 'details', 'ip_address', 'user_agent'];
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            $values = [];
            foreach ($headers as $header) {
                $value = $row[$header] ?? '';
                if ($header === 'details' && is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $value = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    }
                }
                $value = (string) $value;
                if (preg_match('/^[\s]*[=+\-@]/', $value)) {
                    $value = "'" . $value;
                }
                $values[] = $value;
            }
            fputcsv($stream, $values, ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        if ($csv === false) {
            throw new \RuntimeException('Unable to read the CSV export stream.');
        }
        return $csv;
    }

    /**
     * Get distinct filter options for users, actions, and entities from the activity logs.
     * @return array{users: array<int, string>, actions: array<int, string>, entities: array<int, string>}
     */
    public function getFilterOptions(): array
    {
        $options = [];
        foreach ([
            'users' => 'SELECT DISTINCT username AS value FROM activity_logs WHERE username IS NOT NULL AND username <> \'\' ORDER BY username',
            'actions' => 'SELECT DISTINCT action AS value FROM activity_logs ORDER BY action',
            'entities' => 'SELECT DISTINCT entity_type AS value FROM activity_logs WHERE entity_type IS NOT NULL AND entity_type <> \'\' ORDER BY entity_type',
        ] as $key => $sql) {
            $this->dbConnection->query($sql);
            $options[$key] = array_map(
                static fn(array $row): string => (string) $row['value'],
                $this->dbConnection->getFetchResults()
            );
        }

        return $options;
    }

    /**
     * Purge activity logs older than the specified number of days.
     * @param int $days
     * @return int Number of rows deleted
     * @throws \InvalidArgumentException if $days is less than 1
     */
    public function purgeOlderThan(int $days): int
    {
        if ($days < 1) {
            throw new \InvalidArgumentException('Retention days must be greater than zero.');
        }

        $this->dbConnection->query(
            'DELETE FROM activity_logs WHERE created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . $days . ' DAY)'
        );
        return $this->dbConnection->getCount();
    }

    /**
     * Check if login attempts for a given username and IP address are rate-limited based on the specified maximum attempts and time window.
     * @param string $username
     * @param string $ipAddress
     * @param int $maxAttempts
     * @param int $windowSeconds
     * @return bool True if rate-limited, false otherwise
     */
    public function isLoginRateLimited(string $username, string $ipAddress, int $maxAttempts = 5, int $windowSeconds = 60): bool
    {
        $windowSeconds = max(1, min($windowSeconds, 86400));
        $this->dbConnection->query(
            'SELECT
                SUM(CASE WHEN username = :count_username THEN 1 ELSE 0 END) AS username_attempts,
                SUM(CASE WHEN ip_address = :count_ip_address THEN 1 ELSE 0 END) AS ip_attempts
             FROM activity_logs
             WHERE action = :action
               AND created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . $windowSeconds . ' SECOND)
               AND (username = :filter_username OR ip_address = :filter_ip_address)',
            [
                'action' => 'login.failed',
                'count_username' => $username,
                'count_ip_address' => $ipAddress,
                'filter_username' => $username,
                'filter_ip_address' => $ipAddress,
            ]
        );

        $counts = $this->dbConnection->getFetchResults()[0] ?? [];
        return max(
            (int) ($counts['username_attempts'] ?? 0),
            (int) ($counts['ip_attempts'] ?? 0)
        ) >= $maxAttempts;
    }

    /**
     * Build a SQL query and parameters for filtering activity logs.
     * @param array<string, string> $filters
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildFilterQuery(array $filters): array
    {
        $clauses = [];
        $params = [];
        $columns = [
            'username' => 'username',
            'level' => 'level',
            'action' => 'action',
            'entity_type' => 'entity_type',
            'entity_id' => 'entity_id',
        ];

        foreach ($columns as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $clauses[] = "{$column} = :{$key}";
                $params[$key] = $filters[$key];
            }
        }
        if (($filters['date_from'] ?? '') !== '') {
            $clauses[] = 'created_at >= :date_from';
            $params['date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (($filters['date_to'] ?? '') !== '') {
            $clauses[] = 'created_at <= :date_to';
            $params['date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        return [$clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses), $params];
    }
}
