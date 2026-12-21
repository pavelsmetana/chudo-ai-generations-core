<?php

declare(strict_types=1);

namespace Chudo\AiCore\Model;

final readonly class GenerationResult
{
    /** @param non-empty-list<GeneratedImage> $images */
    public function __construct(public array $images, public array $metadata = [])
    {
        if ($images === []) throw new \InvalidArgumentException('At least one generated image is required.');
    }

    public function firstImage(): GeneratedImage { return $this->images[0]; }
}
