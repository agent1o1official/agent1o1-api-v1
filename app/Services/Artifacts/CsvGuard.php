<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

/** Keep a spreadsheet program from running the cells of a delimited file as formulas, leaving the rest of the file as written. */
final class CsvGuard
{
    /** Put an apostrophe before every cell that would start a formula; numbers are left alone. */
    public static function protect(string $content, string $delimiter = ','): string
    {
        $bom = str_starts_with($content, "\xEF\xBB\xBF") ? "\xEF\xBB\xBF" : '';
        $content = substr($content, strlen($bom));
        $end = preg_quote($delimiter, '/');
        $pattern = '/\G("(?:[^"]++|"")*+"?)?([^'.$end.'\r\n]*+)('.$end.'|\r\n|\n|\r)?/';
        $safe = '';
        $offset = 0;
        $length = strlen($content);

        while ($offset < $length && preg_match($pattern, $content, $cell, 0, $offset) === 1 && $cell[0] !== '') {
            $quoted = $cell[1] ?? '';
            $rest = $cell[2] ?? '';
            $value = $quoted === '' ? $rest : str_replace('""', '"', (string) preg_replace('/^"|"$/', '', $quoted)).$rest;
            $written = $quoted.$rest;

            if (preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value)) {
                $written = $quoted === '' ? "'".$written : '"\''.substr($written, 1);
            }

            $safe .= $written.($cell[3] ?? '');
            $offset += strlen($cell[0]);
        }

        return $bom.$safe.substr($content, $offset);
    }
}
