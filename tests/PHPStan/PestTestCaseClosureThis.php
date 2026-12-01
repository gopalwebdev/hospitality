<?php

namespace Tests\PHPStan;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Type\FunctionParameterClosureThisExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Tests\TestCase;

/**
 * Tells PHPStan what $this is inside a Pest test closure: the test case.
 *
 * Pest documents it as Pest\PendingCalls\TestCall, but binds the closure to
 * the test case when the test runs, and every feature test here is a
 * Tests\TestCase (tests/Pest.php). Read as TestCall, every $this->get(),
 * $this->seed() and $this->assertGuest() is an "undefined method"; read as
 * the test case, they are checked like any other call. Unit tests extend
 * PHPUnit's own case and do not use $this. Registered in phpstan.neon.
 */
final class PestTestCaseClosureThis implements FunctionParameterClosureThisExtension
{
    private const array FUNCTIONS = ['it', 'test', 'beforeEach', 'afterEach'];

    public function isFunctionSupported(FunctionReflection $functionReflection, ParameterReflection $parameter): bool
    {
        return in_array($functionReflection->getName(), self::FUNCTIONS, true)
            && $parameter->getName() === 'closure';
    }

    public function getClosureThisTypeFromFunctionCall(
        FunctionReflection $functionReflection,
        FuncCall $functionCall,
        ParameterReflection $parameter,
        Scope $scope,
    ): Type {
        return new ObjectType(TestCase::class);
    }
}
