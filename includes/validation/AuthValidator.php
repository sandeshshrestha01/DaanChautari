<?php

/** Email and password rules for login and password reset. */
class AuthValidator
{
    public const MIN_PASSWORD_LENGTH = 6;

    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isLongEnough(string $password): bool
    {
        return strlen($password) >= self::MIN_PASSWORD_LENGTH;
    }

    public static function hasLoginCredentials(string $email, string $password): bool
    {
        return self::isValidEmail($email) && !empty($password);
    }

    /** Returns an error message, or null when the new password is acceptable. */
    public static function newPasswordError(string $password, string $confirm): ?string
    {
        if (empty($password)) {
            return 'Please enter a new password.';
        }
        if (!self::isLongEnough($password)) {
            return 'Password must be at least 6 characters long.';
        }
        if ($password !== $confirm) {
            return 'Passwords do not match.';
        }
        return null;
    }

    public static function validateEmail(string $email): bool
    {
        return self::isValidEmail($email);
    }

    public static function verifyPassword(string $password, string $hashedPassword): bool
    {
        return password_verify($password, $hashedPassword);
    }

    public static function validateLoginInput(string $email, string $password): bool
    {
        return self::hasLoginCredentials($email, $password);
    }
}