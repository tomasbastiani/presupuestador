<?php

namespace Tests\Unit;

use App\Services\Formula\FormulaEvaluator;
use App\Services\Formula\FormulaException;
use PHPUnit\Framework\TestCase;

class FormulaEvaluatorTest extends TestCase
{
    private FormulaEvaluator $ev;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ev = new FormulaEvaluator();
    }

    private function n(string $expr, array $vars = []): string
    {
        return (string) $this->ev->evaluateNumber($expr, $vars)->stripTrailingZeros();
    }

    public function test_basic_operations_with_exact_decimals(): void
    {
        $this->assertSame('32.5', $this->n('area * manos / rendimiento', ['area' => '162.5', 'manos' => 2, 'rendimiento' => 10]));
        $this->assertSame('0.3', $this->n('0.1 + 0.2'));
        $this->assertSame('10.4', $this->n('largo * alto', ['largo' => '4', 'alto' => '2,60']));
        $this->assertSame('7', $this->n('1 + 2 * 3'));
        $this->assertSame('9', $this->n('(1 + 2) * 3'));
        $this->assertSame('-2', $this->n('-2'));
        $this->assertSame('1', $this->n('7 % 3'));
        $this->assertSame('8', $this->n('2 ** 3'));
        $this->assertSame('0.3333333333', $this->n('1 / 3'));
    }

    public function test_allowed_functions(): void
    {
        $this->assertSame('11', $this->n('ceil(area / 15)', ['area' => '162.5']));
        $this->assertSame('10', $this->n('floor(10.9)'));
        $this->assertSame('3', $this->n('round(2.5)'));
        $this->assertSame('2.35', $this->n('round(2.345, 2)'));
        $this->assertSame('5', $this->n('max(1, 5, 3)'));
        $this->assertSame('1', $this->n('min(1, 5, 3)'));
        $this->assertSame('12', $this->n('ceil(4 / 0.40) + 1 + 1'));
    }

    public function test_conditions(): void
    {
        $this->assertTrue($this->ev->evaluateBool('aislacion == true', ['aislacion' => true]));
        $this->assertFalse($this->ev->evaluateBool('aislacion == true', ['aislacion' => false]));
        $this->assertFalse($this->ev->evaluateBool('caras == 2 and area > 11', ['caras' => '2', 'area' => '10.4']));
        $this->assertTrue($this->ev->evaluateBool('caras == 2 or area > 10', ['caras' => '2', 'area' => '10.4']));
        $this->assertTrue($this->ev->evaluateBool('not enduido', ['enduido' => false]));
        $this->assertSame('5', $this->n('enduido ? 10 : 5', ['enduido' => false]));
    }

    public function test_missing_variable_gives_clear_error(): void
    {
        try {
            $this->ev->evaluateNumber('area * manos', ['area' => 10]);
            $this->fail('Debió fallar');
        } catch (FormulaException $e) {
            $this->assertStringContainsString('Variable desconocida: "manos"', $e->getMessage());
        }

        $check = $this->ev->validate('largo * altura', ['largo', 'alto']);
        $this->assertFalse($check['valid']);
        $this->assertStringContainsString('altura', $check['error']);
    }

    public function test_dangerous_or_disallowed_expressions_are_rejected(): void
    {
        $bad = [
            'system("dir")',
            'exec("ls")',
            'constant("PHP_VERSION")',
            'area.foo',
            'area.delete()',
            '[1, 2]',
            '"a" ~ "b"',
            '1..3',
            'area matches "/x/"',
            'sqrt(4)',
            'eval("1")',
        ];
        foreach ($bad as $expr) {
            $check = $this->ev->validate($expr, ['area']);
            $this->assertFalse($check['valid'], "Debió rechazar: {$expr}");
        }
    }

    public function test_division_by_zero(): void
    {
        $this->expectException(FormulaException::class);
        $this->ev->evaluateNumber('area / rendimiento', ['area' => 10, 'rendimiento' => 0]);
    }

    public function test_validate_reports_used_variables(): void
    {
        $check = $this->ev->validate('area * caras / 2.88', ['area', 'caras', 'largo']);
        $this->assertTrue($check['valid']);
        $this->assertEqualsCanonicalizing(['area', 'caras'], $check['variables']);
    }
}
