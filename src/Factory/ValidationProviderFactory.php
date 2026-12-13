<?php
declare(strict_types=1);

namespace Componenta\Validation\App\Factory;

use Componenta\App\Build\PreparedBuild;
use Componenta\App\ConfigKey as AppConfigKey;
use Componenta\Config\ContainerValue;
use Componenta\Validation\App\Build\ValidationBuilder;
use Componenta\Validation\Factory\ValidationProviderFactory as BaseFactory;
use Componenta\Validation\Provider\CompositeValidationProvider;
use Componenta\Validation\Provider\MapValidationProvider;
use RuntimeException;

/** @phpstan-import-type Entry from MapValidationProvider */
final class ValidationProviderFactory
{
    public function __invoke(ContainerValue $container): CompositeValidationProvider
    {
        $development = $container->config->environment->match('APP_ENV', 'development', default: 'development', strict: true);
        $forceSource = $container->config->environment->bool('APP_DISCOVERY_SOURCE', false);
        $map = null;
        if (!$forceSource && $container->has(AppConfigKey::PREPARED_BUILD)) {
            $prepared = $container->service(AppConfigKey::PREPARED_BUILD, PreparedBuild::class);
            if (!$development || $prepared->isRequired(ValidationBuilder::ARTIFACT_ID)) {
                $map = self::read($prepared);
            }
        }

        // Development uses native declarations, but an explicitly required
        // artifact must still satisfy its payload contract.
        return (new BaseFactory($development ? null : $map))($container);
    }

    /** @return array<string, Entry>|null */
    private static function read(PreparedBuild $prepared): ?array
    {
        $map = $prepared->read(ValidationBuilder::ARTIFACT_ID, ValidationBuilder::SCHEMA_VERSION);

        if (MapValidationProvider::validMap($map)) {
            return $map;
        }

        if ($prepared->isRequired(ValidationBuilder::ARTIFACT_ID)) {
            throw new RuntimeException(sprintf(
                'Required build artifact "%s" contains an invalid validation map.',
                ValidationBuilder::ARTIFACT_ID,
            ));
        }

        return null;
    }
}
