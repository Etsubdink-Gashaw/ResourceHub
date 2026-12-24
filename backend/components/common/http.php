<?php
/**
 * Shared HTTP utilities for REST endpoints.
 *
 * Endpoints use these helpers instead of emitting headers themselves,
 * so CORS policy and JSON error conventions stay in one place.
 */
class RH_Http {
    /** Emit CORS headers from the configured allowlist. */
    public static function cors() {
        $config  = rh_config();
        $origin  = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';

        if ($origin !== '' && in_array($origin, $config['allowed_origins'], true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
    }

    /** Exit 204 for CORS preflight requests. */
    public static function preflight() {
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    /** Exit 405 when the request method does not match. */
    public static function requireMethod($method) {
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== $method) {
            self::error(405, 'Method not allowed');
        }
    }

    /** Decode the JSON request body (or query-string-form fallback). */
    public static function jsonBody() {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    /** Emit a JSON payload and exit. */
    public static function json($payload, $status = 200) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload);
        exit;
    }

    /** Emit a JSON error and exit. */
    public static function error($status, $message) {
        self::json(['error' => $message], $status);
    }

    /** @return string|null Bearer token from the Authorization header. */
    public static function bearerToken() {
        $header = '';

        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            if (isset($headers['Authorization'])) {
                $header = $headers['Authorization'];
            } elseif (isset($headers['authorization'])) {
                $header = $headers['authorization'];
            }
        }

        if ($header !== '' && preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
            return $m[1];
        }

        return null;
    }
}
