<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Renderer;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Renderer\DatatableRenderer;
use Zhortein\DatatableBundle\Result\DatatableResult;

final class DatatableRendererDatetimeLocalizationTest extends TestCase
{
    use TranslatableRendererTestTrait;

    public function test_it_renders_datetime_cell_through_datetime_formatter(): void
    {
        $renderer = new DatatableRenderer($this->createTwigEnvironment());

        $html = $renderer->renderBody(
            $this->createDefinition(),
            $this->createResult(),
        );

        self::assertStringContainsString('2026', $html);
        self::assertMatchesRegularExpression('/2:30|14:30/', $html);
    }

    public function test_it_renders_a_date_cell_without_its_time_and_a_time_cell_without_its_date(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('birthDate', type: 'date')
            ->addColumn('availableFrom', type: 'time')
        ;

        $html = new DatatableRenderer($this->createTwigEnvironment())->renderBody($definition, new DatatableResult(
            rows: [[
                'birthDate' => new \DateTimeImmutable('2026-05-09 00:00:00'),
                'availableFrom' => new \DateTimeImmutable('1970-01-01 14:30:00'),
            ]],
            totalItems: 1,
        ));

        preg_match_all('#<td[^>]*>\s*(.*?)\s*</td>#s', $html, $cells);
        [$date, $time] = $cells[1];

        self::assertStringContainsString('2026', $date);
        self::assertStringNotContainsString(':', $date);
        self::assertMatchesRegularExpression('/14:30|2:30/', $time);
        self::assertStringNotContainsString('1970', $time);
    }

    private function createDefinition(): DatatableDefinition
    {
        $definition = new DatatableDefinition('users');

        $definition->addColumn(
            name: 'createdAt',
            label: 'Created at',
            type: 'datetime',
        );

        return $definition;
    }

    private function createResult(): DatatableResult
    {
        return new DatatableResult(
            rows: [
                [
                    'createdAt' => new \DateTimeImmutable('2026-05-09 14:30:00'),
                ],
            ],
            totalItems: 1,
        );
    }

    private function createTwigEnvironment(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../../templates', 'ZhorteinDatatable');

        $twig = new Environment($loader, [
            'strict_variables' => true,
            'autoescape' => 'html',
        ]);

        $this->addTranslationExtension($twig);

        return $twig;
    }
}
