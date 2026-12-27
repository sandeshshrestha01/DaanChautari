
<?php

class AdminValidator
{
    // Validate admin email
    public static function validateEmail(string $email)
    {
        return filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        ) !== false;
    }

    // Validate password
    public static function validatePassword(string $password)
    {
        return strlen($password) >= 8;
    }

    // Validate admin role
    public static function validateRole(string $role)
    {
        $allowedRoles = ['admin', 'super_admin'];

        return in_array($role, $allowedRoles, true);
    }

    // Validate admin status
    public static function validateStatus(string $status)
    {
        $allowedStatuses = ['active', 'inactive'];

        return in_array($status, $allowedStatuses, true);
    }
}
