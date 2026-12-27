<?php

/** Rules for recipients requesting donations. */
class RequestValidator
{
    public static function isValidId(int $id): bool
    {
        return $id > 0;
    }

    /** A quantity below 1 is treated as 1. */
    public static function normalizeQuantity(int $quantity): int
    {
        return max(1, $quantity);
    }

    public static function remainingQuantity(int $total, int $approved): int
    {
        return $total - $approved;
    }

    public static function isValidAidRequest(string $title, string $category, int $quantity, string $town, string $message): bool
    {
        return $title && !empty($category) && $quantity > 0 && $town && $message;
    }

    public static function isValidUpdate(int $requestId, int $quantity): bool
    {
        return self::isValidId($requestId) && $quantity >= 1;
    }

    /**
     * Checks a request against the donation row from the database.
     * $donation is false when no donation has the requested ID.
     * Returns an error message, or null when the request is allowed.
     */
    public static function itemRequestError(array|false $donation, int $userId, int $quantity): ?string
    {
        if (!$donation) {
            return 'Donation item not found.';
        }
        if ((int) $donation['donor_id'] === $userId) {
            return 'You cannot request your own donation item. Only other recipients can request it.';
        }
        $remaining = self::remainingQuantity((int) $donation['quantity'], (int) $donation['approved_qty']);
        if ($remaining <= 0 || $donation['status'] !== 'available') {
            return 'This item is no longer available as all stock has been donated.';
        }
        if ($quantity > $remaining) {
            return "Requested quantity ($quantity) cannot exceed available quantity ($remaining).";
        }
        return null;
    }
}