<?php

namespace Tests\Unit;

use App\Services\PricingCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PricingCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public static function goldenCasesProvider(): array
    {
        $path = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'shared'.DIRECTORY_SEPARATOR.'pricing_cases.json';
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $cases = [];
        foreach ($decoded['cases'] as $case) {
            $cases[$case['name']] = [$case['input'], $case['expected']];
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('goldenCasesProvider')]
    public function test_matches_shared_golden_pricing_cases(array $input, array $expected): void
    {
        $calculator = new PricingCalculator;

        $this->assertSame($expected, $calculator->calculate($input));
    }

    public function test_round_half_up_div_handles_boundaries_deterministically(): void
    {
        $this->assertSame(0, PricingCalculator::roundHalfUpDiv(0, 10000));
        $this->assertSame(0, PricingCalculator::roundHalfUpDiv(4999, 10000));
        $this->assertSame(1, PricingCalculator::roundHalfUpDiv(5000, 10000));
        $this->assertSame(1, PricingCalculator::roundHalfUpDiv(1, 2));
        $this->assertSame(0, PricingCalculator::roundHalfUpDiv(1, 3));
        $this->assertSame(1, PricingCalculator::roundHalfUpDiv(2, 3));
    }

    public function test_round_half_up_div_rejects_invalid_arguments(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PricingCalculator::roundHalfUpDiv(100, 0);
    }
}
