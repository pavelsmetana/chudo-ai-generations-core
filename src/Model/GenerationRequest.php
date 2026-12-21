<?php

declare(strict_types=1);

namespace Chudo\AiCore\Model;

final readonly class GenerationRequest
{
    /** @param list<InputImage> $images @param array<string, mixed> $options */
    public function __construct(
        public string|int $network,
        public string $model,
        public string $prompt,
        public string $apiKey,
        public array $images = [],
        public array $options = [],
        public ?string $endpoint = null,
    ) {
        if (trim($prompt) === '') throw new \InvalidArgumentException('Prompt is required.');
        if (trim($apiKey) === '') throw new \InvalidArgumentException('API key is required.');
    }
}
