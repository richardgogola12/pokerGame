<?php
declare(strict_types=1);
defined('POKER') or exit;

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            try {
                self::$pdo = new PDO(
                    "mysql:host={$c['host']};dbname={$c['name']};charset={$c['charset']}",
                    $c['user'],
                    $c['pass'],
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                        PDO::ATTR_TIMEOUT            => 5,
                    ]
                );
            } catch (PDOException $e) {
                // Pôvodná výnimka môže v stope niesť heslo, preto sa ďalej neposiela.
                throw new RuntimeException('Pripojenie k databáze zlyhalo (kód ' . $e->getCode() . '). ' . match ((int)$e->getCode()) {
                    1045, 1044 => 'Server neprijal meno alebo heslo z app/config.php.',
                    1049 => 'Databáza s týmto názvom neexistuje.',
                    2002, 2003, 2005 => 'Databázový server na tejto adrese neodpovedá. Skontrolujte host v app/config.php.',
                    default => 'Skontrolujte časť db v app/config.php.',
                });
            }
            self::$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    /** Uvoľní pripojenie, ďalší dotaz si otvorí nové. */
    public static function close(): void
    {
        if (self::$pdo && !self::$pdo->inTransaction()) {
            self::$pdo = null;
        }
    }

    public static function run(string $sql, array $args = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($args);
        return $st;
    }

    public static function all(string $sql, array $args = []): array
    {
        return self::run($sql, $args)->fetchAll();
    }

    public static function one(string $sql, array $args = []): ?array
    {
        return self::run($sql, $args)->fetch() ?: null;
    }

    public static function value(string $sql, array $args = []): mixed
    {
        $v = self::run($sql, $args)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Názvy tabuľky a stĺpcov pochádzajú vždy z kódu, nikdy zo vstupu. */
    public static function insert(string $table, array $row): int
    {
        $cols = implode(',', array_keys($row));
        $marks = implode(',', array_fill(0, count($row), '?'));
        self::run("INSERT INTO poker_game_$table ($cols) VALUES ($marks)", array_values($row));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, int $id, array $row): void
    {
        $set = implode(',', array_map(static fn($c) => "$c=?", array_keys($row)));
        self::run("UPDATE poker_game_$table SET $set WHERE id=?", [...array_values($row), $id]);
    }

    /** Transakcia, ktorá sa pri vzájomnom zablokovaní zopakuje. */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        for ($try = 1; ; $try++) {
            $pdo->beginTransaction();
            try {
                $result = $fn();
                $pdo->commit();
                return $result;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $locked = $e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1205, 1213], true);
                if (!$locked || $try >= 4) {
                    throw $e;
                }
                usleep(random_int(20_000, 80_000));
            }
        }
    }

    public static function isDuplicate(Throwable $e): bool
    {
        return $e instanceof PDOException && ($e->errorInfo[1] ?? 0) === 1062;
    }
}
