<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\View;

use PHPUnit\Framework\TestCase;
use Zhortein\DatatableBundle\Contract\DatatableViewAuthorizationCheckerInterface;
use Zhortein\DatatableBundle\Contract\DatatableViewProviderInterface;
use Zhortein\DatatableBundle\Enum\DatatableViewOperation;
use Zhortein\DatatableBundle\Exception\DatatableViewAccessDeniedException;
use Zhortein\DatatableBundle\State\DatatableState;
use Zhortein\DatatableBundle\View\AllowAllDatatableViewAuthorizationChecker;
use Zhortein\DatatableBundle\View\DatatableView;
use Zhortein\DatatableBundle\View\DatatableViewAuthorizationContext;
use Zhortein\DatatableBundle\View\DatatableViewManager;
use Zhortein\DatatableBundle\View\DatatableViewMetadata;
use Zhortein\DatatableBundle\View\DatatableViewScope;
use Zhortein\DatatableBundle\View\DatatableViewState;
use Zhortein\DatatableBundle\View\InMemoryDatatableViewProvider;

final class DatatableViewManagerTest extends TestCase
{
    public function test_authorized_operations_delegate_to_the_provider(): void
    {
        $manager = new DatatableViewManager(
            new InMemoryDatatableViewProvider(),
            new AllowAllDatatableViewAuthorizationChecker(),
        );
        $scope = DatatableViewScope::create('users', 'users-table');
        $view = $manager->create(
            $scope,
            'opaque-owner',
            'My view',
            DatatableViewState::create(DatatableState::create(searchQuery: 'alice')),
        );

        self::assertSame([$view->getMetadata()], $manager->list($scope, 'opaque-owner'));
        self::assertSame($view, $manager->load(
            $scope,
            'opaque-owner',
            $view->getMetadata()->getIdentifier(),
        ));
    }

    public function test_a_read_only_view_can_become_the_default_but_never_change(): void
    {
        $scope = DatatableViewScope::create('users', 'users-table');
        $view = new DatatableView(
            DatatableViewMetadata::create('shared-active', 'Active users', '1', readOnly: true),
            DatatableViewState::create(DatatableState::create()),
        );
        $defaultView = $view->withMetadata($view->getMetadata()->with(default: true));
        $provider = $this->createMock(DatatableViewProviderInterface::class);
        $provider->method('load')->willReturn($view);
        $provider->expects(self::never())->method('rename');
        $provider->expects(self::never())->method('update');
        $provider->expects(self::never())->method('delete');
        $provider->expects(self::once())->method('setDefault')->willReturn($defaultView);
        $manager = new DatatableViewManager($provider, new AllowAllDatatableViewAuthorizationChecker());

        self::assertSame($defaultView, $manager->setDefault($scope, 'opaque-owner', 'shared-active', '1'));

        $mutations = [
            static fn () => $manager->rename($scope, 'opaque-owner', 'shared-active', 'Renamed', '1'),
            static fn () => $manager->update($scope, 'opaque-owner', 'shared-active', $view->getState(), '1'),
            static fn () => $manager->delete($scope, 'opaque-owner', 'shared-active', '1'),
        ];

        foreach ($mutations as $mutation) {
            try {
                $mutation();
                self::fail('A read-only view must refuse the mutation.');
            } catch (DatatableViewAccessDeniedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_authorization_receives_the_opaque_owner_scope_operation_and_view(): void
    {
        $provider = new InMemoryDatatableViewProvider();
        $scope = DatatableViewScope::create('users', 'users-table');
        $view = $provider->create(
            $scope,
            'opaque-owner',
            'My view',
            DatatableViewState::create(DatatableState::create()),
        );
        $checker = new class implements DatatableViewAuthorizationCheckerInterface {
            public ?DatatableViewOperation $operation = null;
            public ?DatatableViewAuthorizationContext $context = null;

            public function isGranted(
                DatatableViewOperation $operation,
                DatatableViewAuthorizationContext $context,
            ): bool {
                $this->operation = $operation;
                $this->context = $context;

                return false;
            }
        };
        $manager = new DatatableViewManager($provider, $checker);

        try {
            $manager->load(
                $scope,
                'opaque-owner',
                $view->getMetadata()->getIdentifier(),
            );
            self::fail('A denied operation must throw.');
        } catch (DatatableViewAccessDeniedException) {
            self::assertSame(DatatableViewOperation::Load, $checker->operation);
            self::assertNotNull($checker->context);
            self::assertSame($scope, $checker->context->getScope());
            self::assertSame('opaque-owner', $checker->context->getOwnerIdentifier());
            self::assertSame($view, $checker->context->getView());
        }
    }
}
