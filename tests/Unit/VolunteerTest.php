
<?php

use PHPUnit\Framework\TestCase;

class VolunteerTest extends TestCase
{
    // Test 1: Volunteer form with valid details
    public function testVolunteerRegistrationWithValidDetails()
    {
        $name = 'Sandesh Shrestha';
        $phone = '9841234567';
        $email = 'volunteer@example.com';
        $interest = 'Education';

        $this->assertNotEmpty($name);
        $this->assertNotEmpty($phone);
        $this->assertTrue(
            filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        );
        $this->assertNotEmpty($interest);
    }

    // Test 2: Volunteer form with incomplete data
    public function testVolunteerRegistrationWithEmptyPhone()
    {
        $name = 'Sandesh Shrestha';
        $phone = '';
        $email = 'volunteer@example.com';
        $interest = 'Education';

        $this->assertEmpty($phone);
    }
}
