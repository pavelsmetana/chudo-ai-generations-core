<?php

declare(strict_types=1);

namespace Chudo\AiCore\Provider;

use Chudo\AiCore\Catalog\Catalog;
use Chudo\AiCore\Model\GenerationRequest;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Batch submission and polling for Google Gemini Batch. */
final readonly class GeminiBatchClient
{
    private Catalog $catalog;

    public function __construct(private HttpClientInterface $http, ?Catalog $catalog = null)
    {
        $this->catalog = $catalog ?? Catalog::standard();
    }

    public function submit(GenerationRequest $request): array
    {
        $network = $this->catalog->network($request->network);
        if ($network->id !== 'google.gemini.batch') throw new \InvalidArgumentException('This batch client accepts google.gemini.batch requests.');
        $network->model($request->model)->validate($request->options);
        $parts = [['text' => $request->prompt]];
        foreach ($request->images as $image) $parts[] = ['inline_data' => ['mime_type' => $image->mimeType, 'data' => base64_encode($image->binary)]];
        $config = ['responseModalities' => ['TEXT', 'IMAGE']];
        if (isset($request->options['aspect_ratio'])) $config['imageConfig']['aspectRatio'] = $request->options['aspect_ratio'];
        if (isset($request->options['image_size'])) $config['imageConfig']['imageSize'] = $request->options['image_size'] === '512px' ? '512' : $request->options['image_size'];
        $base = rtrim($request->endpoint ?? 'https://generativelanguage.googleapis.com/v1beta', '/');
        $url = $base.'/models/'.rawurlencode($request->model).':batchGenerateContent';
        $payload = ['batch' => ['display_name' => 'chudo-generation-'.bin2hex(random_bytes(6)), 'input_config' => ['requests' => ['requests' => [['request' => ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config]]]]]]];
        $data = $this->json('POST', $url, $request->apiKey, ['json' => $payload]);
        $name = $data['name'] ?? $data['batch']['name'] ?? null;
        if (!is_string($name) || !preg_match('~\Abatches/[A-Za-z0-9_-]+\z~', $name)) throw new \RuntimeException('Provider returned an invalid batch identifier.');
        return ['url' => $base.'/'.$name, 'submitted_at' => time()];
    }

    /** Returns null while the batch is pending, otherwise its raw provider response. */
    public function poll(array $batch, string $apiKey): ?array
    {
        if (!isset($batch['url'], $batch['submitted_at']) || trim($apiKey) === '') throw new \InvalidArgumentException('Invalid batch state or API key.');
        if (time() - (int) $batch['submitted_at'] > 172800) throw new \RuntimeException('Gemini batch timed out.');
        $data = $this->json('GET', $batch['url'], $apiKey);
        $state = $data['metadata']['state'] ?? null;
        if (isset($data['error']) || in_array($state, ['JOB_STATE_FAILED', 'JOB_STATE_CANCELLED', 'JOB_STATE_EXPIRED'], true)) throw new \RuntimeException('Gemini batch failed.');
        if (($data['response'] ?? []) === [] && !($data['done'] ?? false) && $state !== 'JOB_STATE_SUCCEEDED') return null;
        return $data;
    }

    private function json(string $method, string $url, string $key, array $options = []): array
    {
        $response = $this->http->request($method, $url, $options + ['headers' => ['x-goog-api-key' => $key], 'max_redirects' => 0, 'max_duration' => 180]);
        $status = $response->getStatusCode();
        if ($status === 429 || $status >= 500) throw new \RuntimeException("Generation provider temporarily unavailable (HTTP $status).");
        if ($status < 200 || $status >= 300) throw new \InvalidArgumentException("Generation provider rejected request (HTTP $status).");
        return $response->toArray();
    }
}
