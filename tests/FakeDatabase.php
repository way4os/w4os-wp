<?php

/**
 * The database of WordPress as far as the tests need it: the calls of `$wpdb` the plugin makes, on a database in memory.
 */
final class FakeDatabase
{
    public string $prefix = 'wp_';

    public string $usermeta = 'wp_usermeta';

    public string $users = 'wp_users';

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $this->pdo->exec('CREATE TABLE wp_users (ID INTEGER PRIMARY KEY AUTOINCREMENT, user_login TEXT, user_email TEXT, display_name TEXT)');
        $this->pdo->exec('CREATE TABLE wp_usermeta (umeta_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, meta_key TEXT, meta_value TEXT)');
        $this->pdo->exec("CREATE TABLE wp_w4os_links (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, object_type TEXT NOT NULL DEFAULT 'avatar',
            uuid TEXT NOT NULL, origin TEXT NOT NULL DEFAULT '', is_default INTEGER NOT NULL DEFAULT 0, linked_at TEXT NOT NULL, UNIQUE (object_type, uuid))");
    }

    public function prepare(string $query, ...$values): string
    {
        $values = is_array($values[0] ?? null) ? $values[0] : $values;

        return (string) preg_replace_callback('/%[sd]/', function ($m) use (&$values) {
            $value = array_shift($values);

            return $m[0] === '%d' ? (string) (int) $value : $this->pdo->quote((string) $value);
        }, $query);
    }

    public function esc_like(string $text): string
    {
        return addcslashes($text, '_%\\');
    }

    public function get_results(string $query): array
    {
        return $this->pdo->query($query)->fetchAll(PDO::FETCH_OBJ);
    }

    public function get_col(string $query): array
    {
        return $this->pdo->query($query)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function get_var(string $query)
    {
        $value = $this->pdo->query($query)->fetchColumn();

        return $value === false ? null : $value;
    }

    public function query(string $query)
    {
        return $this->pdo->exec($query);
    }

    public function insert(string $table, array $row)
    {
        $statement = $this->pdo->prepare("INSERT INTO $table (".implode(',', array_keys($row)).') VALUES ('.implode(',', array_fill(0, count($row), '?')).')');

        return $statement->execute(array_values($row)) ? 1 : false;
    }

    public function delete(string $table, array $where)
    {
        $statement = $this->pdo->prepare("DELETE FROM $table WHERE ".implode(' AND ', array_map(fn ($column) => "$column = ?", array_keys($where))));

        return $statement->execute(array_values($where)) ? $statement->rowCount() : false;
    }
}
