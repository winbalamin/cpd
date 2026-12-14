<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Minimal AWS Signature Version 4 signer.
 *
 * The project deliberately ships without aws/aws-sdk-php: the two SES calls
 * used here (SendEmail + a couple of account reads) are plain JSON over HTTPS,
 * so signing the requests ourselves keeps the deployment dependency-free.
 */
class AwsSignatureV4
{
    public function __construct(
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $region,
        private readonly string $service = 'ses',
        private readonly ?string $sessionToken = null,
    ) {}

    /**
     * @return array{url: string, headers: array<string, string>}
     */
    public function sign(string $method, string $url, string $body = '', ?DateTimeImmutable $now = null): array
    {
        $parts = parse_url($url);

        $host = $parts['host'] ?? '';
        if (isset($parts['port'])) {
            $host .= ':'.$parts['port'];
        }

        $path = $parts['path'] ?? '/';
        $path = $path === '' ? '/' : $path;

        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        ksort($query);

        $pairs = [];
        foreach ($query as $key => $value) {
            $pairs[] = rawurlencode((string) $key).'='.rawurlencode((string) $value);
        }
        $canonicalQuery = implode('&', $pairs);

        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');

        $payloadHash = hash('sha256', $body);

        $headers = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];

        if ($this->sessionToken) {
            $headers['x-amz-security-token'] = $this->sessionToken;
        }

        ksort($headers);

        $canonicalHeaders = '';
        foreach ($headers as $key => $value) {
            $canonicalHeaders .= $key.':'.trim($value)."\n";
        }
        $signedHeaders = implode(';', array_keys($headers));

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $path,
            $canonicalQuery,
            $canonicalHeaders,
            $signedHeaders,
            $payloadHash,
        ]);

        $scope = "{$dateStamp}/{$this->region}/{$this->service}/aws4_request";

        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);

        $signature = hash_hmac('sha256', $stringToSign, $this->signingKey($dateStamp));

        $headers['Authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey,
            $scope,
            $signedHeaders,
            $signature,
        );

        return ['url' => $url, 'headers' => $headers];
    }

    private function signingKey(string $dateStamp): string
    {
        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', $this->service, $kRegion, true);

        return hash_hmac('sha256', 'aws4_request', $kService, true);
    }
}
