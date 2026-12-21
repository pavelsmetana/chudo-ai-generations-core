<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class ModelCapabilities
{
    public function __construct(
        public bool $textToImage = true,
        public bool $imageToImage = false,
        public bool $multipleInputs = false,
        public bool $multipleOutputs = false,
        public ?int $maxInputImages = null,
        public ?int $maxOutputImages = null,
    ) {
    }

    /** @return array<string, bool|int|null> */
    public function toArray(): array
    {
        return [
            'text_to_image' => $this->textToImage,
            'image_to_image' => $this->imageToImage,
            'multiple_inputs' => $this->multipleInputs,
            'multiple_outputs' => $this->multipleOutputs,
            'max_input_images' => $this->maxInputImages,
            'max_output_images' => $this->maxOutputImages,
        ];
    }
}
