<?php
declare(strict_types=1);
namespace Componenta\Validation\App\Build;

use Componenta\App\ConfigKey;
use Componenta\ClassFinder\ClassIterator;
use Componenta\ClassFinder\ClassIteratorInterface;
use Componenta\Config\ContainerValue;

final class ValidationBuilderFactory
{
    public function __invoke(ContainerValue $container): ValidationBuilder
    {
        return new ValidationBuilder(
            $container->findService(ConfigKey::DISCOVERY_SOURCE, ClassIteratorInterface::class) ?? new ClassIterator([]),
        );
    }
}
