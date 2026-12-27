<?php

require_once __DIR__ . '/AuthValidator.php';

/** Rules for the public signup form. */
class RegistrationValidator
{
    private const REQUIRED = ['full_name', 'email', 'password', 'town', 'phone', 'address'];

    /** Returns an error message, or null when the form is valid. */
    public static function error(array $input): ?string
    {
        foreach (self::REQUIRED as $field) {
            if (empty($input[$field])) {
                return 'Please fill in all required fields.';
            }
        }
        if (!AuthValidator::isValidEmail($input['email'])) {
            return 'Please fill in all required fields.';
        }
        if ($input['password'] !== ($input['confirm_password'] ?? '')) {
            return 'Passwords do not match. Please try again.';
        }
        if (!AuthValidator::isLongEnough($input['password'])) {
            return 'Password must be at least 6 characters long.';
        }
        return null;
    }
}
