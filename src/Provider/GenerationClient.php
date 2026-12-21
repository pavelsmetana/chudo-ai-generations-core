<?php

declare(strict_types=1);

namespace Chudo\AiCore\Provider;

use Chudo\AiCore\Catalog\Catalog;
use Chudo\AiCore\Exception\ContentBlockedException;
use Chudo\AiCore\Model\GeneratedImage;
use Chudo\AiCore\Model\GenerationRequest;
use Chudo\AiCore\Model\GenerationResult;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Synchronous image generation for all synchronous integrations in the catalog. */
final readonly class GenerationClient
{
    private const GOOGLE = 'https://generativelanguage.googleapis.com/v1beta';
    private Catalog $catalog;

    public function __construct(private HttpClientInterface $http, ?Catalog $catalog = null)
    {
        $this->catalog = $catalog ?? Catalog::standard();
    }

    public static function create(HttpClientInterface $http): self
    {
        return new self($http, Catalog::standard());
    }

    /** @param list<array{data: string, mime_type: string}> $images */
    public function geminiPayload(string $prompt, array $images, array $options = []): array
    {
        $parts = [['text' => $prompt]];
        foreach ($images as $image) $parts[] = ['inline_data' => ['mime_type' => $image['mime_type'], 'data' => $image['data']]];
        $config = ['responseModalities' => ['TEXT', 'IMAGE']];
        if (isset($options['aspect_ratio'])) $config['imageConfig']['aspectRatio'] = $options['aspect_ratio'];
        if (isset($options['image_size'])) $config['imageConfig']['imageSize'] = $options['image_size'] === '512px' ? '512' : $options['image_size'];
        return ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config];
    }

    public function postJson(string $method, string $url, string $apiKey, array $payload = []): array
    {
        return $this->json($method, $url, ['x-goog-api-key' => $apiKey], $payload === [] ? [] : ['json' => $payload]);
    }

    public function decodeBatchResult(array $data): GenerationResult
    {
        $rows = $data['response']['inlinedResponses'] ?? $data['response']['responses'] ?? $data['inlinedResponses'] ?? $data['responses'] ?? [];
        $rows = $rows['inlinedResponses'] ?? $rows['responses'] ?? $rows;
        $images = [];
        foreach ($rows as $row) {
            foreach ($row['response']['candidates'] ?? $row['candidates'] ?? [] as $candidate) foreach ($candidate['content']['parts'] ?? [] as $part) {
                $encoded = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                if (is_string($encoded) && ($binary = base64_decode($encoded, true)) !== false) $images[] = new GeneratedImage($binary);
            }
        }
        return new GenerationResult($images);
    }

    public function parseGeminiResponse(array $data): GenerationResult
    {
        return new GenerationResult($this->imagesFromResponse($data), $data);
    }

    public function generate(GenerationRequest $request): GenerationResult
    {
        $network = $this->catalog->network($request->network);
        if ($network->mode !== 'sync') throw new \InvalidArgumentException('Use the batch client for asynchronous integrations.');
        $model = $network->model($request->model);
        $options = $request->options;
        unset($options['model']);
        $options = $model->validate($options);
        $options['model'] = $request->model;
        $data = match ($network->id) {
            'google.gemini' => $this->gemini($request, false, $options),
            'apiyi.gemini' => $this->gemini($request, true, $options),
            'google.imagen' => $this->imagen($request, $options),
            'openai.gpt-image' => $this->gptImage($request, 'https://api.openai.com/v1', $options, false),
            'apiyi.gpt-image' => $this->gptImage($request, 'https://api.apiyi.com/v1', $options, true),
            'byteplus.seedream' => $this->seedream($request, false, $options),
            'apiyi.seedream' => $this->seedream($request, true, $options),
            default => throw new \InvalidArgumentException("Unsupported synchronous integration '{$network->id}'."),
        };
        return new GenerationResult($this->imagesFromResponse($data), $data);
    }

    private function gemini(GenerationRequest $r, bool $apiyi, array $o): array
    {
        $base = $r->endpoint ?? ($apiyi ? 'https://api.apiyi.com/v1beta' : self::GOOGLE);
        $url = rtrim($base, '/');
        if (!str_ends_with($url, ':generateContent')) {
            $url .= '/models/'.rawurlencode($r->model).':generateContent';
        }
        $parts = [['text' => $r->prompt]];
        foreach ($r->images as $image) $parts[] = ['inline_data' => ['mime_type' => $image->mimeType, 'data' => base64_encode($image->binary)]];
        $config = ['responseModalities' => ['TEXT', 'IMAGE']];
        if (isset($o['aspect_ratio'])) $config['imageConfig']['aspectRatio'] = $o['aspect_ratio'];
        if (isset($o['image_size'])) $config['imageConfig']['imageSize'] = $o['image_size'] === '512px' ? '512' : $o['image_size'];
        return $this->json('POST', $url, ['x-goog-api-key' => $r->apiKey], ['json' => ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config]]);
    }

    private function imagen(GenerationRequest $r, array $o): array
    {
        $parameters = ['sampleCount' => $o['number_of_images'] ?? 1];
        foreach (['aspect_ratio' => 'aspectRatio', 'image_size' => 'imageSize', 'person_generation' => 'personGeneration'] as $key => $field) if (isset($o[$key])) $parameters[$field] = $o[$key];
        $url = $r->endpoint ?? self::GOOGLE.'/models/'.rawurlencode($r->model).':predict';
        return $this->json('POST', $url, ['x-goog-api-key' => $r->apiKey], ['json' => ['instances' => [['prompt' => $r->prompt]], 'parameters' => $parameters]]);
    }

    private function gptImage(GenerationRequest $r, string $defaultBase, array $o, bool $apiyi): array
    {
        $fields = ['model' => $r->model, 'prompt' => $r->prompt, 'size' => $o['resolution'] ?? '1024x1024'];
        if ($apiyi) $fields += ['quality' => $o['quality'] ?? 'auto', 'style' => $o['style'] ?? 'vivid', 'response_format' => $o['response_format'] ?? 'url', 'n' => 1];
        else {
            if (isset($o['quality'])) $fields['quality'] = $o['quality'];
            if (isset($o['format'])) $fields['output_format'] = $o['format'] === 'jpg' ? 'jpeg' : $o['format'];
        }
        $base = rtrim($r->endpoint ?? $defaultBase, '/');
        $headers = ['Authorization' => 'Bearer '.$r->apiKey];
        if ($r->images === []) return $this->json('POST', $base.'/images/generations', $headers, ['json' => $fields]);
        $boundary = bin2hex(random_bytes(18));
        $body = '';
        foreach ($fields as $key => $value) $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
        $name = count($r->images) > 1 ? 'image[]' : 'image';
        foreach ($r->images as $i => $image) {
            $ext = match ($image->mimeType) { 'image/jpeg' => 'jpg', 'image/webp' => 'webp', default => 'png' };
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"source-$i.$ext\"\r\nContent-Type: {$image->mimeType}\r\n\r\n{$image->binary}\r\n";
        }
        $body .= "--$boundary--\r\n";
        $headers['Content-Type'] = 'multipart/form-data; boundary='.$boundary;
        return $this->json('POST', $base.'/images/edits', $headers, ['body' => $body]);
    }

    private function seedream(GenerationRequest $r, bool $apiyi, array $o): array
    {
        $payload = ['model' => $r->model, 'prompt' => $r->prompt, 'size' => $o['resolution'] ?? ($apiyi ? '2048x2048' : '2048x2048'), 'watermark' => false];
        if ($r->images !== []) {
            $uris = array_map(static fn ($image): string => 'data:'.$image->mimeType.';base64,'.base64_encode($image->binary), $r->images);
            $payload['image'] = $apiyi && count($uris) === 1 ? $uris[0] : $uris;
        }
        $url = $r->endpoint ?? ($apiyi ? 'https://api.apiyi.com/v1/images/generations' : 'https://ark.ap-southeast.bytepluses.com/api/v3/images/generations');
        return $this->json('POST', $url, ['Authorization' => 'Bearer '.$r->apiKey], ['json' => $payload]);
    }

    /** @return list<GeneratedImage> */
    private function imagesFromResponse(array $data): array
    {
        $encoded = [];
        foreach ($data['candidates'] ?? [] as $candidate) foreach ($candidate['content']['parts'] ?? [] as $part) {
            $value = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
            if (is_string($value)) $encoded[] = $value;
        }
        foreach ($data['predictions'] ?? [] as $prediction) {
            $value = $prediction['bytesBase64Encoded'] ?? $prediction['image']['bytesBase64Encoded'] ?? null;
            if (is_string($value)) $encoded[] = $value;
        }
        foreach ($data['data'] ?? $data['images'] ?? [] as $image) {
            $value = $image['b64_json'] ?? $image['image_base64'] ?? null;
            if (is_string($value)) $encoded[] = $value;
            elseif (is_string($image['url'] ?? null)) $encoded[] = base64_encode($this->download($image['url']));
        }
        $result = [];
        foreach ($encoded as $value) {
            $binary = base64_decode($value, true);
            if ($binary !== false && $binary !== '') $result[] = new GeneratedImage($binary);
        }
        if ($result === []) {
            foreach ($data['candidates'] ?? [] as $candidate) {
                $reason = strtoupper((string) ($candidate['finishReason'] ?? $candidate['finish_reason'] ?? ''));
                if (in_array($reason, ['IMAGE_SAFETY', 'SAFETY'], true)) {
                    $message = trim((string) ($candidate['finishMessage'] ?? $candidate['finish_message'] ?? ''));
                    throw new ContentBlockedException($message !== '' ? $message : 'The provider blocked this image request.');
                }
            }
            $blockReason = $data['promptFeedback']['blockReason'] ?? $data['prompt_feedback']['block_reason'] ?? null;
            if (is_string($blockReason) && $blockReason !== '') throw new ContentBlockedException('The provider blocked this image request: '.$blockReason);
            throw new \RuntimeException('Provider response did not contain an image.');
        }
        return $result;
    }

    private function download(string $url): string
    {
        if (!str_starts_with($url, 'https://')) throw new \RuntimeException('Provider returned an unsafe image URL.');
        $response = (new NoPrivateNetworkHttpClient($this->http))->request('GET', $url, ['max_redirects' => 0, 'max_duration' => 60]);
        $binary = $response->getContent();
        if (strlen($binary) > 32 * 1024 * 1024) throw new \RuntimeException('Generated image exceeds the download limit.');
        return $binary;
    }

    private function json(string $method, string $url, array $headers, array $options = []): array
    {
        try {
            $response = $this->http->request($method, $url, $options + ['headers' => $headers, 'max_redirects' => 0, 'max_duration' => 180]);
            $status = $response->getStatusCode();
            if ($status === 429 || $status >= 500) throw new \RuntimeException("Generation provider temporarily unavailable (HTTP $status).");
            if ($status < 200 || $status >= 300) throw new \InvalidArgumentException("Generation provider rejected request (HTTP $status).");
            return $response->toArray();
        } catch (ExceptionInterface $exception) {
            throw new \RuntimeException('Could not read the generation provider response.', 0, $exception);
        }
    }
}
