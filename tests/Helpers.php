<?php

declare(strict_types=1);

// Helpers shared by the content and copy tests.

function siteRoot(string $path): string
{
    return dirname(__DIR__).'/'.$path;
}

function collapseSpaces(string $text): string
{
    return trim((string) preg_replace('/\s+/', ' ', $text));
}

/**
 * Every quoted string in a TypeScript file, in order, with comment lines removed first.
 *
 * @return list<string>
 */
function typescriptStrings(string $path): array
{
    $source = (string) preg_replace('~^\s*//.*$~m', '', (string) file_get_contents(siteRoot($path)));
    preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/', $source, $matches, PREG_SET_ORDER);

    // Group 1 holds a single-quoted string, group 2 a double-quoted one.
    return array_map(
        static fn (array $match): string => stripslashes(isset($match[2]) && $match[2] !== '' ? $match[2] : $match[1]),
        $matches,
    );
}
