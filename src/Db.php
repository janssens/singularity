<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $file = STORAGE . '/singularite.sqlite';
            self::$pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$pdo->exec('PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;');
            // Schéma idempotent (IF NOT EXISTS) : on vérifie la présence des tables plutôt que celle du fichier,
            // ce qui évite une course entre deux processus au premier démarrage.
            if (!self::$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'meta'")->fetchColumn()) {
                self::$pdo->exec('BEGIN IMMEDIATE');
                self::$pdo->exec(file_get_contents(ROOT . '/schema.sql'));
                self::$pdo->exec('COMMIT');
            }
            self::migrate(self::$pdo);
        }
        return self::$pdo;
    }

    /** Migrations de schéma, suivies par PRAGMA user_version. */
    private static function migrate(PDO $pdo): void
    {
        $v = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($v < 1) {
            // v1 : ajout de la visibilité 'prive' (SQLite ne sait pas modifier une contrainte CHECK : on reconstruit les tables)
            $pdo->exec('PRAGMA foreign_keys = OFF');
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                foreach (['users', 'images'] as $t) {
                    $sql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '$t'")->fetchColumn();
                    if (str_contains($sql, "'prive'")) continue;
                    $sql = str_replace("('public','restreint')", "('public','restreint','prive')", $sql);
                    $sql = preg_replace('/^CREATE TABLE\s+"?' . $t . '"?/i', "CREATE TABLE {$t}_v1", $sql);
                    $pdo->exec($sql);
                    $pdo->exec("INSERT INTO {$t}_v1 SELECT * FROM $t");
                    $pdo->exec("DROP TABLE $t");
                    $pdo->exec("ALTER TABLE {$t}_v1 RENAME TO $t");
                }
                $pdo->exec(file_get_contents(ROOT . '/schema.sql')); // recrée les index (IF NOT EXISTS)
                $pdo->exec('PRAGMA user_version = 1');
                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                $pdo->exec('ROLLBACK');
                throw $e;
            } finally {
                $pdo->exec('PRAGMA foreign_keys = ON');
            }
        }
    }

    public static function q(string $sql, array $p = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st;
    }

    public static function one(string $sql, array $p = []): ?array
    {
        $r = self::q($sql, $p)->fetch();
        return $r === false ? null : $r;
    }

    public static function all(string $sql, array $p = []): array
    {
        return self::q($sql, $p)->fetchAll();
    }

    public static function val(string $sql, array $p = [])
    {
        $r = self::q($sql, $p)->fetchColumn();
        return $r === false ? null : $r;
    }

    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $r = $fn();
            $pdo->exec('COMMIT');
            return $r;
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public static function meta(string $k, ?string $set = null): ?string
    {
        if ($set !== null) {
            self::q('INSERT INTO meta(k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, $set]);
            return $set;
        }
        $v = self::val('SELECT v FROM meta WHERE k = ?', [$k]);
        return $v === null ? null : (string)$v;
    }

    public static function homeDirty(): void
    {
        self::meta('home_dirty', '1');
    }
}
