<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\Tests\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TypeLang\PhpDoc\DocBlock\Tag\InvalidTag;
use TypeLang\PhpDoc\DocBlock\Tag\SeeTag\SeeTag;
use TypeLang\PhpDoc\DocBlock\Tag\TypeAliasTag\TypeAliasTag;
use TypeLang\PhpDoc\DocBlock\Tag\TypedVariableTag;
use TypeLang\PhpDoc\Exception\MalformedTagException;
use TypeLang\PhpDoc\Tests\DocBlock\Tag\TagTestCase;

final class TagSpecificationParserTest extends TagTestCase
{
    /**
     * A url with a Cyrillic domain and path, spelled with escapes.
     */
    private const URL = "https://\u{43F}\u{440}\u{438}\u{43C}\u{435}\u{440}.\u{440}\u{444}"
        . "/\u{43F}\u{443}\u{442}\u{44C}";

    /**
     * @return iterable<non-empty-string, array{non-empty-string, non-empty-string}>
     */
    public static function multibyteDescriptionDataProvider(): iterable
    {
        yield 'guillemets after a version' => ['@since 1.0 «quoted»', '«quoted»'];
        yield 'fullwidth parenthesis after a type' => ['@return int （注）', '（注）'];
        yield 'cyrillic url followed by a description' => ['@see ' . self::URL . ' desc', 'desc'];
        yield 'nbsp between a variable and a description' => ["@param int \$a\u{A0}desc", 'desc'];
        yield 'bom between a variable and a description' => ["@param int \$a\u{FEFF}desc", 'desc'];
    }

    /**
     * @param non-empty-string $definition
     * @param non-empty-string $expectedDescription
     */
    #[Test]
    #[DataProvider('multibyteDescriptionDataProvider')]
    public function multibyteTextIsNeverCorrupted(string $definition, string $expectedDescription): void
    {
        $tag = self::parseTag($definition);

        self::assertNotInstanceOf(InvalidTag::class, $tag);
        self::assertNotNull($tag->description);
        self::assertSame($expectedDescription, (string) $tag->description);
        self::assertTrue(\mb_check_encoding((string) $tag, 'UTF-8'));
    }

    #[Test]
    public function nbspEndsTheVariableName(): void
    {
        $tag = self::parseTag("@param int \$a\u{A0}desc");

        self::assertInstanceOf(TypedVariableTag::class, $tag);
        self::assertSame('a', $tag->variable);
    }

    #[Test]
    public function unicodeUrlIsReadAsAWhole(): void
    {
        $tag = self::parseTag('@see ' . self::URL . ' desc');

        self::assertInstanceOf(SeeTag::class, $tag);
        self::assertSame('@see ' . self::URL . ' desc', (string) $tag);
    }

    /**
     * @return iterable<non-empty-string, array{non-empty-string}>
     */
    public static function unreadTailDataProvider(): iterable
    {
        yield 'unclosed shape' => ['@phpstan-type Foo array{a: int'];
        yield 'unclosed generic' => ['@phpstan-type Foo = array<int, desc'];
        yield 'dangling union' => ['@phpstan-type Foo = int|'];
        yield 'trailing words after check-type' => ['@psalm-check-type $a = int garbage here'];
        yield 'trailing words after import-type' => ['@phpstan-import-type A from B as C trailing junk'];
        yield 'trailing words after flow' => ['@psalm-flow TaintSink $x junk'];
        yield 'trailing words after taint sink' => ['@psalm-taint-sink html $x junk'];
    }

    /**
     * @param non-empty-string $definition
     */
    #[Test]
    #[DataProvider('unreadTailDataProvider')]
    public function unreadTailMakesTheTagInvalid(string $definition): void
    {
        $tag = self::parseTag($definition);

        self::assertInstanceOf(InvalidTag::class, $tag);
        self::assertInstanceOf(MalformedTagException::class, $tag->reason);
    }

    /**
     * @return iterable<non-empty-string, array{non-empty-string, string, non-empty-string}>
     */
    public static function failureLocationDataProvider(): iterable
    {
        yield 'missing variable followed by a tail' => [
            '@param int some long tail here',
            'some long tail here',
            'Malformed "@param" tag: expected a variable. The syntax is <Type>',
        ];
        yield 'missing variable at the end' => [
            '@param int',
            '',
            'Malformed "@param" tag: expected a variable. The syntax is <Type>',
        ];
        yield 'missing type followed by a tail' => [
            '@return <int> some tail',
            '<int> some tail',
            'Malformed "@return" tag: unexpected "<"',
        ];
        yield 'unclosed generic' => [
            '@var list<User',
            '<User',
            'Malformed "@var" tag: expected a whitespace before "<User". The syntax is <Type>',
        ];
        yield 'dot after a type' => [
            '@return int. Some text',
            '. Some text',
            'Malformed "@return" tag: expected a whitespace before ".". The syntax is <Type>',
        ];
        yield 'trailing words' => [
            '@psalm-taint-sink html $x junk',
            'junk',
            'Malformed "@psalm-taint-sink" tag: unexpected "junk", the tag takes no description. The syntax is',
        ];
    }

