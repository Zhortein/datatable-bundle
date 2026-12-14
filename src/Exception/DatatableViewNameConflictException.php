<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Exception;

/**
 * Another view of the owner already holds the name a view is created or renamed with.
 */
final class DatatableViewNameConflictException extends DatatableException
{
}
