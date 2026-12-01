<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\Parser\Grammar;

use TypeLang\PhpDoc\Parser\Grammar\Exception\NoMatchException;

/**
 * A reading position over a tag suffix that grammar rules consume from.
 *
 * The reading methods cover the shapes a rule usually needs (a word, an
 * identifier, a literal, a run of characters), so a rule rarely has to call
 * {@see moveTo()} by hand that is reserved for rewinding a speculative match.
 */
final class Cursor
{
    /**
     * The single-byte whitespace characters that separate words.
     */
    private const CHARS_WHITESPACE = " \t\n\r\0\x0B\x0C";

    /**
     * The lead bytes of the multibyte whitespace characters.
     */
    private const CHARS_WHITESPACE_LEAD = "\xC2\xEF";

    /**
     * The multibyte whitespace characters: NBSP (U+00A0) and BOM (U+FEFF).
     */
    private const SEQUENCES_WHITESPACE = ["\u{A0}", "\u{FEFF}"];

    /**
     * The punctuation of a sentence that may follow a word directly:
     * `$a: the value`, `2.0, use bar()`.
     */
    private const CHARS_PUNCTUATION = ',;:.';

    /**
     * The number of characters of a word quoted by {@see quoteNextWord()}.
     */
    private const QUOTED_WORD_LENGTH = 40;

    /**
     * @var int<0, max>
     */
    private readonly int $length;

    /**
     * The furthest position a match was rejected at, reported by
     * {@see getFailureOffset()} when the whole match fails.
     *
     * @var int<0, max>
     */
    private int $failurePosition = 0;

    /**
     * The message of the rejection at {@see $failurePosition}.
     */
    private string $failureReason = '';

    /**
     * The current position within the buffer.
     *
     * Reading advances it, {@see moveTo()} rewinds it to roll a speculative
     * match back.
     *
     * @var int<0, max>
     */
    private int $current = 0;

    /**
     * List of PHP identifier chars as string
     *
     * @var non-empty-string
     */
    private static string $phpIdentifierChars;

    public function __construct(
        private readonly string $buffer,
        /**
         * Byte offset of the buffer inside the source.
         *
         * @var int<0, max>
         */
        public readonly int $base = 0,
    ) {
        $this->length = \strlen($buffer);

        self::$phpIdentifierChars ??= self::createIdentifierChars();
    }

    /**
     * The current position within the buffer.
     *
     * @return int<0, max>
     */
    public function getPosition(): int
    {
        return $this->current;
    }

    /**
     * Rewinds the cursor to roll a speculative match back.
     *
     * @param int<0, max> $position
     */
    public function moveTo(int $position): void
    {
        $this->current = $position;
    }

    /**
     * The current byte offset within the source.
     *
     * @return int<0, max>
     */
    public function getOffset(): int
    {
        return $this->base + $this->current;
    }

    /**
     * The byte offset of the furthest {@see fail()}, the one to report when
     * the whole match fails.
     *
     * @return int<0, max>
     */
    public function getFailureOffset(): int
    {
        return $this->base + $this->failurePosition;
    }

    /**
     * The message of the furthest {@see fail()}, an empty string when there
     * is none.
     */
    public function getFailureReason(): string
    {
        return $this->failureReason;
    }

    /**
     * Whether the byte before the current position ends a whitespace
     * character, {@see false} at the start of the buffer.
     */
    public function isAfterWhitespace(): bool
    {
        if ($this->current === 0) {
            return false;
        }

        if (\strpos(self::CHARS_WHITESPACE, $this->buffer[$this->current - 1]) !== false) {
            return true;
        }

        foreach (self::SEQUENCES_WHITESPACE as $sequence) {
            $length = \strlen($sequence);

            if ($this->current >= $length
                && \substr_compare($this->buffer, $sequence, $this->current - $length, $length) === 0
            ) {
                return true;
            }
        }

        return false;
    }

    public function isEof(): bool
    {
        return $this->current >= $this->length;
    }

    /**
     * Returns the upcoming bytes without consuming them.
     */
    public function peek(int $length = 1): string
    {
        return \substr($this->buffer, $this->current, \max(0, $length));
    }

    /**
     * Consumes and returns up to $length bytes.
     */
    public function read(int $length): string
    {
        $value = \substr($this->buffer, $this->current, \max(0, $length));

        $this->moveTo($this->current + \strlen($value));

        return $value;
    }

    /**
     * Consumes and returns the leading run of $characters, or an empty string
     * when the current byte is not one of them.
     */
    public function readWhile(string $characters): string
    {
        return $this->read(\strspn($this->buffer, $characters, $this->current));
    }

    /**
     * Consumes and returns everything up to (but not including) the first of
     * $characters, or an empty string when the current byte is already one of
     * them.
     */
    public function readUntil(string $characters): string
    {
        return $this->read(\strcspn($this->buffer, $characters, $this->current));
    }

    /**
     * Consumes and returns the next whitespace-delimited word without the
     * trailing punctuation (`,`, `;`, `:`, `.`), or an empty string when
     * none is left. The punctuation stays unread.
     */
    public function readWord(): string
    {
        $start = $this->current;
        $word = \rtrim($this->readRun(self::CHARS_WHITESPACE, isStopSet: true), self::CHARS_PUNCTUATION);
        $this->current = $start + \strlen($word);

        return $word;
    }

