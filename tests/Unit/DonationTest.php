<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DonationTest extends TestCase
{
    public function testCompleteDonationIsValid(): void
    {
        $this->assertTrue(DonationValidator::isValid('School bags', 'Education', 5, 'Pokhara'));
    }

    public static function incompleteDonations(): array
    {
        return [
            'no title'          => ['', 'Food', 1, 'Pokhara'],
            'no category'       => ['Rice', '', 1, 'Pokhara'],
            'zero quantity'     => ['Rice', 'Food', 0, 'Pokhara'],
            'negative quantity' => ['Rice', 'Food', -3, 'Pokhara'],
            'no town'           => ['Rice', 'Food', 1, ''],
        ];
    }

    #[DataProvider('incompleteDonations')]
    public function testIncompleteDonationIsInvalid(string $title, string $category, int $quantity, string $town): void
    {
        $this->assertFalse(DonationValidator::isValid($title, $category, $quantity, $town));
    }

    public function testTextQuantityBecomesZero(): void
    {
        $this->assertSame(0, DonationValidator::parseQuantity('abc'));
    }

    public function testDecimalQuantityIsCutToAWholeNumber(): void
    {
        $this->assertSame(2, DonationValidator::parseQuantity('2.7'));
    }

    public function testDescriptionIsTrimmed(): void
    {
        $this->assertSame('Good condition', DonationValidator::cleanDescription("  Good condition \n"));
    }

    public function testDescriptionMayBeEmpty(): void
    {
        $this->assertSame('', DonationValidator::cleanDescription('   '));
    }

    public function testCustomCategoryReplacesOther(): void
    {
        $this->assertSame('Toys', DonationValidator::resolveCategory('Other', ' Toys '));
    }

    public function testCustomCategoryIsIgnoredForAListedCategory(): void
    {
        $this->assertSame('Food', DonationValidator::resolveCategory('Food', 'Toys'));
    }
}
