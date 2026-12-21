<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class ParameterDefinition
{
    /** @param list<array{value: scalar, label: string}> $options */
    public function __construct(
        public string $key,
        public string $label,
        public string $type,
        public array $options = [],
        public mixed $default = null,
        public ?int $minimum = null,
        public ?int $maximum = null,
    ) {
        if (!in_array($type, ['select', 'integer', 'float', 'boolean', 'string', 'text'], true)) {
            throw new \InvalidArgumentException("Unsupported parameter type: {$type}");
        }
    }

    /** @param list<string|int|float|bool>|array<string, string> $values */
    public static function select(string $key, string $label, array $values, mixed $default = null): self
    {
        $options = [];
        foreach ($values as $value => $optionLabel) {
            if (is_int($value)) {
                $value = $optionLabel;
                $optionLabel = (string) $value;
            }
            $options[] = ['value' => $value, 'label' => (string) $optionLabel];
        }

        return new self($key, $label, 'select', $options, $default);
    }

    public static function integer(string $key, string $label, int $minimum, int $maximum, int $default): self
    {
        return new self($key, $label, 'integer', [], $default, $minimum, $maximum);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'options' => $this->options ?: null,
            'default' => $this->default,
            'minimum' => $this->minimum,
            'maximum' => $this->maximum,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
