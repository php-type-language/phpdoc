<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\DocBlock\Combinator;

use TypeLang\PhpDoc\DocBlock\Description\DescriptionInterface;
use TypeLang\PhpDoc\Parser\Description\DescriptionParserInterface;
use TypeLang\PhpDoc\Parser\Grammar\CombinatorInterface;
use TypeLang\PhpDoc\Parser\Grammar\Cursor;

/**
 * Reads the trailing description, consuming everything that is left and
 * delegating the parsing (including any inline tags) to the description parser.
 *
 * There is nothing to read when only whitespace is left, so wrap it in
 * {@see OptionalityRule} to make the description optional.
 *
 * A description is separated from the preceding part of the tag by
 * whitespace or opens with punctuation (`$a: the value`): in
 * `@var list<User` the `<User` is a broken type, not a description.
 *
 * @template-implements CombinatorInterface<DescriptionInterface>
 */
final class DescriptionCombinator implements CombinatorInterface
{
    public const NAME = 'Description';

    public function __construct(
        private readonly DescriptionParserInterface $descriptionParser,
    ) {}

    public function __invoke(Cursor $cursor): DescriptionInterface
    {
        if ($cursor->getPosition() > 0
            && !$cursor->isAfterWhitespace()
            && !$cursor->isBeforePunctuation()
        ) {
            $cursor->fail('Expected a whitespace before ' . $cursor->quoteNextWord());
        }

        $text = \rtrim($cursor->readRemainder());

        if ($text === '') {
            $cursor->fail('Expected a description');
        }

        return $this->descriptionParser->parse($text);
    }
}
