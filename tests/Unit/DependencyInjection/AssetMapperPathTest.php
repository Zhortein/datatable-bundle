<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Zhortein\DatatableBundle\ZhorteinDatatableBundle;

final class AssetMapperPathTest extends TestCase
{
    private string $frameworkBundlePath;

    protected function setUp(): void
    {
        $this->frameworkBundlePath = sys_get_temp_dir().'/zhortein-datatable-framework-bundle-'.bin2hex(random_bytes(4));
        mkdir($this->frameworkBundlePath.'/Resources/config', 0o777, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->frameworkBundlePath.'/Resources/config/asset_mapper.php');
        rmdir($this->frameworkBundlePath.'/Resources/config');
        rmdir($this->frameworkBundlePath.'/Resources');
        rmdir($this->frameworkBundlePath);
    }

    public function test_it_maps_its_assets_when_the_asset_mapper_component_ships_its_own_bundle(): void
    {
        self::assertSame($this->assetsMapping(), $this->prependedFrameworkConfigs([
            'FrameworkBundle' => ['path' => $this->frameworkBundlePath],
            'AssetMapperBundle' => ['path' => '/vendor/symfony/asset-mapper'],
        ]));
    }

    public function test_it_maps_its_assets_when_the_framework_bundle_configures_the_asset_mapper(): void
    {
        touch($this->frameworkBundlePath.'/Resources/config/asset_mapper.php');

        self::assertSame($this->assetsMapping(), $this->prependedFrameworkConfigs([
            'FrameworkBundle' => ['path' => $this->frameworkBundlePath],
        ]));
    }

    public function test_it_maps_nothing_when_the_host_has_no_asset_mapper(): void
    {
        self::assertSame([], $this->prependedFrameworkConfigs([
            'FrameworkBundle' => ['path' => $this->frameworkBundlePath],
        ]));
    }

    /**
     * @param array<string, array{path: string}> $bundlesMetadata
     *
     * @return array<mixed>
     */
    private function prependedFrameworkConfigs(array $bundlesMetadata): array
    {
        $extension = new ZhorteinDatatableBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles_metadata', $bundlesMetadata);
        $extension->prepend($container);

        return $container->getExtensionConfig('framework');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assetsMapping(): array
    {
        return [['asset_mapper' => ['paths' => [\dirname(__DIR__, 3).'/assets' => '@zhortein/datatable-bundle']]]];
    }
}
