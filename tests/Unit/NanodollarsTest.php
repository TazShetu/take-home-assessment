<?php

namespace Tests\Unit;

use App\Support\Nanodollars;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NanodollarsTest extends TestCase
{
    public function test_usd_strings_parse_exactly()
    {
        $this->assertSame(46_125_000, Nanodollars::fromUsd('0.046125000'));
        $this->assertSame(373_875_000, Nanodollars::fromUsd('0.373875'));
        $this->assertSame(1_000_000_000, Nanodollars::fromUsd('1'));

        // A trailing zero past nine places is still exact.
        $this->assertSame(46_125_000, Nanodollars::fromUsd('0.0461250000'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'a tenth of a nanodollar' => ['0.0000000001'],
            'not a number' => ['abc'],
            'empty' => [''],
            'padded' => [' 1.00'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_amounts_that_are_not_whole_nanodollars_are_rejected(string $usd)
    {
        $this->expectException(InvalidArgumentException::class);

        Nanodollars::fromUsd($usd);
    }

    public function test_nanodollars_format_as_exact_usd()
    {
        $this->assertSame('0.046125000', Nanodollars::toUsd(46_125_000));
        $this->assertSame('0.000000000', Nanodollars::toUsd(0));
    }

    public function test_display_rounds_for_people_only()
    {
        $this->assertSame('$0.0461', Nanodollars::display(46_125_000));
        $this->assertSame('$0.0723', Nanodollars::display(72_343_750));
        $this->assertSame('$0.47', Nanodollars::display(467_343_750, decimals: 2));
        $this->assertSame('-$0.0100', Nanodollars::display(-10_000_000));
    }
}
