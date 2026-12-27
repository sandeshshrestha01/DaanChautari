<?php

/** Rules for adding and editing a donation. */
class DonationValidator
{
    /** Uses the typed category when "Other" is selected. */
    public static function resolveCategory(string $category, string $custom): string
    {
        $custom = trim($custom);
        if (strtolower($category) === 'other' && !empty($custom)) {
            return $custom;
        }
        return $category;
    }

    public static function parseQuantity(mixed $value): int
    {
        return (int) $value;
    }

    /** The description is optional, so it is only trimmed. */
    public static function cleanDescription(string $description): string
    {
        return trim($description);
    }

    public static function isValid(string $title, string $category, int $quantity, string $town): bool
    {
        return $title && !empty($category) && $quantity > 0 && $town;
    }
}