    /**
     * Whether the current byte is punctuation that may follow a word
     * directly (`,`, `;`, `:`, `.`).
     */
    public function isBeforePunctuation(): bool
    {
        return !$this->isEof() && \strpos(self::CHARS_PUNCTUATION, $this->buffer[$this->current]) !== false;
    }

    /**
     * Returns the next whitespace-delimited word in double quotes for
     * a failure message, without consuming it. A word longer than
     * {@see self::QUOTED_WORD_LENGTH} characters is shortened with `...`.
     *
     * @return non-empty-string
     */
    public function quoteNextWord(): string
    {
        $start = $this->current;
        $word = $this->readRun(self::CHARS_WHITESPACE, isStopSet: true);
        $this->current = $start;

        $pattern = \sprintf('/^.{%d}(?=.)/su', self::QUOTED_WORD_LENGTH);

        if (\preg_match($pattern, $word, $match) === 1) {
            $word = $match[0] . '...';
        } elseif (\strlen($word) > self::QUOTED_WORD_LENGTH * 4) {
            // A word that is not valid UTF-8 is shortened by bytes.
            $word = \substr($word, 0, self::QUOTED_WORD_LENGTH) . '...';
        }

        return '"' . \addcslashes($word, '"') . '"';
    }

    /**
     * Consumes and returns a name (letters, digits, "_" and any multibyte
     * character), or an empty string when the current byte starts none.
     */
    public function readPhpIdentifier(): string
    {
        return $this->readRun(self::$phpIdentifierChars, isStopSet: false);
    }

    /**
     * Consumes and returns a namespaced name (a {@see readPhpIdentifier()} that
     * may also contain "\"), or an empty string when the current byte starts
     * none.
     */
    public function readPhpQualifiedName(): string
    {
        return $this->readRun('\\' . self::$phpIdentifierChars, isStopSet: false);
    }

    /**
     * Consumes and returns the leading run of the given `$characters` (or, with
     * `$isStopSet`, of everything but them). A multibyte whitespace character
     * ends the run, any other multibyte character is never split.
     *
     * The `$characters` mask must not contain the lead bytes of multibyte
     * whitespace.
     */
    private function readRun(string $characters, bool $isStopSet): string
    {
        $end = $this->current;

        while (true) {
            $end += match ($isStopSet) {
                true => \strcspn($this->buffer, $characters . self::CHARS_WHITESPACE_LEAD, $end),
                false => \strspn($this->buffer, $characters, $end),
            };

            if ($end >= $this->length
                || !self::isWhitespaceLead($this->buffer[$end])
                || $this->measureWhitespace($end) > 0
            ) {
                break;
            }

            // The lead byte of some other multibyte character.
            ++$end;
        }

        return $this->read($end - $this->current);
    }

    private static function isWhitespaceLead(string $byte): bool
    {
        return \strpos(self::CHARS_WHITESPACE_LEAD, $byte) !== false;
    }

    /**
     * Consumes $literal when it appears at the current position and reports
     * whether it did, leaving the cursor untouched otherwise.
     */
    public function readLiteral(string $literal): bool
    {
        $length = \strlen($literal);

        if ($length === 0) {
            return true;
        }

        if ($this->current + $length > $this->length
            || \substr_compare($this->buffer, $literal, $this->current, $length) !== 0
        ) {
            return false;
        }

        $this->moveTo($this->current + $length);

        return true;
    }

    /**
     * Advances over any leading whitespace.
     */
    public function skipWhitespace(): void
    {
        $end = $this->current;

        while (true) {
            $end += \strspn($this->buffer, self::CHARS_WHITESPACE, $end);

            $size = $this->measureWhitespace($end);

            if ($size === 0) {
                break;
            }

            $end += $size;
        }

        $this->moveTo($end);
    }

    /**
     * Returns the byte length of the multibyte whitespace character at the
     * given position, or zero when there is none.
     *
     * @param int<0, max> $position
     * @return int<0, 3>
     */
    private function measureWhitespace(int $position): int
    {
        foreach (self::SEQUENCES_WHITESPACE as $sequence) {
            if (\substr_compare($this->buffer, $sequence, $position, \strlen($sequence)) === 0) {
                return \strlen($sequence);
            }
        }

        return 0;
    }

    /**
     * Consumes and returns everything that is left.
     */
    public function readRemainder(): string
    {
        $rest = \substr($this->buffer, $this->current);

        $this->moveTo($this->length);

        return $rest;
    }

    /**
     * Rejects the input at the current position: the grammar rolls the cursor
     * back and tries the next alternative.
     *
     * The furthest rejection is remembered: it is the one reported when no
     * alternative fits. Of rejections at the same position the last one wins.
     *
     * @throws NoMatchException in case of the input does not fit
     */
    public function fail(string $message = ''): never
    {
        if ($this->current >= $this->failurePosition) {
            $this->failurePosition = $this->current;
            $this->failureReason = $message;
        }

        throw new NoMatchException($message);
    }

    /**
     * @return non-empty-string
     */
    private static function createIdentifierChars(): string
    {
        $mask = 'abcdefghijklmnopqrstuvwxyz'
            . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
            . '0123456789_';

        // Every byte above 0x7F is part of a multibyte (e.g. Unicode) name,
        // except the lead bytes of multibyte whitespace.
        for ($byte = 0x80; $byte <= 0xFF; ++$byte) {
            if (self::isWhitespaceLead(\chr($byte))) {
                continue;
            }

            $mask .= \chr($byte);
        }

        return $mask;
    }
}
