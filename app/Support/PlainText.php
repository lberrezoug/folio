<?php

namespace App\Support;

/**
 * Patterns of the plain text typed in forms that end up in documents and e-mails. No control character
 * (C0, DEL, C1) and none of the invisible characters that forge lines or reverse the display order
 * (line and paragraph separators, bidirectional overrides and isolates). Zero-width joiners stay allowed:
 * Arabic and Persian scripts need them.
 */
final class PlainText
{
    private const FORBIDDEN = '\x{0000}-\x{001F}\x{007F}-\x{009F}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}';

    /** One line: no line break either. */
    public const LINE = '/\A[^'.self::FORBIDDEN.']*\z/u';

    /** Several lines: line breaks and tabs allowed. */
    public const TEXT = '/\A(?:[^'.self::FORBIDDEN.']|[\n\r\t])*\z/u';
}
