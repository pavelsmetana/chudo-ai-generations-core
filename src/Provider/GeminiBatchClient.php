<?php

declare(strict_types=1);

namespace Chudo\AiCore\Provider;

use Chudo\AiCore\Catalog\Catalog;
use Chudo\AiCore\Exception\ContentBlockedException;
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

    public function submit(GenerationRequest $request, ?string $requestKey = null, ?string $displayName = null): array
    {
        $network = $this->catalog->network($request->network);
        if ($network->id !== 'google.gemini.batch') throw new \InvalidArgumentException('This batch client accepts google.gemini.batch requests.');
        $options = $request->options;
        unset($options['model']);
        $network->model($request->model)->validate($options);
        $parts = [['text' => $request->prompt]];
        foreach ($request->images as $image) $parts[] = ['inline_data' => ['mime_type' => $image->mimeType, 'data' => base64_encode($image->binary)]];
        $config = ['responseModalities' => ['TEXT', 'IMAGE']];
        if (isset($request->options['aspect_ratio'])) $config['imageConfig']['aspectRatio'] = $request->options['aspect_ratio'];
        if (isset($request->options['image_size'])) $config['imageConfig']['imageSize'] = $request->options['image_size'] === '512px' ? '512' : $request->options['image_size'];
        $base = rtrim($request->endpoint ?? 'https://generativelanguage.googleapis.com/v1beta', '/');
        if (str_ends_with($base, ':batchGenerateContent')) {
            $url = $base;
        } elseif (str_ends_with($base, ':generateContent')) {
            $url = substr($base, 0, -strlen(':generateContent')).':batchGenerateContent';
        } else {
            $url = $base.'/models/'.rawurlencode($request->model).':batchGenerateContent';
        }
        $batchName = $displayName ?? 'chudo-generation-'.bin2hex(random_bytes(6));
        $requestBody = ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config];
        $row = ['request' => $requestBody];
        if ($requestKey !== null) $row['metadata'] = ['key' => $requestKey];
        $payload = ['batch' => ['display_name' => $batchName, 'input_config' => ['requests' => ['requests' => [$row]]]]];
        $data = $this->json('POST', $url, $request->apiKey, ['json' => $payload]);
        $name = $data['name'] ?? $data['batch']['name'] ?? null;
        if (!is_string($name) || !preg_match('~\Abatches/[A-Za-z0-9_-]+\z~', $name)) throw new \RuntimeException('Provider returned an invalid batch identifier.');
        $apiBase = strstr($url, '/models/', true) ?: $base;
        return ['name' => $name, 'url' => $apiBase.'/'.$name, 'submitted_at' => time()];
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

    public function getStatus(string $url, string $apiKey): array
    {
        return $this->json('GET', $url, $apiKey);
    }

    /** @return array<string, mixed> */
    public function downloadResponses(string $fileName, string $downloadBase, string $apiKey): array
    {
        $url = rtrim($downloadBase, '/').'/'.ltrim($fileName, '/').':download?alt=media';
        $response = $this->http->request('GET', $url, ['headers' => ['x-goog-api-key' => $apiKey], 'max_redirects' => 0, 'max_duration' => 180]);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) throw new \RuntimeException("Batch response download failed (HTTP $status).");
        $raw = $response->getContent(false);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return array_is_list($decoded) ? ['responses' => $decoded] : $decoded;
        $rows = [];
        foreach (preg_split('/\r?\n/', trim($raw)) ?: [] as $line) {
            $item = json_decode(trim($line), true);
            if (is_array($item)) $rows[] = $item;
        }
        return ['responses' => $rows];
    }

    public function safetyError(array $payload): ?string
    {
        if (isset($payload['candidates'])) $payload = ['responses' => [$payload]];
        $rows = $payload['response']['inlinedResponses'] ?? $payload['response']['responses'] ?? $payload['inlinedResponses'] ?? $payload['responses'] ?? [];
        $rows = $rows['inlinedResponses'] ?? $rows['responses'] ?? $rows;
        if (!is_array($rows)) return null;
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $response = $row['response'] ?? $row;
            if (!is_array($response)) continue;
            foreach ($response['candidates'] ?? [] as $candidate) {
                $reason = strtoupper((string) ($candidate['finishReason'] ?? $candidate['finish_reason'] ?? ''));
                if (in_array($reason, ['IMAGE_SAFETY', 'SAFETY'], true)) {
                    $message = trim((string) ($candidate['finishMessage'] ?? $candidate['finish_message'] ?? ''));
                    return $message !== '' ? $message : 'The provider blocked this image request.';
                }
            }
        }
        return null;
    }

    /** @return list<array<string, mixed>> */
    public function responseRows(array $payload): array
    {
        if (array_is_list($payload)) return $payload;
        $rows = $payload['response']['inlinedResponses'] ?? $payload['response']['responses'] ?? $payload['responses'] ?? $payload['inlinedResponses'] ?? [];
        if (is_array($rows['inlinedResponses'] ?? null)) $rows = $rows['inlinedResponses'];
        elseif (is_array($rows['responses'] ?? null)) $rows = $rows['responses'];
        return is_array($rows) ? (array_is_list($rows) ? $rows : [$rows]) : [];
    }

    public function responsesFile(array $payload): ?string
    {
        $file = $payload['response']['responsesFile'] ?? $payload['responsesFile'] ?? null;
        return is_string($file) && $file !== '' ? $file : null;
    }

    public function responseByKey(array $rows, string $key): ?array
    {
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $metadata = $row['metadata'] ?? ($row['response']['metadata'] ?? null);
            if (is_array($metadata) && (string) ($metadata['key'] ?? '') === $key) return $row;
        }
        return null;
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
