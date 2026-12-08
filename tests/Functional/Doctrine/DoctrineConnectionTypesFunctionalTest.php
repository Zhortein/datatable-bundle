<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Functional\Doctrine;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Types\JsonType;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Doctrine\DoctrineFieldTypeGuesser;
use Zhortein\DatatableBundle\Provider\DoctrineOrmDataProvider;
use Zhortein\DatatableBundle\Request\DatatableRequest;
use Zhortein\DatatableBundle\Tests\Functional\Fixtures\Entity\DoctrineUser;
use Zhortein\DatatableBundle\Tests\Functional\FunctionalTestCase;
use Zhortein\DatatableBundle\Tests\Functional\Kernel\TestKernel;

/**
 * A type is read from the connection of its entity: two connections may give one name to different types.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
#[RequiresMethod(Configuration::class, 'setTypeProvider')]
final class DoctrineConnectionTypesFunctionalTest extends FunctionalTestCase
{
    private ?EntityManagerInterface $entityManager = null;

    public function test_a_field_is_searchable_by_the_type_its_connection_gives_it(): void
    {
        $entityManager = $this->bootDoctrine();
        $guesser = self::getContainer()->get('test.'.DoctrineFieldTypeGuesser::class);
        self::assertInstanceOf(DoctrineFieldTypeGuesser::class, $guesser);
        self::assertTrue($guesser->guess(DoctrineUser::class, 'email')->isSearchable());

        self::nameAnUnsearchableTypeString($entityManager);

        self::assertFalse($guesser->guess(DoctrineUser::class, 'email')->isSearchable());
    }

    public function test_the_global_search_compares_a_field_by_the_type_its_connection_gives_it(): void
    {
        $entityManager = $this->bootDoctrine();
        $entityManager->persist(new DoctrineUser(
            email: 'bob@example.test',
            displayName: 'Bob',
            enabled: true,
            createdAt: new \DateTimeImmutable('2026-01-02 10:00:00'),
        ));
        $entityManager->flush();
        $entityManager->clear();
        $managerRegistry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $managerRegistry);
        $provider = new DoctrineOrmDataProvider($managerRegistry);
        $definition = new DatatableDefinition('doctrine-users')->setEntityClass(DoctrineUser::class)->addColumn('e.email');
        $request = DatatableRequest::create(searchQuery: 'bob', pageSize: 10);
        self::assertSame(1, $provider->getData($definition, $request)->getFilteredItems());

        self::nameAnUnsearchableTypeString($entityManager);

        self::assertSame(0, $provider->getData($definition, $request)->getFilteredItems());
    }

    #[After]
    protected function dropSchema(): void
    {
        if (!$this->entityManager instanceof EntityManagerInterface) {
            return;
        }

        new SchemaTool($this->entityManager)->dropSchema([$this->entityManager->getClassMetadata(DoctrineUser::class)]);
        $this->entityManager->close();
        $this->entityManager = null;
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    private function bootDoctrine(): EntityManagerInterface
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        new SchemaTool($entityManager)->createSchema([$entityManager->getClassMetadata(DoctrineUser::class)]);

        return $entityManager;
    }

    /**
     * Has the connection alone name "string" a type the global search cannot compare.
     */
    private static function nameAnUnsearchableTypeString(EntityManagerInterface $entityManager): void
    {
        $configuration = $entityManager->getConnection()->getConfiguration();
        $types = iterator_to_array($configuration->getTypeProvider());

        $configuration->setTypeProvider(new TypeRegistry([...$types, Types::STRING => new JsonType()]));
    }
}
