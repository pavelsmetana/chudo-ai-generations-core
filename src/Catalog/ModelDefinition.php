<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class ModelDefinition
{
    /** @param list<ParameterDefinition> $parameters */
    public function __construct(
        public string $id,
        public string $name,
        public array $parameters = [],
        public ModelCapabilities $capabilities = new ModelCapabilities(),
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'capabilities' => $this->capabilities->toArray(),
            'parameters' => array_map(static fn (ParameterDefinition $parameter): array => $parameter->toArray(), $this->parameters),
        ];
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function validate(array $options): array
    {
        $definitions = [];
        foreach ($this->parameters as $parameter) {
            $definitions[$parameter->key] = $parameter;
        }

        foreach ($options as $key => $value) {
            if (!isset($definitions[$key])) {
                throw new \InvalidArgumentException("Unsupported option '{$key}' for model '{$this->id}'.");
            }
            $parameter = $definitions[$key];
            if ($parameter->type === 'select') {
                $allowed = array_column($parameter->options, 'value');
                if (!in_array($value, $allowed, true)) {
                    throw new \InvalidArgumentException("Invalid value for '{$key}' on model '{$this->id}'.");
                }
            } elseif ($parameter->type === 'integer') {
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
                    throw new \InvalidArgumentException("Invalid value for '{$key}' on model '{$this->id}'.");
                }
                $integer = (int) $value;
                if ($integer < $parameter->minimum || $integer > $parameter->maximum) {
                    throw new \InvalidArgumentException("Invalid value for '{$key}' on model '{$this->id}'.");
                }
                $options[$key] = $integer;
            }
        }

        return $options;
    }
}
