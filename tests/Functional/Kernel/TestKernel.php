<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Functional\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\ORM\Configuration as OrmConfiguration;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Zhortein\DatatableBundle\Action\ActionVisibilityCheckerInterface;
use Zhortein\DatatableBundle\Cell\CellValueResolverRegistry;
use Zhortein\DatatableBundle\Contract\ChildDatatableAuthorizationCheckerInterface;
use Zhortein\DatatableBundle\Contract\HttpTransportInterface;
use Zhortein\DatatableBundle\Contract\IconRendererInterface;
use Zhortein\DatatableBundle\Contract\IconResolverInterface;
use Zhortein\DatatableBundle\Doctrine\DoctrineDatatableDefinitionEnricher;
use Zhortein\DatatableBundle\Doctrine\DoctrineFieldTypeGuesser;
use Zhortein\DatatableBundle\Export\ExportWriterRegistry;
use Zhortein\DatatableBundle\Factory\DatatableDefinitionFactory;
use Zhortein\DatatableBundle\Icon\ConfiguredIconRenderer;
use Zhortein\DatatableBundle\Icon\CssClassIconRenderer;
use Zhortein\DatatableBundle\Icon\IconResolver;
use Zhortein\DatatableBundle\Preference\DatatablePreferenceProviderInterface;
use Zhortein\DatatableBundle\Provider\DataProviderRegistry;
use Zhortein\DatatableBundle\Renderer\DatatableRenderer;
use Zhortein\DatatableBundle\Tests\Functional\Fixtures\Entity\DoctrineUser;
use Zhortein\DatatableBundle\Tests\Functional\Fixtures\Provider\FunctionalHttpTransport;
use Zhortein\DatatableBundle\ZhorteinDatatableBundle;

class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new ZhorteinDatatableBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $doctrineUserFile = new \ReflectionClass(DoctrineUser::class)->getFileName();

        if (false === $doctrineUserFile) {
            throw new \LogicException(sprintf('Unable to locate file for "%s".', DoctrineUser::class));
        }

        $doctrineUserDirectory = dirname($doctrineUserFile);

        $container->extension('framework', [
            'test' => true,
            'secret' => 'zhortein-datatable-test-secret',
            'http_method_override' => false,
            'default_locale' => 'en',
            'translator' => [
                'default_path' => __DIR__.'/../../../translations',
                'fallbacks' => ['en'],
            ],
            'router' => [
                'utf8' => true,
            ],
        ]);

        $container->extension('twig', [
            'strict_variables' => true,
            'paths' => [
                __DIR__.'/../../../templates' => 'ZhorteinDatatable',
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'driver' => 'pdo_sqlite',
                'memory' => true,
                // Collects the executed SQL, which tests read where SQLite's results cannot show a clause
                'profiling' => true,
            ],
            'orm' => [
                'auto_mapping' => false,
                // ORM 4.0 builds a schema through the DBAL schema editor only, which ORM 3.8 lets a project opt into.
                ...(method_exists(OrmConfiguration::class, 'setUseSchemaEditorApi') ? ['use_schema_editor_api' => true] : []),
                'mappings' => [
                    'ZhorteinDatatableBundleTests' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => $doctrineUserDirectory,
                        'prefix' => 'Zhortein\\DatatableBundle\\Tests\\Functional\\Fixtures\\Entity',
                    ],
                ],
            ],
        ]);

        $services = $container->services()
            ->defaults()
            ->autowire()
            ->autoconfigure()
        ;

        $services
            ->load(
                'Zhortein\\DatatableBundle\\Tests\\Functional\\Fixtures\\',
                __DIR__.'/../Fixtures',
            )
            ->exclude(__DIR__.'/../Fixtures/Entity')
        ;

        $services
            ->alias('test.'.DataProviderRegistry::class, DataProviderRegistry::class)
            ->public()
        ;

        $services
            ->alias('test.'.DatatableDefinitionFactory::class, DatatableDefinitionFactory::class)
            ->public()
        ;

        $services
            ->alias('test.'.DoctrineFieldTypeGuesser::class, DoctrineFieldTypeGuesser::class)
            ->public()
        ;

        $services
            ->alias('test.'.DoctrineDatatableDefinitionEnricher::class, DoctrineDatatableDefinitionEnricher::class)
            ->public()
        ;

        $services
            ->alias('test.'.DatatablePreferenceProviderInterface::class, DatatablePreferenceProviderInterface::class)
            ->public()
        ;

        $services
            ->alias('test.'.ExportWriterRegistry::class, ExportWriterRegistry::class)
            ->public()
        ;

        $services
            ->alias('test.'.ActionVisibilityCheckerInterface::class, ActionVisibilityCheckerInterface::class)
            ->public()
        ;

        $services
            ->alias('test.'.ChildDatatableAuthorizationCheckerInterface::class, ChildDatatableAuthorizationCheckerInterface::class)
            ->public()
        ;

        $services
            ->alias('test.'.IconResolver::class, IconResolver::class)
            ->public()
        ;

        $services
            ->alias('test.'.IconResolverInterface::class, IconResolverInterface::class)
            ->public()
        ;

        $services
            ->alias('test.'.CssClassIconRenderer::class, CssClassIconRenderer::class)
            ->public()
        ;

        $services
            ->alias('test.'.ConfiguredIconRenderer::class, ConfiguredIconRenderer::class)
            ->public()
        ;

        $services
            ->alias('test.'.IconRendererInterface::class, IconRendererInterface::class)
            ->public()
        ;

        $services
            ->alias('test.'.DatatableRenderer::class, DatatableRenderer::class)
            ->public()
        ;

        $services
            ->alias('test.'.CellValueResolverRegistry::class, CellValueResolverRegistry::class)
            ->public()
        ;

        $services->alias(HttpTransportInterface::class, FunctionalHttpTransport::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/../../../config/routes.php');
        $routes
            ->add('test_article_preview', '/{_locale}/articles/{id}/{slug}/preview')
            ->methods(['GET'])
        ;
    }

    public function getCacheDir(): string
    {
        return sprintf(
            '%s/zhortein-datatable-bundle/cache/%s_%s',
            sys_get_temp_dir(),
            $this->environment,
            $this->debug ? 'debug' : 'nodebug',
        );
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/zhortein-datatable-bundle/logs';
    }
}
