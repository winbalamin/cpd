<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tiny client for the AWS SES v2 JSON API (https://email.<region>.amazonaws.com).
 *
 * Only the calls the admin panel needs are implemented: send a raw MIME
 * message, read the account quota, and list/verify sending identities.
 */
class SesClient
{
    public function __construct(
        private readonly ?string $accessKey,
        private readonly ?string $secretKey,
        private readonly ?string $sessionToken,
        private readonly string $region,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->accessKey) && filled($this->secretKey);
    }

    public function region(): string
    {
        return $this->region;
    }

    /**
     * @param  array<int, string>  $to
     * @param  array<int, string>  $replyTo
     * @return string the SES message id
     */
    public function sendRaw(string $rawMime, string $from, array $to, array $replyTo = []): string
    {
        $payload = [
            'FromEmailAddress' => $from,
            'Destination' => ['ToAddresses' => array_values($to)],
            'Content' => [
                'Raw' => ['Data' => base64_encode($rawMime)],
            ],
        ];

        if ($replyTo !== []) {
            $payload['ReplyToAddresses'] = array_values($replyTo);
        }

        $data = $this->request('POST', '/v2/email/outbound-emails', $payload);

        return (string) ($data['MessageId'] ?? '');
    }

    /** @return array<string, mixed> */
    public function getAccount(): array
    {
        return $this->request('GET', '/v2/email/account');
    }

    /** @return array<int, array<string, mixed>> */
    public function listIdentities(): array
    {
        $data = $this->request('GET', '/v2/email/identities');

        return $data['EmailIdentities'] ?? [];
    }

    /** @return array<string, mixed> */
    public function createIdentity(string $identity): array
    {
        return $this->request('POST', '/v2/email/identities', [
            'EmailIdentity' => $identity,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $this->ensureConfigured();

        $url = "https://email.{$this->region}.amazonaws.com{$path}";
        $body = $payload === null
            ? ''
            : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $signed = (new AwsSignatureV4(
            $this->accessKey,
            $this->secretKey,
            $this->region,
            'ses',
            $this->sessionToken,
        ))->sign($method, $url, $body);

        // The Host header is part of the signature but Guzzle derives it from
        // the URL itself, so there is no need to send it explicitly.
        $headers = $signed['headers'];
        unset($headers['host']);

        try {
            $response = Http::withHeaders($headers)
                ->withOptions($this->verifyOptions())
                ->withBody($body, 'application/json')
                ->timeout(60)
                ->send($method, $url);
        } catch (Throwable $e) {
            throw new SesException('Could not reach AWS SES: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new SesException($this->errorMessage($response->status(), $response->json(), $response->body()));
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function errorMessage(int $status, ?array $json, string $raw): string
    {
        $message = $json['message']
            ?? $json['Message']
            ?? $json['error']['message']
            ?? trim($raw);

        return "AWS SES rejected the request ({$status}): ".Str::limit((string) $message, 400);
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new SesException(
                'AWS SES credentials are missing. Set AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY.'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyOptions(): array
    {
        $bundle = config('cpd.email.ca_bundle');

        return is_string($bundle) && $bundle !== '' ? ['verify' => $bundle] : [];
    }
}
