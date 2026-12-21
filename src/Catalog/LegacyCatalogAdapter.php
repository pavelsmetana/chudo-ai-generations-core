<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class LegacyCatalogAdapter
{
    public function __construct(private Catalog $catalog) {}

    /** @return array<string, array<string, list<string>>> */
    public function variants(int $legacyId): array
    {
        $result = [];
        foreach ($this->catalog->network($legacyId)->models as $model) {
            $result[$model->id] = [];
            foreach ($model->parameters as $parameter) {
                if ($parameter->type === 'select') $result[$model->id][$parameter->key] = array_map('strval', array_column($parameter->options, 'value'));
            }
        }
        return $result;
    }

    /** @return array{models: array, models_config: array} */
    public function chudoAiSettings(int $legacyId): array
    {
        $models = [];
        foreach ($this->catalog->network($legacyId)->models as $model) {
            $parameters = [];
            foreach ($model->parameters as $parameter) {
                if ($parameter->type !== 'select') continue;
                $key = match ($parameter->key) {
                    'resolution', 'image_size' => 'sizes',
                    'aspect_ratio' => 'aspect_ratios',
                    default => $parameter->key,
                };
                $parameters[$key] = array_map(static fn (array $option): array => ['label' => $option['label'], 'value' => (string) $option['value']], $parameter->options);
            }
            $models[] = ['name' => $model->id, 'parameters' => $parameters];
        }
        return ['models' => $models, 'models_config' => $models];
    }
}
