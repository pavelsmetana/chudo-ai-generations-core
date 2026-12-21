<?php

declare(strict_types=1);

namespace Chudo\AiCore\Validation;

use Chudo\AiCore\Catalog\Catalog;

final readonly class GenerationValidator
{
    public function __construct(private Catalog $catalog) {}

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function validate(string|int $network, ?string $model, array $options): array
    {
        $definition = $this->catalog->network($network);
        if ($definition->models === []) {
            if ($options !== []) throw new \InvalidArgumentException('This integration does not accept model options.');
            return [];
        }
        $model ??= $definition->models[0]->id;
        return $definition->model($model)->validate($options);
    }
}
