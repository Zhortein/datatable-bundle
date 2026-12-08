<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Security;

use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Grants or denies every attribute, and keeps what it was asked.
 */
final class StubAuthorizationChecker implements AuthorizationCheckerInterface
{
    /**
     * @var list<array{mixed, mixed}> each attribute with its subject
     */
    public array $asked = [];

    public function __construct(
        public bool $granted,
    ) {
    }

    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        $this->asked[] = [$attribute, $subject];

        return $this->granted;
    }
}
