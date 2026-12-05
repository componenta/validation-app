<?php

declare(strict_types=1);

namespace Componenta\Validation\App\Tests;

use Componenta\App\Build\ApplicationBuildOrchestrator;
use Componenta\ClassFinder\ClassIterator;
use Componenta\Tokenizer\ClassInfo;
use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Provider\ValidationProviderInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ValidatorMapBuildTest.php';

final class LiteralAttributeBuildTest extends TestCase
{
    public function testLiteralTraitAndPromotedAttributesKeepTheirNamesAndDiagnostics(): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);
        try {
            ValidatorMapBuildTest::container($root, 'production', new ClassIterator([new ClassInfo(LiteralAttributeDto::class)]))
                ->get(ApplicationBuildOrchestrator::class)->build();
            $map = ValidatorMapBuildTest::map($root);
            self::assertArrayHasKey(LiteralAttributeDto::class, $map);
            self::assertEquals(['title' => 'required', 'quantity' => 'int'], $map[LiteralAttributeDto::class]);

            foreach (['development', 'production'] as $mode) {
                $provider = ValidatorMapBuildTest::container($root, $mode, new ClassIterator([]))
                    ->get(ValidationProviderInterface::class);
                $validator = $provider->provide(LiteralAttributeDto::class);
                self::assertNotNull($validator);
                self::assertTrue($validator->validate(['title' => 'Entry', 'quantity' => 1]));
                $errors = $validator->validate(['quantity' => 'one']);
                self::assertInstanceOf(Violations::class, $errors);
                $title = $errors->groupByPath()['title'][0];
                $quantity = $errors->groupByPath()['quantity'][0];
                self::assertInstanceOf(Violation::class, $title);
                self::assertInstanceOf(Violation::class, $quantity);
                self::assertSame('validation.required', $title->messageId);
                self::assertSame('validation.is_int.not_int', $quantity->messageId);
            }
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }
}

trait LiteralAttributeFields
{
    #[Field('title')]
    #[Validate('required', as: 'ignored')]
    public string $label;
}

final class LiteralAttributeDto
{
    use LiteralAttributeFields;

    public function __construct(
        #[Validate(rules: 'int', as: null)]
        public int $quantity,
    ) {}
}
