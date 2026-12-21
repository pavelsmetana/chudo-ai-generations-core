<?php

declare(strict_types=1);

namespace Chudo\AiCore\Model;

final readonly class InputImage
{
    public function __construct(public string $binary, public string $mimeType)
    {
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new \InvalidArgumentException('Unsupported input image MIME type.');
        if ($binary === '') throw new \InvalidArgumentException('Input image is empty.');
    }
}
