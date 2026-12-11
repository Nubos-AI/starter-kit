<?php

declare(strict_types=1);

namespace Tests\Support\PhpStan;

use Illuminate\Foundation\Testing\TestCase;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Type\FunctionParameterClosureThisExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

class PestClosureThisExtension implements FunctionParameterClosureThisExtension
{
    /** @var list<string> */
    protected array $functions = ['it', 'test', 'beforeEach', 'afterEach'];

    public function isFunctionSupported(FunctionReflection $functionReflection, ParameterReflection $parameter): bool
    {
        return $parameter->getName() === 'closure' && in_array($functionReflection->getName(), $this->functions, true);
    }

    public function getClosureThisTypeFromFunctionCall(FunctionReflection $functionReflection, FuncCall $functionCall, ParameterReflection $parameter, Scope $scope): ?Type
    {
        return new ObjectType(TestCase::class);
    }
}
