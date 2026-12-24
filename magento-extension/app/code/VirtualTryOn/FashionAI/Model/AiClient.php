<?php
declare(strict_types=1);

namespace VirtualTryOn\FashionAI\Model;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Psr\Log\LoggerInterface;

class AiClient
{
    public function __construct(
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Send an authenticated JSON POST request to the Python AI service.
     *
     * @param string $endpoint
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function post(string $endpoint, array $payload): array
    {
        return $this->request('POST', $endpoint, $payload);
    }

    /**
     * Send an authenticated GET request to the Python AI service.
     *
     * @param string $endpoint
     * @return array<string, mixed>
     */
    public function get(string $endpoint): array
    {
        return $this->request('GET', $endpoint);
    }

    /**
     * @param string $method
     * @param string $endpoint
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $endpoint, ?array $payload = null): array
    {
        $baseUrl = $this->config->getAiServiceBaseUrl();
        if ($baseUrl === '') {
            return [
                'success' => false,
                'error_code' => 'AI_SERVICE_UNAVAILABLE',
                'message' => 'Virtual Try-On AI Service URL is not configured.',
            ];
        }

        $url = $baseUrl . '/' . ltrim($endpoint, '/');
        /** @var Curl $curl */
        $curl = $this->curlFactory->create();
        $curl->setTimeout($this->config->getAiTimeoutSeconds());
        $curl->setOption(CURLOPT_SSL_VERIFYPEER, $this->config->shouldVerifySsl());
        $curl->setOption(CURLOPT_SSL_VERIFYHOST, $this->config->shouldVerifySsl() ? 2 : 0);

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        $token = $this->config->getAiServiceToken();
        if ($token === '') {
            $token = 'dev-virtual-tryon-token';
        }
        $headers['Authorization'] = 'Bearer ' . $token;
        $curl->setHeaders($headers);

        try {
            if ($method === 'POST') {
                $body = json_encode($payload ?? [], JSON_THROW_ON_ERROR);
                $curl->post($url, $body);
            } else {
                $curl->get($url);
            }

            $status = $curl->getStatus();
            $rawBody = $curl->getBody();
            $decoded = json_decode($rawBody, true);

            if (!is_array($decoded)) {
                $this->logger->error('Virtual Try-On AI Service returned non-JSON response', [
                    'endpoint' => $endpoint,
                    'http_status' => $status,
                ]);
                return [
                    'success' => false,
                    'error_code' => 'AI_SERVICE_UNAVAILABLE',
                    'message' => 'AI service returned an unexpected response.',
                ];
            }

            return $decoded;
        } catch (\Throwable $e) {
            $this->logger->error('Virtual Try-On AI Service request failed', [
                'endpoint' => $endpoint,
                'exception' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'error_code' => 'AI_SERVICE_UNAVAILABLE',
                'message' => 'Unable to reach Virtual Try-On AI Service.',
            ];
        }
    }
}
