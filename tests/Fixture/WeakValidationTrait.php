<?php
namespace Componenta\Validation\App\Tests\Other;

use Attribute;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldValue;

use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;

final class NumericArgument
{
    public function __construct(public int $value) {}
}
#[Attribute(Attribute::TARGET_PROPERTY)]
final class WeakArgumentRule implements RuleInterface
{
    public string $name { get => 'weak-argument'; }
    public function __construct(
        private NumericArgument $argument,
        string $namespace,
        string $trait,
        string $class,
    ) {
        if ($namespace !== __NAMESPACE__ || $trait !== WeakValidationTrait::class
            || $class !== \Componenta\Validation\App\Tests\AdvancedBuildDto::class) {
            throw new \RuntimeException('Trait attribute scope changed.');
        }
    }
    public function validate(FieldValue $field, RuleContext $context): true|Violations
    {
        if ($field->value !== $this->argument->value) {
            throw new \RuntimeException('Weak native argument coercion changed.');
        }
        return true;
    }
}
trait WeakValidationTrait
{
    #[WeakArgumentRule(new NumericArgument('7'), __NAMESPACE__, __TRAIT__, __CLASS__)]
    public int $number;
}
