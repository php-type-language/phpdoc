<?php

declare(strict_types=1);

namespace TypeLang\PhpDoc\DocBlock\Combinator;

use TypeLang\Parser\Partial\SuccessfulParsedResult;
use TypeLang\Parser\TypeParser;
use TypeLang\PhpDoc\DocBlock\Reference\TypeReference;
use TypeLang\PhpDoc\Parser\Grammar\CombinatorInterface;
use TypeLang\PhpDoc\Parser\Grammar\Cursor;
use TypeLang\Type\TypeNode;

/**
 * Reads a type from the cursor, consuming exactly the part that forms
 * a valid type and leaving any trailing text (such as a description) untouched.
 *
 * The result pairs the parsed type with the source text it was read from.
 *
 * @template-implements CombinatorInterface<TypeReference>
 */
class TypeCombinator implements CombinatorInterface
{
    public const NAME = 'Type';

    /**
     * @var TypeParser<TypeNode>
     */
    private TypeParser $typeParser;

    public function __construct(TypeParser $typeParser)
    {
        $this->typeParser = $typeParser->forType();
    }

    public function __invoke(Cursor $cursor): TypeReference
    {
        $start = $cursor->getPosition();
        $source = $cursor->readRemainder();

        if ($source === '') {
            $cursor->fail('Expected a type');
        }

        $result = $this->typeParser->partial($source);

        // The rejection is reported at the place the type parser stopped at.
        $cursor->moveTo($start + $result->offset);

        if (!$result instanceof SuccessfulParsedResult) {
            $cursor->fail($result->message);
        }

        // The tolerant offset covers the whitespace up to the next token: the
        // trailing whitespace is trimmed off the preserved type text.
        $consumed = \rtrim(\substr($source, 0, $result->offset));

        if ($consumed === '') {
            $cursor->moveTo($start);
            $cursor->fail('Expected a type');
        }

        $cursor->moveTo($start + \strlen($consumed));

        // Punctuation glued to a type (`int, desc`, `void.`) makes it broken,
        // the `...` of a variadic parameter (`int...$x`) is not punctuation.
        if ($cursor->isBeforePunctuation() && $cursor->peek(3) !== '...') {
            $cursor->fail('Expected a whitespace before ' . $cursor->quoteNextWord());
        }

        $cursor->moveTo($start + $result->offset);

        return new TypeReference($result->type, $consumed);
    }
}
