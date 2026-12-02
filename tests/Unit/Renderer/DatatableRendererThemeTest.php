<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Renderer;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Zhortein\DatatableBundle\Contract\ThemeInterface;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Enum\CellType;
use Zhortein\DatatableBundle\Exception\ThemeNotFoundException;
use Zhortein\DatatableBundle\Renderer\DatatableRenderer;
use Zhortein\DatatableBundle\Theme\ThemeMetadata;
use Zhortein\DatatableBundle\Theme\ThemeRegistry;

final class DatatableRendererThemeTest extends TestCase
{
    use TranslatableRendererTestTrait;

    public function test_it_resolves_templates_and_presentation_through_the_selected_theme(): void
    {
        $theme = new readonly class implements ThemeInterface {
            public function getMetadata(): ThemeMetadata
            {
                return new ThemeMetadata('test', '@TestTheme', []);
            }

            public function getDefaultCellClassName(CellType $cellType): ?string
            {
                return CellType::Numeric === $cellType ? 'test-numeric' : null;
            }
        };

        self::assertSame('test|test-numeric', $this->renderWithTheme($theme, CellType::Numeric->value));
    }

    public function test_it_presents_a_date_column_to_a_theme_as_a_datetime_one(): void
    {
        $theme = new readonly class implements ThemeInterface {
            public function getMetadata(): ThemeMetadata
            {
                return new ThemeMetadata('test', '@TestTheme', []);
            }

            public function getDefaultCellClassName(CellType $cellType): string
            {
                return match ($cellType) {
                    CellType::Datetime => 'test-datetime',
                    default => throw new \UnexpectedValueException(sprintf('A theme written before 2.3 knows no %s cell.', $cellType->value)),
                };
            }
        };

        self::assertSame('test|test-datetime', $this->renderWithTheme($theme, 'date'));
    }

    public function test_it_fails_fast_when_the_selected_theme_is_not_registered(): void
    {
        $this->expectException(ThemeNotFoundException::class);

        new DatatableRenderer(
            new Environment(new FilesystemLoader()),
            theme: 'missing',
            themeRegistry: new ThemeRegistry([]),
        );
    }

    private function renderWithTheme(ThemeInterface $theme, string $columnType): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../Theme/templates', 'TestTheme');
        $twig = new Environment($loader, [
            'strict_variables' => true,
            'autoescape' => 'html',
        ]);
        $this->addTranslationExtension($twig);

        $definition = new DatatableDefinition('values');
        $definition->addColumn('value', type: $columnType);
        $renderer = new DatatableRenderer(
            $twig,
            theme: 'test',
            themeRegistry: new ThemeRegistry([$theme]),
        );

        return trim($renderer->render($definition));
    }
}
