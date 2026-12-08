<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Security\DatatablePermissionChecker;

final class DatatablePermissionCheckerTest extends TestCase
{
    public function test_a_datatable_without_permission_is_granted_to_anyone(): void
    {
        $authorizationChecker = new StubAuthorizationChecker(false);

        self::assertTrue(new DatatablePermissionChecker($authorizationChecker)->isGranted(new DatatableDefinition('users')));
        self::assertSame([], $authorizationChecker->asked);
    }

    public function test_a_permission_is_decided_on_the_definition(): void
    {
        $definition = new DatatableDefinition('accounts')->setPermission('ROLE_OWNER');
        $authorizationChecker = new StubAuthorizationChecker(false);

        self::assertFalse(new DatatablePermissionChecker($authorizationChecker)->isGranted($definition));
        self::assertSame([['ROLE_OWNER', $definition]], $authorizationChecker->asked);
    }

    public function test_a_permission_nothing_can_decide_is_an_error(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Datatable "accounts" names a permission');

        new DatatablePermissionChecker()->isGranted(new DatatableDefinition('accounts')->setPermission('ROLE_OWNER'));
    }
}
