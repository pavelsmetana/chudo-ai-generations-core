<?php

declare(strict_types=1);

namespace Chudo\AiCore\Model;

final readonly class GeneratedImage
{
    public function __construct(public string $binary, public string $mimeType = 'image/png')
    {
        if ($binary === '') throw new \InvalidArgumentException('Generated image is empty.');
    }
}
