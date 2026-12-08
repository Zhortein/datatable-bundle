<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Security;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;

/**
 * Tells whether the current user is granted the permission a datatable names to read its rows.
 */
final readonly class DatatablePermissionChecker
{
    public function __construct(
        private ?AuthorizationCheckerInterface $authorizationChecker = null,
    ) {
    }

    public function isGranted(DatatableDefinition $definition): bool
    {
        $permission = $definition->getPermission();

        if (null === $permission) {
            return true;
        }

        if (null === $this->authorizationChecker) {
            throw new \LogicException(sprintf('Datatable "%s" names a permission, which needs the authorization checker of Symfony Security.', $definition->getName()));
        }

        return $this->authorizationChecker->isGranted($permission, $definition);
    }
}
