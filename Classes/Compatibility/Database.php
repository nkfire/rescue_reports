<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Compatibility;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final class Database
{
    /** Doctrine 2/3 use integers, Doctrine 4 uses an enum. */
    public static function integerArray(): int|ArrayParameterType
    {
        return class_exists(ArrayParameterType::class)
            ? ArrayParameterType::INTEGER : Connection::PARAM_INT_ARRAY;
    }

    public static function rows(object $result): iterable
    {
        return method_exists($result, 'iterateAssociative')
            ? $result->iterateAssociative() : $result->fetchAllAssociative();
    }
}
