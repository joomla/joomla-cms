<?php

/**
 * @package     Joomla.Build
 * @subpackage  phpstan
 *
 * @copyright   (C) 2027 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\PHPStan\Rules;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Accessory\AccessoryLiteralStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/**
 * Ensures that an SQL query only consists of constants, numbers and values from quote(), quoteName() or bindArray().
 *
 * PHPStan has the type literal-string for constants. Database.stub declares it for the methods which quote a value.
 *
 * @implements Rule<MethodCall>
 */
class SqlQueryRule implements Rule
{
    /**
     * The methods which use their arguments as a part of the query without quoting them
     */
    private const METHODS = [
        'andwhere', 'call', 'castas', 'charlength', 'columns', 'dateadd', 'day', 'delete', 'exec', 'extendwhere', 'findinset', 'from',
        'group', 'having', 'hour', 'innerjoin', 'insert', 'isnulldatetime', 'join', 'leftjoin', 'length', 'minute', 'month', 'order',
        'orwhere', 'outerjoin', 'regexp', 'rightjoin', 'second', 'select', 'selectrownumber', 'set', 'setquery', 'union', 'unionall',
        'update', 'values', 'where', 'year',
    ];

    /**
     * The methods which quote or bind all arguments except for the first one
     */
    private const METHODS_FIRST_ARGUMENT = ['concatenate', 'groupconcat', 'wherein', 'wherenotin'];

    public function __construct(private ExprPrinter $printer)
    {
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->isQueryMethod($node, $scope)) {
            return [];
        }

        $args   = \in_array($node->name->toLowerString(), self::METHODS_FIRST_ARGUMENT, true) ? \array_slice($node->getArgs(), 0, 1) : $node->getArgs();
        $errors = [];

        foreach ($this->getUnsafeParts(array_map(fn ($arg) => $arg->value, $args), $scope) as $part) {
            $errors[] = RuleErrorBuilder::message('The SQL query contains a value which is not quoted: ' . $this->printer->printExpr($part))
                ->identifier('joomla.sqlQuery')
                ->line($part->getStartLine())
                ->tip('Use bind(), quote() or quoteName(), or cast a number with (int). The method escape() is not enough, because it does not add quotes.')
                ->build();
        }

        return $errors;
    }

    private function isQueryMethod(Expr $expr, Scope $scope): bool
    {
        if (
            !$expr instanceof MethodCall
            || !$expr->name instanceof Identifier
            || $expr->isFirstClassCallable()
            || !\in_array($expr->name->toLowerString(), [...self::METHODS, ...self::METHODS_FIRST_ARGUMENT], true)
        ) {
            return false;
        }

        $type = new UnionType([new ObjectType(DatabaseInterface::class), new ObjectType(QueryInterface::class)]);

        return $type->isSuperTypeOf($scope->getType($expr->var))->yes();
    }

    /**
     * Splits expressions into their parts and returns the ones which must not be used in a query.
     *
     * @param  Expr[]  $exprs
     *
     * @return Expr[]
     */
    private function getUnsafeParts(array $exprs, Scope $scope): array
    {
        $unsafe = [];

        foreach ($exprs as $expr) {
            if ($this->isSafe($scope->getType($expr))) {
                continue;
            }

            $parts = match (true) {
                $expr instanceof Expr\BinaryOp\Concat => [$expr->left, $expr->right],
                $expr instanceof Expr\Ternary         => [$expr->if ?? $expr->cond, $expr->else],
                $expr instanceof Expr\Cast\String_    => [$expr->expr],
                $expr instanceof Expr\Array_          => array_map(fn ($item) => $item->value, $expr->items),
                $expr instanceof InterpolatedString   => array_filter($expr->parts, fn ($part) => !$part instanceof InterpolatedStringPart),
                $this->isImplode($expr)               => array_map(fn ($arg) => $arg->value, $expr->getArgs()),
                // The columns of a list cannot come from the request, see ListModel::$listForbiddenList
                $this->isSelectState($expr) => [$expr->getArgs()[1]->value],
                // The arguments of such a method are checked on their own
                $this->isQueryMethod($expr, $scope) => [],
                default                             => null,
            };

            $unsafe = array_merge($unsafe, $parts === null ? [$expr] : $this->getUnsafeParts($parts, $scope));
        }

        return $unsafe;
    }

    private function isImplode(Expr $expr): bool
    {
        return $expr instanceof FuncCall
            && $expr->name instanceof Name
            && $expr->name->toLowerString() === 'implode'
            && \count($expr->getArgs()) === 2;
    }

    private function isSelectState(Expr $expr): bool
    {
        return $expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && $expr->name->toLowerString() === 'getstate'
            && \count($expr->getArgs()) === 2
            && $expr->getArgs()[0]->value instanceof Node\Scalar\String_
            && \in_array($expr->getArgs()[0]->value->value, ['list.select', 'item.select'], true);
    }

    private function isSafe(Type $type): bool
    {
        $safe = new UnionType([
            new IntersectionType([new StringType(), new AccessoryLiteralStringType()]),
            new IntegerType(),
            new FloatType(),
            new BooleanType(),
            new NullType(),
            new ObjectType(QueryInterface::class),
        ]);

        return TypeCombinator::union($safe, new ArrayType(new MixedType(), $safe))->isSuperTypeOf($type)->yes();
    }
}
