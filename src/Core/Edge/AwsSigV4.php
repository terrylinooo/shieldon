<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use DateTimeImmutable;
use DateTimeZone;
use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;

/**
 * AWS Signature Version 4 for a request in the Authorization header,
 * as the AWS documentation describes it
 * (https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html),
 * checked against the AWS test suite (tests/Core/Edge/AwsSigV4Test.php).
 *
 * Every header given is signed, with the host and X-Amz-Date (and
 * X-Amz-Security-Token for temporary credentials). The body's SHA-256
 * is part of the canonical request but not sent as a header, as the
 * services other than S3 expect.
 */
final readonly class AwsSigV4
{
    public const ALGORITHM = 'AWS4-HMAC-SHA256';

    private Secret $secretAccessKey;

    private ?Secret $sessionToken;

    /**
     * @param  string  $accessKeyId  "AKIA..." or, for temporary credentials, "ASIA...".
     * @param  string|null  $sessionToken  For temporary credentials (an assumed role).
     *
     * @throws InvalidEdgeSetting when a credential, the region or the service is malformed; the message never quotes a secret.
     */
    public function __construct(
        public string $accessKeyId,
        #[SensitiveParameter] string $secretAccessKey,
        public string $region,
        public string $service,
        #[SensitiveParameter] ?string $sessionToken = null,
    ) {
        if (preg_match('/^\w{1,128}\z/', $accessKeyId) !== 1) {
            throw new InvalidEdgeSetting('The AWS access key id must be 1 to 128 letters and digits.', 'aws_access_key_id');
        }

        if (preg_match('/^[\x21-\x7E]{1,256}\z/', $secretAccessKey) !== 1) {
            throw new InvalidEdgeSetting('The AWS secret access key must be printable ASCII without spaces.', 'aws_secret_access_key');
        }

        if ($sessionToken !== null && preg_match('/^[\x21-\x7E]{1,4096}\z/', $sessionToken) !== 1) {
            throw new InvalidEdgeSetting('The AWS session token must be printable ASCII without spaces.', 'aws_session_token');
        }

        if (preg_match('/^[a-z]{2}(-[a-z]+)+-\d{1,2}\z/', $region) !== 1) {
            throw new InvalidEdgeSetting('The AWS region must look like "us-east-1".', 'aws_region');
        }

        if (preg_match('/^[a-z0-9-]{1,64}\z/', $service) !== 1) {
            throw new InvalidEdgeSetting('The AWS service name must be lower-case letters, digits and hyphens.');
        }

        $this->secretAccessKey = new Secret($secretAccessKey);
        $this->sessionToken = $sessionToken === null ? null : new Secret($sessionToken);
    }

    /**
     * The headers to send: $headers with X-Amz-Date, X-Amz-Security-Token
     * for temporary credentials, and Authorization.
     *
     * @param  array<string, string>  $headers  Signed, every one; the host is taken from $url.
     * @return array<string, string>
     */
    public function sign(string $method, string $url, array $headers, string $body, DateTimeImmutable $now): array
    {
        $now = $now->setTimezone(new DateTimeZone('UTC'));
        $date = $now->format('Ymd\THis\Z');
        $headers['X-Amz-Date'] = $date;

        if ($this->sessionToken !== null) {
            $headers['X-Amz-Security-Token'] = $this->sessionToken->reveal();
        }

        [$canonical, $signed] = self::canonicalRequest($method, $url, $headers, $body);
        $scope = $now->format('Ymd').'/'.$this->region.'/'.$this->service.'/aws4_request';
        $toSign = self::ALGORITHM."\n".$date."\n".$scope."\n".hash('sha256', $canonical);

        $key = hash_hmac('sha256', $now->format('Ymd'), 'AWS4'.$this->secretAccessKey->reveal(), true);
        $key = hash_hmac('sha256', $this->region, $key, true);
        $key = hash_hmac('sha256', $this->service, $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);

        $headers['Authorization'] = sprintf(
            '%s Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            self::ALGORITHM,
            $this->accessKeyId,
            $scope,
            $signed,
            hash_hmac('sha256', $toSign, $key),
        );

        return $headers;
    }

    /**
     * The canonical request and the signed header names of a request.
     *
     * @param  array<string, string>  $headers  The host is added from $url when missing.
     * @return array{string, string}
     */
    public static function canonicalRequest(string $method, string $url, array $headers, string $body): array
    {
        $parts = parse_url($url);
        $path = is_array($parts) && isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        $query = is_array($parts) && isset($parts['query']) ? $parts['query'] : '';

        $canonicalHeaders = [];

        foreach ($headers as $name => $value) {
            $canonicalHeaders[strtolower($name)] = trim((string) preg_replace('/ +/', ' ', $value));
        }

        if (! isset($canonicalHeaders['host']) && is_array($parts) && isset($parts['host'])) {
            $canonicalHeaders['host'] = strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
        }

        ksort($canonicalHeaders, SORT_STRING);
        $signed = implode(';', array_keys($canonicalHeaders));
        $lines = '';

        foreach ($canonicalHeaders as $name => $value) {
            $lines .= $name.':'.$value."\n";
        }

        $canonical = implode("\n", [
            strtoupper($method),
            self::canonicalPath($path),
            self::canonicalQuery($query),
            $lines,
            $signed,
            hash('sha256', $body),
        ]);

        return [$canonical, $signed];
    }

    /**
     * Each segment of the path URI-encoded once more, as every service
     * but S3 expects.
     */
    private static function canonicalPath(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /**
     * The parameters encoded by RFC 3986 and sorted by name, then value.
     */
    private static function canonicalQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $pairs = [];

        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $pairs[] = [rawurlencode(rawurldecode($name)), rawurlencode(rawurldecode($value))];
        }

        usort($pairs, static fn (array $a, array $b): int => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]));

        return implode('&', array_map(static fn (array $pair): string => $pair[0].'='.$pair[1], $pairs));
    }
}
