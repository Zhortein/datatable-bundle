<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Doctrine;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Types\TextType;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Zhortein\DatatableBundle\Doctrine\DoctrineSearchComparison;

final class DoctrineSearchComparisonTest extends TestCase
{
    #[RequiresMethod(Configuration::class, 'setTypeProvider')]
    public function test_it_searches_a_type_of_its_connection_extending_a_text_type_as_text(): void
    {
        $configuration = new Configuration();
        $configuration->setTypeProvider(new TypeRegistry(['trimmed_text' => new class extends TextType {}]));

        $comparison = DoctrineSearchComparison::of('trimmed_text', $configuration);

        self::assertSame('LOWER(e.comment) LIKE :search', $comparison?->condition('e.comment', 'search'));
        self::assertSame('%salade%', $comparison->parameter('Salade'));
    }

    public function test_it_finds_a_uuid_whole_without_lowering_its_column(): void
    {
        $comparison = DoctrineSearchComparison::of(Types::GUID, new Configuration());

        self::assertSame('e.token = :search', $comparison?->condition('e.token', 'search'));
        self::assertNull($comparison->parameter('0193'));
        self::assertSame('0193a3c2-7e2b-7c3a-9f1e-2b4d6c8e0a1f', $comparison->parameter('0193A3C2-7E2B-7C3A-9F1E-2B4D6C8E0A1F'));
    }

    public function test_it_does_not_search_a_json_field(): void
    {
        self::assertNull(DoctrineSearchComparison::of(Types::JSON, new Configuration()));
    }
}
