<?php

namespace App\Controllers;

use App\Support\Request;
use App\Support\Response;

final class SepayWebhookController
{
    public function handle(Request $r): Response
    {
        $authHeader = $this->authorizationHeader();
        $sepay = Services::sepay();
        [$authorized, $status, $message] = $sepay->verifyWebhookAuth($authHeader);

        if (!$authorized) {
            return $this->jsonPayload([
                'success' => false,
                'message' => $message,
            ], $status);
        }

        $result = $sepay->handleWebhook($_POST);

        return $this->jsonPayload($result, 200);
    }

    private function authorizationHeader(): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            $value = $_SERVER[$key] ?? '';
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        foreach (['getallheaders', 'apache_request_headers'] as $fn) {
            if (function_exists($fn)) {
                $headers = $fn();
                if (is_array($headers)) {
                    foreach ($headers as $name => $value) {
                        if (is_string($name) && strcasecmp($name, 'Authorization') === 0 && is_string($value) && trim($value) !== '') {
                            return $value;
                        }
                    }
                }
            }
        }

        return null;
    }

    private function jsonPayload(array $payload, int $status): Response
    {
        return new Response(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }
}
