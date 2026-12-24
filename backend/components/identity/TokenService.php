<?php
/**
 * Identity & Access — Token Service
 *
 * Issues and verifies compact bearer tokens (HS256-style HMAC-SHA256).
 * No third-party JWT library is required; the format is compatible with
 * standard JWT parsers but kept intentionally minimal.
 *
 * Token payload: { uid, role, iat, exp }
 */
class TokenService {

    private static function base64url($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64urlDecode($data) {
        $pad = strlen($data) % 4;
        if ($pad === 2) $data .= '==';
        elseif ($pad === 3) $data .= '=';
        return base64_decode(strtr($data, '-_', '+/'));
    }

    private static function secret() {
        return rh_config()['jwt_secret'];
    }

    private static function sign($header, $payload) {
        $data = self::base64url($header) . '.' . self::base64url($payload);
        return hash_hmac('sha256', $data, self::secret(), true);
    }

    /**
     * Issue a bearer token.
     *
     * @param array $claims  Associative claims to encode (uid, role, etc.)
     * @param int   $ttl     Lifetime in seconds (default: config token_ttl)
     * @return string        Encoded token string
     */
    public static function issue(array $claims, $ttl = null) {
        if ($ttl === null) {
            $ttl = rh_config()['token_ttl'];
        }
        $now = time();
        $claims['iat'] = $now;
        $claims['exp'] = $now + $ttl;

        $header  = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode($claims);
        $sig     = self::sign($header, $payload);

        return self::base64url($header) . '.'
             . self::base64url($payload) . '.'
             . self::base64url($sig);
    }

    /**
     * Verify a bearer token and return its claims, or null on failure.
     *
     * @param  string $token
     * @return array|null  Claims array, or null if invalid / expired.
     */
    public static function verify($token) {
        $parts = explode('.', (string) $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerEnc, $payloadEnc, $sigEnc] = $parts;

        $header  = self::base64urlDecode($headerEnc);
        $payload = self::base64urlDecode($payloadEnc);

        if ($header === false || $payload === false) {
            return null;
        }

        $expected = self::sign($header, $payload);
        $actual   = self::base64urlDecode($sigEnc);

        if (!hash_equals($expected, $actual)) {
            return null;
        }

        $claims = json_decode($payload, true);
        if (!is_array($claims)) {
            return null;
        }

        if (!isset($claims['exp']) || time() > $claims['exp']) {
            return null;
        }

        return $claims;
    }
}
