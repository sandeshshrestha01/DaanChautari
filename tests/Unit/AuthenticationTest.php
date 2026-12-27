
<?php

use PHPUnit\Framework\TestCase;

class AuthenticationTest extends TestCase
{
    // AUTH-01: Valid email
    public function testAcceptsValidEmail()
    {
        $this->assertTrue(
            AuthValidator::validateEmail(
                'subalupreti333@gmail.com'
            )
        );
    }

    // AUTH-02: Invalid emails
    public function testRejectsInvalidEmails()
    {
        $invalidEmails = [
            '',
            'subalupreti33gmail.com',
            'subalupreti333@gmail',
            '@example.com',
            'us er@example.com'
        ];

        foreach ($invalidEmails as $email) {
            $this->assertFalse(
                AuthValidator::validateEmail($email)
            );
        }
    }

    // AUTH-03: Valid login credentials
    public function testLoginWithValidDetails()
    {
        $email = 'subalupreti333@gmail.com';
        $password = 'subal12345';

        $this->assertTrue(
            AuthValidator::validateLoginInput(
                $email,
                $password
            )
        );
    }

    // AUTH-04:  empty password
    public function testRejectsWrongPasswordInput()
    {
        $this->assertFalse(
            AuthValidator::validateLoginInput(
                'subalupreti333@gmail.com',
                ''
            )
        );
    }
    // AUTH-06: Wrong password
    public function testRejectsWrongPassword()
    {
        $hashedPassword = password_hash(
            'subal12345',
            PASSWORD_DEFAULT
        );

        $this->assertFalse(
            AuthValidator::verifyPassword(
                'wrongpassword',
                $hashedPassword
            )
        );
    }

    // AUTH-06: Empty fields
    public function testRejectsEmptyFields()
    {
        $this->assertFalse(
            AuthValidator::validateLoginInput('', '')
        );
    }
}
