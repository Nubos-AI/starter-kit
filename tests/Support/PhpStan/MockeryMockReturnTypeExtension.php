<?php

declare(strict_types=1);

namespace Tests\Support\PhpStan;

use Mockery;
use Mockery\MockInterface;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

class MockeryMockReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /** @var array<string, int> */
    protected array $mockedArgumentPositions = ['mock' => 0, 'spy' => 0, 'namedMock' => 1];

    /** @var list<string> */
    protected array $targetPrefixes = ['alias:', 'overload:'];

    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {}

    public function getClass(): string
    {
        return Mockery::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return array_key_exists($methodReflection->getName(), $this->mockedArgumentPositions);
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        $argument = $methodCall->getArgs()[$this->mockedArgumentPositions[$methodReflection->getName()]] ?? null;

        if ($argument === null) {
            return null;
        }

        $argumentType = $scope->getType($argument->value);
        $mockedTypes = $argumentType->isObject()->yes() ? [$argumentType] : $this->classTypesOf($argumentType);

        if ($mockedTypes === []) {
            return null;
        }

        return TypeCombinator::intersect(new ObjectType(MockInterface::class), ...$mockedTypes);
    }

    /**
     * @return list<Type>
     */
    private function classTypesOf(Type $argumentType): array
    {
        $strings = $argumentType->getConstantStrings();

        if (count($strings) !== 1) {
            return [];
        }

        $types = [];

        foreach (explode(',', $strings[0]->getValue()) as $target) {
            $className = $this->classNameOf($target);

            if ($className === null) {
                return [];
            }

            $types[] = new ObjectType($className);
        }

        return $types;
    }

    private function classNameOf(string $target): ?string
    {
        $className = trim((string) preg_replace('/\[.*\]$/', '', trim($target)));

        foreach ($this->targetPrefixes as $prefix) {
            if (str_starts_with($className, $prefix)) {
                $className = substr($className, strlen($prefix));
            }
        }

        return $className !== '' && $this->reflectionProvider->hasClass($className) ? $className : null;
    }
}
