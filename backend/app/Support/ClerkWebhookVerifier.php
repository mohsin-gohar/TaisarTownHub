<?php

namespace App\Support;

use Illuminate\Http\Request;
use RuntimeException;

class ClerkWebhookVerifier
{
    /**
     * Verify a Clerk webhook signature and return the decoded payload.
     *
     * @return array<string,mixed>
     *
     * @throws RuntimeException when verification fails or Clerk is misconfigured.
     */
    public function verify(Request $request): array
    {
        $secret = trim((string) config('clerk.webhook_signing_secret', ''));
        if ($secret === '') {
            throw new RuntimeException('Clerk webhook signing secret is not configured.');
        }

        $svixId = trim((string) $request->header('svix-id', ''));
        $svixTimestamp = trim((string) $request->header('svix-timestamp', ''));
        $svixSignature = trim((string) $request->header('svix-signature', ''));
        $rawBody = $request->getContent();

        if ($svixId === '' || $svixTimestamp === '' || $svixSignature === '' || $rawBody === '') {
            throw new RuntimeException('Missing Clerk webhook signature headers or body.');
        }

        if (!ctype_digit($svixTimestamp)) {
            throw new RuntimeException('Invalid Clerk webhook timestamp.');
        }

        $timestamp = (int) $svixTimestamp;
        $tolerance = max(60, (int) config('clerk.webhook_tolerance_seconds', 300));
        if (abs(time() - $timestamp) > $tolerance) {
            throw new RuntimeException('Clerk webhook timestamp outside tolerance.');
        }

        $secretBytes = $this->decodeSecret($secret);
        $signedContent = $svixId . '.' . $svixTimestamp . '.' . $rawBody;
        $expected = base64_encode(hash_hmac('sha256', $signedContent, $secretBytes, true));

        $signatures = $this->parseSignatures($svixSignature);
        $valid = false;
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }

        if (!$valid) {
            throw new RuntimeException('Invalid Clerk webhook signature.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw new RuntimeException('Invalid Clerk webhook payload.');
        }

        return $payload;
    }

    private function decodeSecret(string $secret): string
    {
        $normalized = str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret;
        $decoded = base64_decode($normalized, true);
        if ($decoded === false || $decoded === '') {
            throw new RuntimeException('Invalid Clerk webhook signing secret.');
        }

        return $decoded;
    }

    /**
     * @return array<int, string>
     */
    private function parseSignatures(string $header): array
    {
        $signatures = [];
        foreach (preg_split('/\s+/', trim($header)) ?: [] as $part) {
            $pieces = explode(',', $part, 2);
            if (count($pieces) === 2 && $pieces[0] === 'v1' && $pieces[1] !== '') {
                $signatures[] = $pieces[1];
            }
        }

        return $signatures;
    }
}
