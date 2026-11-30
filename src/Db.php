<?php
declare(strict_types=1);

/** Thin PDO wrapper. Works with SQLite and MySQL/MariaDB. */
final class Db
{
    public const TABLES = ['boards', 'threads', 'posts', 'bans', 'reports', 'staff', 'modlog', 'filters', 'banned_hashes', 'settings', 'logins', 'moves'];

    private PDO $pdo;
    private bool $sqlite;

    public function __construct(string $dsn, ?string $user = null, ?string $password = null)
    {
        $this->pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->sqlite = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($this->sqlite) {
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        } else {
            $this->pdo->exec('SET NAMES utf8mb4');
        }
    }

    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function one(string $sql, array $params = []): ?array
    {
        $statement = $this->run($sql, $params);
        $row = $statement->fetch();
        $statement->closeCursor();
        return $row === false ? null : $row;
    }

    public function lastId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function transaction(Closure $body): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $body();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function install(): void
    {
        $id = $this->sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INTEGER PRIMARY KEY AUTO_INCREMENT';
        $suffix = $this->sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $tables = [
            'boards' => 'id VARCHAR(10) PRIMARY KEY, title VARCHAR(100) NOT NULL, category VARCHAR(100) NOT NULL,
                settings TEXT NOT NULL, next_no INTEGER NOT NULL DEFAULT 0',
            'threads' => 'board VARCHAR(10) NOT NULL, no INTEGER NOT NULL, sticky INTEGER NOT NULL DEFAULT 0,
                closed INTEGER NOT NULL DEFAULT 0, archived_at INTEGER, bumped INTEGER NOT NULL, modified INTEGER NOT NULL,
                replies INTEGER NOT NULL DEFAULT 0, images INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (board, no)',
            'posts' => 'board VARCHAR(10) NOT NULL, no INTEGER NOT NULL, thread INTEGER NOT NULL, name VARCHAR(100) NOT NULL,
                trip VARCHAR(20) NOT NULL, capcode VARCHAR(10) NOT NULL, subject VARCHAR(100) NOT NULL, comment TEXT NOT NULL,
                time INTEGER NOT NULL, ip VARCHAR(45) NOT NULL, delpass VARCHAR(255) NOT NULL, poster_id VARCHAR(8) NOT NULL,
                filename VARCHAR(200) NOT NULL, tim VARCHAR(20) NOT NULL, ext VARCHAR(6) NOT NULL, fsize INTEGER NOT NULL,
                w INTEGER NOT NULL, h INTEGER NOT NULL, tn_w INTEGER NOT NULL, tn_h INTEGER NOT NULL,
                filehash VARCHAR(64) NOT NULL, spoiler INTEGER NOT NULL, filedeleted INTEGER NOT NULL,
                country VARCHAR(2) NOT NULL DEFAULT \'\', PRIMARY KEY (board, no)',
            'bans' => "id $id, ip VARCHAR(50) NOT NULL, board VARCHAR(10), reason TEXT NOT NULL, created INTEGER NOT NULL,
                expires INTEGER, staff VARCHAR(40) NOT NULL, warning INTEGER NOT NULL, seen INTEGER NOT NULL DEFAULT 0, appeal TEXT",
            'reports' => "id $id, board VARCHAR(10) NOT NULL, no INTEGER NOT NULL, reason VARCHAR(200) NOT NULL,
                ip VARCHAR(45) NOT NULL, staff VARCHAR(40) NOT NULL, time INTEGER NOT NULL",
            'staff' => "id $id, username VARCHAR(40) NOT NULL UNIQUE, passhash VARCHAR(255) NOT NULL,
                role VARCHAR(10) NOT NULL, boards VARCHAR(500) NOT NULL",
            'modlog' => "id $id, time INTEGER NOT NULL, staff VARCHAR(40) NOT NULL, action VARCHAR(40) NOT NULL, detail TEXT NOT NULL",
            'filters' => "id $id, pattern VARCHAR(200) NOT NULL, action VARCHAR(10) NOT NULL, replacement VARCHAR(200) NOT NULL",
            'banned_hashes' => 'filehash VARCHAR(64) PRIMARY KEY, added INTEGER NOT NULL',
            'settings' => 'name VARCHAR(40) PRIMARY KEY, value TEXT NOT NULL',
            'logins' => 'ip VARCHAR(45) NOT NULL, time INTEGER NOT NULL',
            'moves' => 'board VARCHAR(10) NOT NULL, no INTEGER NOT NULL, new_board VARCHAR(10) NOT NULL, new_no INTEGER NOT NULL,
                PRIMARY KEY (board, no)',
        ];
        foreach ($tables as $name => $columns) {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS $name ($columns)$suffix");
        }
        // Columns added since 1.0.0. Adding one that exists fails harmlessly.
        try {
            $this->pdo->exec("ALTER TABLE posts ADD COLUMN country VARCHAR(2) NOT NULL DEFAULT ''");
        } catch (PDOException) {
            // Already there.
        }
        foreach (['posts_thread ON posts (board, thread)', 'posts_ip ON posts (ip)', 'posts_hash ON posts (board, thread, filehash)'] as $index) {
            try {
                $this->pdo->exec("CREATE INDEX $index");
            } catch (PDOException) {
                // Already exists.
            }
        }
    }
}
