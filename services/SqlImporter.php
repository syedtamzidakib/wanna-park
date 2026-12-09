<?php
/**
 * Runs a .sql dump statement by statement through PDO (used by setup-check.php and the tests).
 * Handles quoted strings and -- / # / block comments, so semicolons inside data are safe.
 */
declare(strict_types=1);

final class SqlImporter
{
    /** @return int number of statements executed */
    public static function run(PDO $pdo, string $sql, ?string $renameDatabase = null): int
    {
        if ($renameDatabase !== null) {
            $sql = str_replace(['`wanna_park`'], '`' . $renameDatabase . '`', $sql);
        }
        $n = 0;
        foreach (self::split($sql) as $stmt) {
            $pdo->exec($stmt);
            $n++;
        }
        return $n;
    }

    /** @return string[] */
    public static function split(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($quote !== null) {
                $buf .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $buf .= $sql[++$i];
                } elseif ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '\'' || $c === '"' || $c === '`') {
                $quote = $c;
                $buf .= $c;
            } elseif (($c === '-' && substr($sql, $i, 3) === '-- ') || $c === '#') {
                $nl = strpos($sql, "\n", $i);
                $i = $nl === false ? $len : $nl;
                $buf .= "\n";
            } elseif ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
            } elseif ($c === ';') {
                if (trim($buf) !== '') {
                    $out[] = trim($buf);
                }
                $buf = '';
            } else {
                $buf .= $c;
            }
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }
        return $out;
    }
}
