<?php

namespace OnlinePayments\Sdk\Authentication;

use OnlinePayments\Sdk\CommunicatorConfiguration;

class V1HmacAuthenticator implements Authenticator
{
    public const AUTHORIZATION_ID = 'GCS';

    public const AUTHORIZATION_TYPE = 'v1HMAC';

    public const HASH_ALGORITHM = 'sha256';

    private const ENCODED_SLASH_PATTERN = '/(%2[Ff])/';

    /**
     * API Key ID obtained in the merchant portal.
     *
     * @var string
     */
    private readonly string $apiKeyId;

    /**
     * API Secret obtained in the merchant portal.
     *
     * @var string
     */
    private readonly string $apiSecret;

    /**
     * @param CommunicatorConfiguration $communicatorConfiguration
     */
    public function __construct(CommunicatorConfiguration $communicatorConfiguration)
    {
        $this->apiKeyId = $communicatorConfiguration->getApiKeyId();
        $this->apiSecret = $communicatorConfiguration->getApiSecret();
    }

    /**
     * @param string $httpMethod
     * @param string $uriPath
     * @param array<string, string> $requestHeaders
     * @return string
     */
    #[\Override]
    public function getAuthorization(string $httpMethod, string $uriPath, array $requestHeaders = []): string
    {
        return $this->getAuthorizationHeaderValue($httpMethod, $uriPath, $requestHeaders);
    }

    /**
     * Generates authorization header value.
     *
     * @param string $httpMethod
     * @param string $uriPath
     * @param array<string, string> $requestHeaders
     * @return string
     */
    private function getAuthorizationHeaderValue(string $httpMethod, string $uriPath, array $requestHeaders): string
    {
        return static::AUTHORIZATION_ID . ' ' . static::AUTHORIZATION_TYPE . ':' . $this->apiKeyId . ':' . base64_encode(hash_hmac(static::HASH_ALGORITHM, $this->prepareDataForSignature($httpMethod, $uriPath, $requestHeaders), $this->apiSecret, true));
    }

    /**
     * Prepares data to be signed.
     *
     * @param string $httpMethod
     * @param string $uriPath
     * @param array<string, string> $requestHeaders
     * @return string
     */
    private function prepareDataForSignature(string $httpMethod, string $uriPath, array $requestHeaders): string
    {
        $signData = $httpMethod . "\n";

        if (isset($requestHeaders['Content-Type'])) {
            $signData .= $requestHeaders['Content-Type'] . "\n";
        } else {
            $signData .= "\n";
        }

        if (isset($requestHeaders['Date'])) {
            $signData .= $requestHeaders['Date'] . "\n";
        } else {
            $signData .= "\n";
        }

        $gcsHeaders = [];
        foreach ($requestHeaders as $headerKey => $headerValue) {
            if (preg_match('/X-GCS/i', $headerKey)) {
                $gcsHeaders[$headerKey] = $headerValue;
            }
        }

        ksort($gcsHeaders);
        foreach ($gcsHeaders as $gcsHeaderKey => $gcsHeaderValue) {
            $gcsEncodedHeaderValue = trim(preg_replace('/\r?\n\h*/', ' ', $gcsHeaderValue));

            $signData .= strtolower($gcsHeaderKey) . ':' . $gcsEncodedHeaderValue . "\n";
        }

        $signData .= self::canonicalizeResource($uriPath) . "\n";

        return $signData;
    }

    /**
     * Returns the path and query as the platform uses them to calculate the signature: percent-decoded once, except
     * for encoded forward slashes (%2F), which stay encoded.
     *
     * @param string $uriPath the path and, if there is one, the query, as they are sent
     * @return string
     */
    private static function canonicalizeResource(string $uriPath): string
    {
        $queryStart = strpos($uriPath, '?');
        if ($queryStart === false) {
            return self::canonicalizeComponent($uriPath);
        }

        return self::canonicalizeComponent(substr($uriPath, 0, $queryStart))
            . '?'
            . self::canonicalizeComponent(substr($uriPath, $queryStart + 1));
    }

    /**
     * Percent-decodes (once) a raw path or query. An encoded forward slash (%2F or %2f) stays encoded and '+' is not
     * treated as a space.
     *
     * @param string $raw
     * @return string
     */
    private static function canonicalizeComponent(string $raw): string
    {
        $parts = preg_split(self::ENCODED_SLASH_PATTERN, $raw, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $raw;
        }

        // The odd indices are the encoded slashes, which stay as they are.
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $parts[$index] = rawurldecode($part);
            }
        }

        return implode('', $parts);
    }
}
