<?php

namespace Tests\Unit\Domain;

use App\Domain\Catalogue\TitleService;
use App\Domain\Money;
use App\Enums\CopyStatus;
use Tests\TestCase;

class ValuesTest extends TestCase
{
    public function test_money_is_shown_in_dinars_with_three_decimals(): void
    {
        $this->assertSame('JOD 1.600', Money::format(1600));
        $this->assertSame('JOD 0.250', Money::format(250));
        $this->assertSame('JOD 0.000', Money::format(0));
        $this->assertSame('-JOD 5.000', Money::format(-5000));
    }

    public function test_isbn13_check_digit(): void
    {
        $this->assertTrue(TitleService::validIsbn13('9781449373320'));
        $this->assertTrue(TitleService::validIsbn13('9780262033848'));
        $this->assertFalse(TitleService::validIsbn13('9781449373321'));
        $this->assertFalse(TitleService::validIsbn13('1449373321'));
        $this->assertFalse(TitleService::validIsbn13('9771449373320'));
    }

    public function test_sort_names(): void
    {
        $this->assertSame('kleppmann, martin', TitleService::sortName('Martin  Kleppmann'));
        $this->assertSame('al khatib, omar', TitleService::sortName('Omar Al Khatib'));
        $this->assertSame('plato', TitleService::sortName('Plato'));
    }

    public function test_only_shelf_states_are_set_by_hand(): void
    {
        $this->assertSame([CopyStatus::Available, CopyStatus::InRepair, CopyStatus::Lost, CopyStatus::Withdrawn], CopyStatus::manual());
        $this->assertTrue(CopyStatus::OnLoan->isInCirculation());
        $this->assertFalse(CopyStatus::InRepair->isInCirculation());
    }
}
