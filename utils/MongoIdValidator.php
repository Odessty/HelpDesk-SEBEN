<?php

declare(strict_types=1);

final class MongoIdValidator
{
    public static function isValid(string $id): bool
    {
        return preg_match('/\A[a-f\d]{24}\z/i', $id) === 1;
    }
}
