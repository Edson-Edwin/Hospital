<?php

declare(strict_types=1);

require_once __DIR__ . '/../utils/jwt.php';
require_once __DIR__ . '/../utils/response.php';

function getBearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
        return trim($matches[1]);
    }

    return null;
}

function requireAuth(array $config, array $roles = []): array
{
    $token = getBearerToken();
    if (!$token) {
        jsonResponse(401, ['message' => 'Authorization token is required.']);
    }

    $payload = verifyJwt($token, $config['jwt']['secret']);
    if (!$payload) {
        jsonResponse(401, ['message' => 'Invalid or expired token.']);
    }

    if ($roles !== [] && !in_array($payload['role'] ?? '', $roles, true)) {
        jsonResponse(403, ['message' => 'Forbidden for this role.']);
    }

    return $payload;
}
