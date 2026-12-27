
<?php

class VolunteerValidator
{
    // Validate volunteer name
    public static function validateName($name)
    {
        return !empty(trim($name));
    }

    // Validate phone number (10 digits)
    public static function validatePhone($phone)
    {
        return preg_match('/^[0-9]{10}$/', $phone) === 1;
    }

    // Validate email address
    public static function validateEmail($email)
    {
        return filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        ) !== false;
    }

    // Validate interest area
    public static function validateInterestArea($interest)
    {
        return !empty(trim($interest));
    }

    // Validate all volunteer registration fields
    public static function validateRegistration(
        $name,
        $phone,
        $email,
        $interest
    ) {
        return self::validateName($name)
            && self::validatePhone($phone)
            && self::validateEmail($email)
            && self::validateInterestArea($interest);
    }
}
