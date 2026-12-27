<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Table 4.8: Test Cases for Donation Request */
class DonationRequestTest extends TestCase
{
    /** A fake database row, so no real database is needed. */
    private function donation(array $changes = []): array
    {
        return $changes + ['donor_id' => 1, 'quantity' => 10, 'approved_qty' => 4, 'status' => 'available'];
    }

    // 1. Quantity below one becomes one
    public function testQuantityBelowOneBecomesOne(): void
    {
        $this->assertSame(1, RequestValidator::normalizeQuantity(0));
        $this->assertSame(3, RequestValidator::normalizeQuantity(3));
    }

    // 2. Request for all remaining stock is allowed
    public function testRequestForAllRemainingStockIsAllowed(): void
    {
        $this->assertNull(RequestValidator::itemRequestError($this->donation(), 2, 6));
    }

    // 3. Donor cannot request own donation
    public function testDonorCannotRequestOwnDonation(): void
    {
        $this->assertStringContainsString('your own', RequestValidator::itemRequestError($this->donation(), 1, 1));
    }

    // 4. Unavailable donation is rejected
    public static function unavailableDonations(): array
    {
        return [
            'sold out'      => [['approved_qty' => 10]],
            'not available' => [['status' => 'not_available']],
        ];
    }

    #[DataProvider('unavailableDonations')]
    public function testUnavailableDonationIsRejected(array $changes): void
    {
        $error = RequestValidator::itemRequestError($this->donation($changes), 2, 1);

        $this->assertStringContainsString('no longer available', $error);
    }

    // 5. Cannot request more than remains
    public function testCannotRequestMoreThanRemains(): void
    {
        $this->assertSame(
            'Requested quantity (7) cannot exceed available quantity (6).',
            RequestValidator::itemRequestError($this->donation(), 2, 7)
        );
    }

    // 6. Aid request needs a message
    public function testAidRequestNeedsAMessage(): void
    {
        $this->assertTrue(RequestValidator::isValidAidRequest('Blankets', 'Clothing', 2, 'Dharan', 'Winter help'));
        $this->assertFalse(RequestValidator::isValidAidRequest('Blankets', 'Clothing', 2, 'Dharan', ''));
    }
}