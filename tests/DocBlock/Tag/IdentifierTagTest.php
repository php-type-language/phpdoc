<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\Tests\DocBlock\Tag;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TypeLang\PhpDoc\DocBlock\Tag\CodingStandardsTag\CodingStandardsTag;
use TypeLang\PhpDoc\DocBlock\Tag\IdentifierTag;
use TypeLang\PhpDoc\DocBlock\Tag\LanguageTag\LanguageTag;
use TypeLang\PhpDoc\DocBlock\Tag\PhpcsSuppressTag\PhpcsSuppressTag;
use TypeLang\PhpDoc\DocBlock\Tag\PsalmTaintEscapeTag\PsalmTaintEscapeTag;
use TypeLang\PhpDoc\DocBlock\Tag\PsalmTaintSourceTag\PsalmTaintSourceTag;
use TypeLang\PhpDoc\DocBlock\Tag\PsalmTaintUnescapeTag\PsalmTaintUnescapeTag;

final class IdentifierTagTest extends TagTestCase
{
    #[Test]
    public function parsesIdentifierWithoutDescription(): void
    {
        $tag = self::parseTag('@language SQL');

        self::assertInstanceOf(LanguageTag::class, $tag);
        self::assertSame('language', $tag->name);
        self::assertSame('SQL', $tag->identifier);
        self::assertNull($tag->description);
        self::assertSame('@language SQL', (string) $tag);
    }

    #[Test]
    public function parsesIdentifierWithDescription(): void
    {
        $tag = self::parseTag('@psalm-taint-escape html escaped by the template');

        self::assertInstanceOf(PsalmTaintEscapeTag::class, $tag);
        self::assertSame('html', $tag->identifier);
        self::assertSame('escaped by the template', (string) $tag->description);
        self::assertSame('@psalm-taint-escape html escaped by the template', (string) $tag);
    }

    #[Test]
    public function readsDottedSniffCode(): void
    {
        $tag = self::parseTag('@phpcsSuppress Standard.Category.Sniff.Code why');

        self::assertInstanceOf(PhpcsSuppressTag::class, $tag);
        self::assertSame('Standard.Category.Sniff.Code', $tag->identifier);
        self::assertSame('why', (string) $tag->description);
    }

    #[Test]
    public function readsHyphenatedCodingStandard(): void
    {
        $tag = self::parseTag('@codingStandards PSR-12');

        self::assertInstanceOf(CodingStandardsTag::class, $tag);
        self::assertSame('PSR-12', $tag->identifier);
    }

    /**
     * @param class-string<IdentifierTag> $expected
     */
    #[Test]
    #[DataProvider('identifierTagProvider')]
    public function identifierTagIsRecognized(string $name, string $expected): void
    {
        $tag = self::parseTag(\sprintf('@%s Foo', $name));

        self::assertInstanceOf($expected, $tag);
        self::assertInstanceOf(IdentifierTag::class, $tag);
        self::assertSame($name, $tag->name);
        self::assertSame('Foo', $tag->identifier);
    }

    /**
     * @return iterable<string, array{non-empty-string, class-string<IdentifierTag>}>
     */
    public static function identifierTagProvider(): iterable
    {
        yield '@language' => ['language', LanguageTag::class];
        yield '@phpcsSuppress' => ['phpcsSuppress', PhpcsSuppressTag::class];
        yield '@codingStandards' => ['codingStandards', CodingStandardsTag::class];
        yield '@psalm-taint-escape' => ['psalm-taint-escape', PsalmTaintEscapeTag::class];
        yield '@psalm-taint-source' => ['psalm-taint-source', PsalmTaintSourceTag::class];
        yield '@psalm-taint-unescape' => ['psalm-taint-unescape', PsalmTaintUnescapeTag::class];
    }
}
