<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RegistrationTest extends TestCase
{
    private function validUser(): array
    {
        return [
            'full_name'        => 'sandesh shrestha',
            'email'            => 'sandesh@gmail.com',
            'password'         => 'password123',
            'confirm_password' => 'password123',
            'town'             => 'Kathmandu',
            'phone'            => '9800000000',
            'address'          => 'Ward 5',
        ];
    }

    public function testValidUserInformationIsAccepted(): void
    {
        $this->assertNull(RegistrationValidator::error($this->validUser()));
    }

    public static function requiredFields(): array
    {
        return [['full_name'], ['email'], ['password'], ['town'], ['phone'], ['address']];
    }

    #[DataProvider('requiredFields')]
    public function testEveryRequiredFieldMustBeFilled(string $field): void
    {
        $input = $this->validUser();
        $input[$field] = '';

        $this->assertSame('Please fill in all required fields.', RegistrationValidator::error($input));
    }

    public function testInvalidEmailIsRejected(): void
    {
        $input = ['email' => 'not-an-email'] + $this->validUser();

        $this->assertNotNull(RegistrationValidator::error($input));
    }

    public function testPasswordsMustMatch(): void
    {
        $input = ['confirm_password' => 'different'] + $this->validUser();

        $this->assertSame('Passwords do not match. Please try again.', RegistrationValidator::error($input));
    }

    public function testShortPasswordIsRejected(): void
    {
        $input = ['password' => 'abc', 'confirm_password' => 'abc'] + $this->validUser();

        $this->assertSame('Password must be at least 6 characters long.', RegistrationValidator::error($input));
    }
}
