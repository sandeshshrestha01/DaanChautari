
<?php

use PHPUnit\Framework\TestCase;

class AdminTest extends TestCase
{
    
    public function testValidEmail()
    {
        $this->assertTrue(
            AdminValidator::validateEmail(
                'admin@example.com'
            )
        );
    }

    public function testInvalidEmail()
    {
        $this->assertFalse(
            AdminValidator::validateEmail(
                'invalid-email'
            )
        );
    }

    public function testValidPassword()
    {
        $this->assertTrue(
            AdminValidator::validatePassword(
                'Admin123'
            )
        );
    }

    public function testShortPassword()
    {
        $this->assertFalse(
            AdminValidator::validatePassword('12345')
        );
    }

    public function testValidRole()
    {
        $this->assertTrue(
            AdminValidator::validateRole('admin')
        );
    }

    public function testInvalidRole()
    {
        $this->assertFalse(
            AdminValidator::validateRole('donor')
        );
    }

    public function testValidStatus()
    {
        $this->assertTrue(
            AdminValidator::validateStatus('active')
        );
    }

    public function testInvalidStatus()
    {
        $this->assertFalse(
            AdminValidator::validateStatus('blocked')
        );
    }
}
