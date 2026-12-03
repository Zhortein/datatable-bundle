<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Definition;

use PHPUnit\Framework\TestCase;
use Zhortein\DatatableBundle\Context\DatatableContext;
use Zhortein\DatatableBundle\Definition\AjaxActionOptions;
use Zhortein\DatatableBundle\Definition\ChildContextValue;
use Zhortein\DatatableBundle\Definition\ChildDatatableDefinition;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Enum\AjaxActionSuccessStrategy;
use Zhortein\DatatableBundle\Enum\ExportFormat;
use Zhortein\DatatableBundle\Enum\FilterOperator;

final class DatatableDefinitionTest extends TestCase
{
    public function test_it_stores_basic_datatable_metadata(): void
    {
        $definition = new DatatableDefinition('users');

        $definition
            ->setEntityClass(\stdClass::class)
            ->setTranslationDomain('user')
            ->addColumn('e.id', visible: false, sortable: false, searchable: false)
            ->addColumn('e.email', label: 'Email', className: 'text-start')
            ->addColumn('e.enabled', type: 'boolean', negate: true, exportable: false)
        ;

        self::assertSame('users', $definition->getName());
        self::assertSame(\stdClass::class, $definition->getEntityClass());
        self::assertSame('user', $definition->getTranslationDomain());

        $columns = $definition->getColumns();

        self::assertArrayHasKey('e.id', $columns);
        self::assertArrayHasKey('e.email', $columns);
        self::assertFalse($columns['e.id']->isVisible());
        self::assertFalse($columns['e.id']->isSortable());
        self::assertFalse($columns['e.id']->isSearchable());
        self::assertSame('Email', $columns['e.email']->getLabel());
        self::assertSame('text-start', $columns['e.email']->getClassName());
        self::assertTrue($columns['e.enabled']->isNegated());
        self::assertFalse($columns['e.enabled']->getExportable());
    }

    public function test_it_stores_an_explicit_context(): void
    {
        $definition = new DatatableDefinition('users');
        $context = new DatatableContext(['locale' => 'fr']);

        self::assertSame([], $definition->getContext()->all());

        $definition->setContext($context);

        self::assertSame($context, $definition->getContext());
    }

    public function test_it_has_no_child_datatable_by_default(): void
    {
        $definition = new DatatableDefinition('orders');

        self::assertFalse($definition->hasChildDatatable());
        self::assertNull($definition->getChildDatatable());
    }

    public function test_it_stores_an_explicit_child_datatable_definition(): void
    {
        $definition = new DatatableDefinition('orders');
        $definition->setChildDatatable(
            name: 'order-lines',
            context: [
                'orderId' => ChildContextValue::row('id'),
                'tenant' => ChildContextValue::context('tenant'),
            ],
            expandLabel: 'Show order lines',
            collapseLabel: 'Hide order lines',
            maxDepth: 2,
        );

        $child = $definition->getChildDatatable();

        self::assertTrue($definition->hasChildDatatable());
        self::assertInstanceOf(ChildDatatableDefinition::class, $child);
        self::assertSame('order-lines', $child->getName());
        self::assertSame(['orderId', 'tenant'], array_keys($child->getContext()));
        self::assertSame('Show order lines', $child->getExpandLabel());
        self::assertSame('Hide order lines', $child->getCollapseLabel());
        self::assertSame(2, $child->getMaxDepth());
    }

    public function test_it_adds_a_non_queryable_computed_column(): void
    {
        $definition = new DatatableDefinition('users');

        $definition->addComputedColumn(
            name: 'status_label',
            valueResolver: 'status_label',
            label: 'Status',
            template: 'cell/status.html.twig',
            type: 'string',
            exportable: true,
        );

        $column = $definition->getColumns()['status_label'];

        self::assertTrue($column->isComputed());
        self::assertSame('status_label', $column->getValueResolver());
        self::assertFalse($column->isSortable());
        self::assertFalse($column->isSearchable());
        self::assertSame('cell/status.html.twig', $column->getTemplate());
        self::assertTrue($column->getExportable());
    }

    public function test_the_global_search_reads_the_fields_of_every_computed_column_naming_some(): void
    {
        $definition = new DatatableDefinition('orders');

        $definition
            ->addColumn('e.number')
            ->addColumn('e.paid', searchable: false)
            ->addComputedColumn('contents', 'contents', searchFields: ['line.label'])
            ->addComputedColumn('comments', 'comments', searchFields: ['e.userComment', 'e.adminComment'])
            ->addComputedColumn('price', 'price')
        ;

        self::assertSame(['e.number', 'line.label', 'e.userComment', 'e.adminComment'], $definition->getSearchFields());
    }

    public function test_it_stores_row_and_global_actions(): void
    {
        $definition = new DatatableDefinition('users');

        $definition
            ->addRowAction(
                'view',
                route: 'app_user_show',
                label: 'View',
                routeParameters: ['id' => 'id'],
                permission: 'USER_VIEW',
                ajax: new AjaxActionOptions(AjaxActionSuccessStrategy::RefreshRow),
            )
            ->addGlobalAction(
                'create',
                route: 'app_user_create',
                label: 'Create',
                permission: 'USER_CREATE',
                ajax: new AjaxActionOptions(AjaxActionSuccessStrategy::Redirect),
            )
        ;

        $rowActions = $definition->getRowActions();
        $globalActions = $definition->getGlobalActions();

        self::assertArrayHasKey('view', $rowActions);
        self::assertArrayHasKey('create', $globalActions);
        self::assertSame('app_user_show', $rowActions['view']->getRoute());
        self::assertSame(['id' => 'id'], $rowActions['view']->getRouteParameters());
        self::assertSame('USER_VIEW', $rowActions['view']->getPermission());
        self::assertSame(AjaxActionSuccessStrategy::RefreshRow, $rowActions['view']->getAjaxOptions()?->getSuccessStrategy());
        self::assertSame('app_user_create', $globalActions['create']->getRoute());
        self::assertSame('USER_CREATE', $globalActions['create']->getPermission());
        self::assertSame(AjaxActionSuccessStrategy::Redirect, $globalActions['create']->getAjaxOptions()?->getSuccessStrategy());
    }

    public function test_it_stores_permanent_filters(): void
    {
        $definition = new DatatableDefinition('users');

        $definition
            ->addPermanentFilter('e.deletedAt', FilterOperator::IsNull)
            ->addPermanentFilter('e.status', FilterOperator::Equals, 'enabled')
        ;

        $filters = $definition->getPermanentFilters();

        self::assertCount(2, $filters);
        self::assertSame('e.deletedAt', $filters[0]->getField());
        self::assertSame(FilterOperator::IsNull, $filters[0]->getOperator());
        self::assertSame('e.status', $filters[1]->getField());
        self::assertSame(FilterOperator::Equals, $filters[1]->getOperator());
        self::assertSame('enabled', $filters[1]->getValue());
    }

    public function test_it_stores_default_and_per_format_export_limits(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->setExportLimit(500)
            ->setExportLimit(100, ExportFormat::Xlsx)
        ;

        self::assertSame(500, $definition->getExportLimit());
        self::assertSame(500, $definition->getExportLimit(ExportFormat::Csv));
        self::assertSame(100, $definition->getExportLimit('xlsx'));
    }

    public function test_it_rejects_invalid_export_limit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DatatableDefinition('users')->setExportLimit(0);
    }
}
