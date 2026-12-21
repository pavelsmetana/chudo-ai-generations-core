<?php

declare(strict_types=1);

namespace Chudo\AiCore\Catalog;

final readonly class Catalog
{
    /** @param list<NetworkDefinition> $networks */
    public function __construct(private array $networks)
    {
    }

    /** @return list<NetworkDefinition> */
    public function networks(): array
    {
        return $this->networks;
    }

    public function network(string|int $id): NetworkDefinition
    {
        foreach ($this->networks as $network) {
            if ($network->id === (string) $id || $network->legacyId === $id) {
                return $network;
            }
        }
        throw new \OutOfBoundsException("Unknown generation integration '{$id}'.");
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_map(static fn (NetworkDefinition $network): array => $network->toArray(), $this->networks);
    }

    public static function standard(): self
    {
        $geminiRatios = ['1:1', '2:3', '3:2', '3:4', '4:3', '4:5', '5:4', '9:16', '16:9', '21:9'];
        $geminiModels = [
            new ModelDefinition('gemini-2.5-flash-image', 'Nano Banana', [ParameterDefinition::select('aspect_ratio', 'Соотношение сторон', $geminiRatios)], new ModelCapabilities(true, true, true)),
            new ModelDefinition('gemini-3-pro-image-preview', 'Nano Banana Pro', [ParameterDefinition::select('aspect_ratio', 'Соотношение сторон', $geminiRatios), ParameterDefinition::select('image_size', 'Размер изображения', ['1K', '2K', '4K'])], new ModelCapabilities(true, true, true)),
            new ModelDefinition('gemini-3.1-flash-image-preview', 'Nano Banana 2', [ParameterDefinition::select('aspect_ratio', 'Соотношение сторон', [...$geminiRatios, '1:4', '1:8', '4:1', '8:1']), ParameterDefinition::select('image_size', 'Размер изображения', ['512px', '1K', '2K', '4K'])], new ModelCapabilities(true, true, true)),
        ];
        $gpt = [ParameterDefinition::select('resolution', 'Разрешение', ['1024x1024', '1024x1536', '1536x1024'], '1024x1024'), ParameterDefinition::select('quality', 'Качество', ['low', 'medium', 'high']), ParameterDefinition::select('format', 'Формат файла', ['png', 'jpg', 'webp'])];
        $apiyiGpt = [ParameterDefinition::select('resolution', 'Разрешение', ['1024x1024', '256x256', '512x512', '1024x1792', '1792x1024'], '1024x1024'), ParameterDefinition::select('quality', 'Качество', ['auto', 'medium', 'high'], 'auto'), ParameterDefinition::select('style', 'Стиль', ['vivid', 'natural']), ParameterDefinition::select('response_format', 'Формат ответа API', ['url', 'b64_json']), ParameterDefinition::select('format', 'Формат файла', ['png', 'jpg'])];
        $imagen = [];
        foreach ([['imagen-4.0-generate-001', true], ['imagen-4.0-ultra-generate-001', true], ['imagen-4.0-fast-generate-001', false]] as [$id, $size]) {
            $params = [ParameterDefinition::select('aspect_ratio', 'Соотношение сторон', ['1:1', '3:4', '4:3', '9:16', '16:9']), ParameterDefinition::select('person_generation', 'Генерация людей', ['dont_allow', 'allow_adult', 'allow_all']), ParameterDefinition::integer('number_of_images', 'Количество изображений', 1, 4, 4), ParameterDefinition::select('format', 'Формат файла', ['png', 'jpg'])];
            if ($size) $params[] = ParameterDefinition::select('image_size', 'Размер изображения', ['1K', '2K']);
            $imagen[] = new ModelDefinition($id, $id, $params, new ModelCapabilities(true, false, false, true, null, 4));
        }
        $baseSizes = ['2048x2048', '2304x1728', '1728x2304', '2848x1600', '1600x2848', '2496x1664', '1664x2496', '3136x1344'];
        $seedream = [];
        foreach ([
            'seedream-5-0-260128' => [...$baseSizes, '3072x3072', '3456x2592', '2592x3456', '4096x2304', '2304x4096', '2496x3744', '3744x2496', '4704x2016'],
            'seedream-4-5-251128' => [...$baseSizes, '4096x4096', '3520x4704', '4704x3520', '5504x3040', '3040x5504', '3328x4992', '4992x3328', '6240x2656'],
            'seedream-4-0-250828' => [...$baseSizes, '1024x1024', '864x1152', '1152x864', '1280x720', '720x1280', '832x1248', '1248x832', '1512x648', '4096x4096', '3520x4704', '4704x3520', '5504x3040', '3040x5504', '3328x4992', '4992x3328', '6240x2656'],
        ] as $id => $sizes) $seedream[] = new ModelDefinition($id, $id, [ParameterDefinition::select('resolution', 'Разрешение', $sizes, '2048x2048'), ParameterDefinition::select('format', 'Формат файла', ['png', 'jpg'])], new ModelCapabilities(true, true, true));

        return new self([
            new NetworkDefinition(1, 'test', 'local', 'Локальная тестовая', 'sync', []),
            new NetworkDefinition(2, 'google.gemini', 'google', 'Nano Banana', 'sync', $geminiModels),
            new NetworkDefinition(3, 'openai.gpt-image', 'openai', 'ChatGPT Image', 'sync', [new ModelDefinition('gpt-image-1', 'GPT Image 1', $gpt, new ModelCapabilities(true, true, true)), new ModelDefinition('gpt-image-1.5', 'GPT Image 1.5', $gpt, new ModelCapabilities(true, true, true))]),
            new NetworkDefinition(4, 'google.gemini.batch', 'google', 'Nano Banana Batch', 'async', $geminiModels),
            new NetworkDefinition(5, 'apiyi.gemini', 'apiyi', 'Nano Banana APIYI', 'sync', $geminiModels),
            new NetworkDefinition(6, 'google.imagen', 'google', 'Google Imagen', 'sync', $imagen),
            new NetworkDefinition(7, 'byteplus.seedream', 'byteplus', 'SeeDream', 'sync', $seedream),
            new NetworkDefinition(8, 'apiyi.seedream', 'apiyi', 'SeeDream APIYI', 'sync', $seedream),
            new NetworkDefinition(9, 'apiyi.gpt-image', 'apiyi', 'GPT Image APIYI', 'sync', [new ModelDefinition('gpt-image-2.5-all', 'GPT Image 2.5', $apiyiGpt, new ModelCapabilities(true, true, true)), new ModelDefinition('gpt-image-2.6-all', 'GPT Image 2.6', $apiyiGpt, new ModelCapabilities(true, true, true))]),
        ]);
    }
}
