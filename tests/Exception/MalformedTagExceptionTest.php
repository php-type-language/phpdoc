<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\Tests\Exception;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TypeLang\PhpDoc\Exception\MalformedTagException;
use TypeLang\PhpDoc\Tests\TestCase;

final class MalformedTagExceptionTest extends TestCase
{
    /**
     * @return iterable<non-empty-string, array{string, non-empty-string}>
     */
    public static function messageDataProvider(): iterable
    {
        yield 'without a reason' => ['', 'Malformed "@x" tag. The syntax is <Uri>'];
        yield 'reason after the tag' => [
            'Expected a URI',
            'Malformed "@x" tag: expected a URI. The syntax is <Uri>',
        ];
        yield 'abbreviation keeps its case' => [
            'URL is required',
            'Malformed "@x" tag: URL is required. The syntax is <Uri>',
        ];
        yield 'one letter reason' => ['X', 'Malformed "@x" tag: x. The syntax is <Uri>'];
    }

    #[Test]
    #[DataProvider('messageDataProvider')]
    public function messageNamesTheReasonBeforeTheSyntax(string $reason, string $expected): void
    {
        $e = MalformedTagException::becauseTagBodyIsMalformed('x', '<Uri>', 'body', reason: $reason);

        self::assertSame($expected, $e->getMessage());
    }
}
