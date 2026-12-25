<?php

namespace TeamNiftyGmbH\DataTable\Traits\DataTables;

use Livewire\Features\SupportLockedProperties\BaseLocked;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use ReflectionAttribute;
use ReflectionProperty;

trait GuardsLockedProperties
{
    /** @var array<class-string, array<string, bool>> */
    private static array $lockedPropertyCache = [];

    /**
     * Livewire reads #[Locked] from the declaration it finds on the component,
     * so a subclass that declares a locked property again without the attribute
     * would open it for updates from the browser. Livewire calls this hook by
     * the name of the trait, a subclass with its own updating() does not replace it.
     *
     * @throws CannotUpdateLockedPropertyException
     */
    public function updatingGuardsLockedProperties(string $name, mixed $value): void
    {
        $property = explode('.', $name)[0];

        if ($this->isLockedProperty($property)) {
            throw new CannotUpdateLockedPropertyException($property);
        }
    }

    /**
     * Whether stored settings (saved filter, layout, session state) may write this property.
     */
    protected function isLoadableProperty(string $property): bool
    {
        if (! property_exists($this, $property)) {
            return false;
        }

        $reflection = new ReflectionProperty($this, $property);

        return $reflection->isPublic()
            && ! $reflection->isStatic()
            && ! $this->isLockedProperty($property);
    }

    /**
     * A property is locked as soon as any class or trait of the hierarchy declares it with #[Locked].
     */
    protected function isLockedProperty(string $property): bool
    {
        if (! property_exists($this, $property)) {
            return false;
        }

        return self::$lockedPropertyCache[static::class][$property] ??= (function () use ($property): bool {
            $declarations = array_merge(
                [static::class],
                array_values(class_parents($this)),
                array_values(class_uses_recursive($this))
            );

            foreach ($declarations as $declaration) {
                if (property_exists($declaration, $property)
                    && (new ReflectionProperty($declaration, $property))
                        ->getAttributes(BaseLocked::class, ReflectionAttribute::IS_INSTANCEOF)
                ) {
                    return true;
                }
            }

            return false;
        })();
    }
}
