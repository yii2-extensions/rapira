<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests;

use Internal\Path;
use Rapira\Sdk\Testing\Double\Http\FakeExchange;
use ReflectionMethod;
use Testo\Assert;
use Testo\Core\Context\{CaseInfo, TestInfo, TestResult};
use Testo\Core\Context\Identity\SuiteIdentity;
use Testo\Core\Definition\{CaseDefinition, TestDefinition};
use Testo\Core\Value\{Status, TestType};
use Testo\Filter\Group;
use Testo\Test;
use yii2\extensions\rapira\tests\support\{StrictTestInterceptor, TestCase};

use function trigger_error;

use const E_USER_WARNING;

/**
 * Unit tests for the {@see StrictTestInterceptor} that fails a test on any PHP warning, notice or deprecation.
 */
#[Test]
#[Group('rapira')]
final class StrictTestInterceptorTest extends TestCase
{
    public function testWarningInsideAnActionFailsTheTestThatExpectsAnErrorPage(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            trigger_error('Raised by the action.', E_USER_WARNING);

            return 'probe';
        };

        $exchange = new FakeExchange();

        $result = new StrictTestInterceptor()->runTest(
            $this->testInfo(),
            function (TestInfo $info) use ($app, $exchange): TestResult {
                $this->dispatch($app, $exchange);

                return new TestResult($info, Status::Passed);
            },
        );

        Assert::same(
            $exchange->status,
            500,
            'Yii must still turn the warning into an error page, as in production.',
        );
        Assert::same(
            $result->status,
            Status::Failed,
            'Warning must not be hidden by the error page.',
        );
        Assert::string($result->failure?->getMessage() ?? '')
            ->contains(
                'Raised by the action.',
                'Failure must describe the warning.',
            );
    }

    /**
     * Describes a test for the interceptor, which only passes it on.
     */
    private function testInfo(): TestInfo
    {
        $case = new CaseDefinition('probe', TestType::Test->value, Path::create(__FILE__));

        return new TestInfo(
            'probe',
            new CaseInfo($case, new SuiteIdentity('probe')),
            new TestDefinition(new ReflectionMethod($this, 'testInfo')),
        );
    }
}