    /**
     * @param non-empty-string $definition
     * @param string $rest the tag body from the reported offset
     * @param non-empty-string $reason
     */
    #[Test]
    #[DataProvider('failureLocationDataProvider')]
    public function malformedTagPointsToTheFailure(string $definition, string $rest, string $reason): void
    {
        $tag = self::parseTag($definition);

        self::assertInstanceOf(InvalidTag::class, $tag);
        self::assertInstanceOf(MalformedTagException::class, $tag->reason);
        self::assertSame($rest, \rtrim(\substr($tag->reason->source, $tag->reason->offset)));
        self::assertStringContainsString($reason, $tag->reason->getMessage());
    }

    /**
     * @return iterable<non-empty-string, array{non-empty-string}>
     */
    public static function descriptionGluedToTheTagDataProvider(): iterable
    {
        yield 'unclosed generic' => ['@var list<User'];
        yield 'unclosed generic argument' => ['@return int<0,'];
        yield 'unclosed generic before a variable' => ['@var Foo<Bar $b long tail'];
        yield 'dot after a type' => ['@return int. Some text'];
        yield 'comma after a type' => ['@return int, Some text'];
        yield 'text after a variable' => ['@param int $a.desc'];
        yield 'colon after a type' => ['@return int: the count'];
        yield 'semicolon after a type' => ['@return int; the count'];
        yield 'comma between exceptions' => ['@throws FooException, BarException'];
        yield 'dot after a type at the end' => ['@return void.'];
    }

    /**
     * @param non-empty-string $definition
     */
    #[Test]
    #[DataProvider('descriptionGluedToTheTagDataProvider')]
    public function descriptionGluedToTheTagMakesItInvalid(string $definition): void
    {
        $tag = self::parseTag($definition);

        self::assertInstanceOf(InvalidTag::class, $tag);
        self::assertInstanceOf(MalformedTagException::class, $tag->reason);
    }

    /**
     * @return iterable<non-empty-string, array{non-empty-string}>
     */
    public static function descriptionSeparatorDataProvider(): iterable
    {
        yield 'space' => [' '];
        yield 'tab' => ["\t"];
        yield 'vertical tab' => ["\v"];
        yield 'form feed' => ["\f"];
        yield 'carriage return' => ["\r"];
        yield 'nul' => ["\0"];
        yield 'nbsp' => ["\u{A0}"];
        yield 'bom' => ["\u{FEFF}"];
    }

    /**
     * @param non-empty-string $separator
     */
    #[Test]
    #[DataProvider('descriptionSeparatorDataProvider')]
    public function anyWhitespaceSeparatesTheDescription(string $separator): void
    {
        $tag = self::parseTag('@param int $a' . $separator . 'desc');

        self::assertNotInstanceOf(InvalidTag::class, $tag);
        self::assertSame('desc', (string) $tag->description);
    }

    /**
     * @return iterable<non-empty-string, array{non-empty-string, non-empty-string, non-empty-string, string}>
     */
    public static function punctuationAfterAWordDataProvider(): iterable
    {
        yield 'colon after a variable' => ['@param int $a: the value', 'variable', 'a', ': the value'];
        yield 'comma after a variable' => ['@param int $a, the value', 'variable', 'a', ', the value'];
        yield 'dot after a variable' => ['@param int $a. The value', 'variable', 'a', '. The value'];
        yield 'semicolon after a variable' => ['@var int $a; comment', 'variable', 'a', '; comment'];
        yield 'comma after a variadic variable' => ['@param int ...$a, desc', 'variable', 'a', ', desc'];
        yield 'comma after a version' => ['@deprecated 2.0, use bar()', 'version', '2.0', ', use bar()'];
        yield 'colon after a version' => ['@since 1.0: added', 'version', '1.0', ': added'];
        yield 'comma after a url' => ['@see https://example.com, more', 'reference', 'https://example.com', ', more'];
        yield 'comma after a reference' => ['@see Foo::bar(), Baz', 'reference', 'Foo::bar()', ', Baz'];
        yield 'dot at the end' => ['@since 1.0.', 'version', '1.0', '.'];
    }

    /**
     * @param non-empty-string $definition
     * @param non-empty-string $property
     * @param non-empty-string $value
     */
    #[Test]
    #[DataProvider('punctuationAfterAWordDataProvider')]
    public function punctuationAfterAWordOpensTheDescription(
        string $definition,
        string $property,
        string $value,
        string $description,
    ): void {
        $tag = self::parseTag($definition);

        self::assertNotInstanceOf(InvalidTag::class, $tag);
        self::assertSame($value, (string) $tag->{$property});
        self::assertSame($description, (string) $tag->description);
    }

    #[Test]
    public function separatedTagPartsStayValid(): void
    {
        self::assertNotInstanceOf(InvalidTag::class, self::parseTag('@param int&$x'));
        self::assertNotInstanceOf(InvalidTag::class, self::parseTag('@param int...$x'));
        self::assertNotInstanceOf(InvalidTag::class, self::parseTag('@param string$x'));
    }

    #[Test]
    public function trailingWhitespaceIsNotATail(): void
    {
        $tag = self::parseTag("@phpstan-type Foo = int \u{A0} ");

        self::assertInstanceOf(TypeAliasTag::class, $tag);
    }

    #[Test]
    public function tailOfADescriptionGrammarBecomesTheDescription(): void
    {
        $tag = self::parseTag('@since 1.0 some tail here');

        self::assertNotInstanceOf(InvalidTag::class, $tag);
        self::assertNotNull($tag->description);
        self::assertSame('some tail here', (string) $tag->description);
    }
}
