<?php

declare(strict_types=1);

namespace Componenta\Validation\App\Tests;

use Componenta\App\ConfigKey as AppConfigKey;
use Componenta\App\Build\PreparedBuild;
use Componenta\ClassFinder\ClassIterator;
use Componenta\DI\Exception\ResolutionException;
use Componenta\Validation\App\Build\ValidationBuilder;
use Componenta\Validation\App\Factory\ValidationProviderFactory;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Provider\ValidationProviderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/ValidatorMapBuildTest.php';

final class RequiredValidationMapTest extends TestCase
{
    #[DataProvider('malformedMaps')]
    public function testMalformedRequiredMapIsRejected(array $map, string $environment): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);
        $required = [ValidationBuilder::ARTIFACT_ID];

        try {
            $published = ValidatorMapBuildTest::publish($root, $map);
            $container = ValidatorMapBuildTest::container(
                $root, $environment, new ClassIterator([]), requiredArtifacts: $required,
            );
            $prepared = $container->service(AppConfigKey::PREPARED_BUILD, PreparedBuild::class);
            // The outer publication is valid and readable. The package reader must reject the domain shape.
            self::assertTrue($prepared->isRequired(ValidationBuilder::ARTIFACT_ID));
            self::assertSame($map, $prepared->read(ValidationBuilder::ARTIFACT_ID));
            self::assertSame($published->generation, $prepared->generation);

            try {
                (new ValidationProviderFactory())($container);
                self::fail('A malformed required map was accepted.');
            } catch (RuntimeException $error) {
                self::assertSame(
                    'Required build artifact "validation.rules" contains an invalid validation map.',
                    $error->getMessage(),
                );
            }

            // A runtime error must not unpublish or rewrite the selected generation.
            self::assertSame($published->generation, ValidatorMapBuildTest::store($root, $required)->load()?->generation);
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    #[DataProvider('malformedMaps')]
    public function testMalformedOptionalMapUsesNativeValidation(array $map, string $environment): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);

        try {
            $published = ValidatorMapBuildTest::publish($root, $map);
            $container = ValidatorMapBuildTest::container($root, $environment, new ClassIterator([]));
            $provider = $container->service(ValidationProviderInterface::class);
            $validator = $provider->provide(MapBuildDto::class);

            self::assertNotNull($validator);
            self::assertTrue($validator->validate(['name' => 'Ada']));
            $errors = $validator->validate([]);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertSame(['name'], array_keys($errors->groupByPath()));
            self::assertSame('validation.required', $errors->groupByPath()['name'][0]->messageId);
            self::assertSame($published->generation, ValidatorMapBuildTest::store($root)->load()?->generation);
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    public static function malformedMaps(): iterable
    {
        $maps = [
            'non-declaration entry' => [MapBuildDto::class => 42],
            'non-string rule' => [MapBuildDto::class => ['name' => false]],
            'empty service identifier' => [MapBuildDto::class => ''],
            'duplicate normalized class' => [
                MapBuildDto::class => ['name' => 'required'],
                strtolower(MapBuildDto::class) => ['other' => 'required'],
            ],
        ];

        foreach (['production', 'development'] as $environment) {
            foreach ($maps as $label => $map) {
                yield "$environment / $label" => [$map, $environment];
            }
        }
    }

    public function testConfiguredProviderPropagatesRequiredMapFailure(): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);

        try {
            ValidatorMapBuildTest::publish($root, [MapBuildDto::class => 42]);
            $container = ValidatorMapBuildTest::container(
                $root, 'production', new ClassIterator([]), requiredArtifacts: [ValidationBuilder::ARTIFACT_ID],
            );

            try {
                $container->service(ValidationProviderInterface::class);
                self::fail('The configured provider accepted a malformed required map.');
            } catch (ResolutionException $error) {
                $cause = $error->getPrevious();
                self::assertInstanceOf(RuntimeException::class, $cause);
                self::assertSame(
                    'Required build artifact "validation.rules" contains an invalid validation map.',
                    $cause->getMessage(),
                );
            }
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    #[DataProvider('environmentsAndPolicies')]
    public function testValidMapPreservesEnvironmentSelection(string $environment, bool $required): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);

        try {
            ValidatorMapBuildTest::publish($root, [MapBuildDto::class => ['other' => 'required']]);
            $container = ValidatorMapBuildTest::container(
                $root,
                $environment,
                new ClassIterator([]),
                requiredArtifacts: $required ? [ValidationBuilder::ARTIFACT_ID] : [],
            );
            $validator = $container->service(ValidationProviderInterface::class)->provide(MapBuildDto::class);

            self::assertNotNull($validator);
            $field = $environment === 'development' ? 'name' : 'other';
            $opposite = $field === 'name' ? 'other' : 'name';
            self::assertTrue($validator->validate([$field => 'Ada']));
            $errors = $validator->validate([$opposite => 'Ada']);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertSame([$field], array_keys($errors->groupByPath()));
            self::assertSame('validation.required', $errors->groupByPath()[$field][0]->messageId);
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    public static function environmentsAndPolicies(): iterable
    {
        foreach (['production', 'development'] as $environment) {
            yield "$environment / optional" => [$environment, false];
            yield "$environment / required" => [$environment, true];
        }
    }

    #[DataProvider('environments')]
    public function testRequiredEmptyMapAllowsNativeDefinitions(string $environment): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);

        try {
            ValidatorMapBuildTest::publish($root, []);
            $container = ValidatorMapBuildTest::container(
                $root, $environment, new ClassIterator([]), requiredArtifacts: [ValidationBuilder::ARTIFACT_ID],
            );
            $validator = $container->service(ValidationProviderInterface::class)->provide(MapBuildDto::class);

            self::assertNotNull($validator);
            self::assertTrue($validator->validate(['name' => 'Ada']));
            $errors = $validator->validate([]);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertSame('validation.required', $errors->groupByPath()['name'][0]->messageId);
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    #[DataProvider('environments')]
    public function testRequiredIncompatibleSchemaIsRejected(string $environment): void
    {
        $root = sys_get_temp_dir() . '/validation_map_' . bin2hex(random_bytes(8));
        mkdir($root);

        try {
            ValidatorMapBuildTest::publish($root, [MapBuildDto::class => ['name' => 'required']], 2);
            $container = ValidatorMapBuildTest::container(
                $root, $environment, new ClassIterator([]), requiredArtifacts: [ValidationBuilder::ARTIFACT_ID],
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Required build artifact "validation.rules" is missing, unreadable or has an incompatible schema.');

            (new ValidationProviderFactory())($container);
        } finally {
            ValidatorMapBuildTest::remove($root);
        }
    }

    public static function environments(): iterable
    {
        yield 'production' => ['production'];
        yield 'development' => ['development'];
    }
}
