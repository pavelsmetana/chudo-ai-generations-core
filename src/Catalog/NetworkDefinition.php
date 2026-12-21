<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class NetworkDefinition
{
    /** @param list<ModelDefinition> $models */
    public function __construct(
        public int $legacyId,
        public string $id,
        public string $provider,
        public string $name,
        public string $mode,
        public array $models,
    ) {
    }

    public function model(string $id): ModelDefinition
    {
        foreach ($this->models as $model) {
            if ($model->id === $id) {
                return $model;
            }
        }
        throw new \OutOfBoundsException("Unknown model '{$id}' for '{$this->id}'.");
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'legacy_id' => $this->legacyId, 'provider' => $this->provider,
            'name' => $this->name, 'mode' => $this->mode,
            'models' => array_map(static fn (ModelDefinition $model): array => $model->toArray(), $this->models)];
    }
}
