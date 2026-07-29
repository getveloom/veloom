<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

final class CustomBlockMappingRegistry
{
    /**
     * @var array<string, callable|array<string, mixed>>
     */
    private array $mappings = [];

    /**
     * @param array<string, callable|array<string, mixed>> $mappings
     */
    public function __construct(array $mappings = [])
    {
        $this->registerMany($mappings);
    }

    public function register(string $blockName, callable|array $definition): void
    {
        if ($blockName === '') {
            return;
        }

        $this->mappings[$blockName] = $definition;
    }

    /**
     * @param array<string, callable|array<string, mixed>> $mappings
     */
    public function registerMany(array $mappings): void
    {
        foreach ($mappings as $blockName => $definition) {
            if (! \is_string($blockName) || ! \is_callable($definition) && ! \is_array($definition)) {
                continue;
            }

            $this->register($blockName, $definition);
        }
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    public function resolve(string $blockName, array $context): ?array
    {
        if ($blockName === '' || ! \array_key_exists($blockName, $this->mappings)) {
            return null;
        }

        $definition = $this->mappings[$blockName];

        if (\is_callable($definition)) {
            return $this->normalizeResolvedMapping($definition($context));
        }

        $type = $definition['type'] ?? '';
        $component = $definition['component'] ?? '';

        if (! \is_string($type) || $type === '' || ! \is_string($component) || $component === '') {
            return null;
        }

        $props = $definition['props'] ?? [];

        if (\is_callable($props)) {
            $props = $props($context);
        }

        if (! \is_array($props)) {
            $props = [];
        }

        return [
            'type' => $type,
            'component' => $component,
            'props' => $props,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeResolvedMapping(mixed $mapping): ?array
    {
        if (! \is_array($mapping)) {
            return null;
        }

        $type = $mapping['type'] ?? '';
        $component = $mapping['component'] ?? '';
        $props = $mapping['props'] ?? [];

        if (! \is_string($type) || $type === '' || ! \is_string($component) || $component === '') {
            return null;
        }

        if (! \is_array($props)) {
            $props = [];
        }

        return [
            'type' => $type,
            'component' => $component,
            'props' => $props,
        ];
    }
}
