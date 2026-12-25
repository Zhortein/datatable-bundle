<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Functional\Kernel;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Zhortein\DatatableBundle\Provider\DataProviderRegistry;
use Zhortein\DatatableBundle\ZhorteinDatatableBundle;

/**
 * An application that has Doctrine in vendor/ without registering DoctrineBundle.
 */
final class WithoutDoctrineTestKernel extends TestKernel
{
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new ZhorteinDatatableBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'zhortein-datatable-test-secret',
        ]);

        $container->services()
            ->alias('test.'.DataProviderRegistry::class, DataProviderRegistry::class)
            ->public()
        ;
    }

    public function getCacheDir(): string
    {
        return sprintf(
            '%s/zhortein-datatable-bundle/cache/without_doctrine_%s_%s',
            sys_get_temp_dir(),
            $this->environment,
            $this->debug ? 'debug' : 'nodebug',
        );
    }
}
