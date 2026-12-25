<?php
declare(strict_types=1);
defined('POKER') or exit;

final class Settings
{
    public static function get(string $name, string $default = ''): string
    {
        return (string)(Db::value('SELECT value FROM poker_game_settings WHERE name=?', [$name]) ?? $default);
    }

    public static function set(string $name, string $value): void
    {
        Db::run(
            'INSERT INTO poker_game_settings (name, value, updated_at) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=VALUES(updated_at)',
            [$name, $value, time()]
        );
    }

    public static function installed(): bool
    {
        try {
            return self::get('installed') === '1';
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1146) { // tabuľka ešte neexistuje
                return false;
            }
            throw $e;
        }
    }

    /** Spustí migrácie, ktoré ešte neprebehli. Vracia ich názvy. */
    public static function migrate(): array
    {
        try {
            $current = (int)self::get('schema', '0');
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1146) {
                throw $e;
            }
            $current = 0;
        }
        $done = [];
        $files = glob(APP . '/migrations/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $no = (int)basename($file);
            if ($no <= $current) {
                continue;
            }
            foreach (preg_split('/;\s*(\n|$)/', (string)file_get_contents($file)) as $sql) {
                if (trim($sql) !== '') {
                    try {
                        Db::pdo()->exec($sql);
                    } catch (PDOException $e) {
                        // Prerušená migrácia sa dá spustiť znova: stĺpec alebo index už existuje.
                        if (!in_array($e->errorInfo[1] ?? 0, [1060, 1061], true)) {
                            throw $e;
                        }
                    }
                }
            }
            self::set('schema', (string)$no);
            $done[] = basename($file);
        }
        return $done;
    }
}
