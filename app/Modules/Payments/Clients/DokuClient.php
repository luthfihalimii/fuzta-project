<?php

namespace App\Modules\Payments\Clients;

use App\Modules\Ordering\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DOKU Checkout (Jokul, non-SNAP) via Http facade — tanpa SDK.
 *
 * Kontrak terverifikasi dari docs (developers.doku.com, November 2026):
 * - Endpoint: POST {base_url}/checkout/v1/payment
 * - Header: Client-Id, Request-Id, Request-Timestamp (ISO8601 UTC), Signature.
 * - Signature = HMACSHA256=base64(HMAC-SHA256(komponen, secret_key)); komponen
 *   "Client-Id:..\nRequest-Id:..\nRequest-Timestamp:..\nRequest-Target:..\nDigest:..",
 *   Digest = base64(SHA-256 raw JSON body). Request-Target = path endpoint DOKU
 *   (untuk outgoing) atau path Notification URL merchant (untuk webhook).
 * - Body basic: order.amount (int IDR), order.invoice_number (max 64),
 *   payment.payment_due_date (menit). Sukses: response.payment.url.
 */
class DokuClient
{
    private const TARGET = '/checkout/v1/payment';

    /**
     * Hitung signature DOKU non-SNAP (dipakai untuk request outgoing dan
     * verifikasi webhook incoming — format komponen sama di kedua arah).
     */
    public static function signature(
        string $clientId,
        string $requestId,
        string $timestamp,
        string $requestTarget,
        ?string $rawBody,
        string $secretKey,
    ): string {
        $components = sprintf(
            "Client-Id:%s\nRequest-Id:%s\nRequest-Timestamp:%s\nRequest-Target:%s",
            $clientId,
            $requestId,
            $timestamp,
            $requestTarget,
        );
        if ($rawBody !== null) {
            $components .= "\nDigest:".base64_encode(hash('sha256', $rawBody, true));
        }

        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', $components, $secretKey, true));
    }

    /**
     * Buat invoice checkout page. Body dikirim sebagai string agar byte
     * persis sama dengan byte yang di-hash untuk Digest.
     *
     * @return array{payment_url: string, invoice_number: string, expires_at: CarbonImmutable}
     *
     * @throws RuntimeException bila provider menolak/malformed
     */
    public function createPayment(Order $order, string $invoiceNumber, string $requestId, int $dueMinutes, CarbonImmutable $requestedAt): array
    {
        $clientId = (string) config('services.doku.client_id');
        $secretKey = (string) config('services.doku.secret_key');
        $baseUrl = (string) config('services.doku.base_url');

        if ($clientId === '' || $secretKey === '') {
            throw new RuntimeException('DOKU belum dikonfigurasi.');
        }

        $rawBody = json_encode([
            'order' => [
                'amount' => $order->total,
                'invoice_number' => $invoiceNumber,
            ],
            'payment' => [
                'payment_due_date' => $dueMinutes,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $timestamp = now('UTC')->format('Y-m-d\TH:i:s\Z');

        $response = Http::baseUrl($baseUrl)
            ->timeout(10)
            ->connectTimeout(3)
            ->acceptJson()
            ->withBody($rawBody)
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => self::signature($clientId, $requestId, $timestamp, self::TARGET, $rawBody, $secretKey),
            ])
            ->post(self::TARGET);

        $url = $response->json('response.payment.url');

        $returnedInvoice = $response->json('response.order.invoice_number');
        if ((! $response->successful() && $response->status() !== 409)
            || ($returnedInvoice !== null && $returnedInvoice !== $invoiceNumber)
            || ! is_string($url) || $url === '') {
            // Jangan log body/header: rahasia & data customer tidak boleh ke log.
            throw new RuntimeException('DOKU create payment gagal (status '.(string) $response->status().').');
        }

        $expiry = $response->json('response.payment.expired_date');
        $expiresAt = is_string($expiry) && preg_match('/^\d{14}$/D', $expiry) === 1
            ? CarbonImmutable::createFromFormat('!YmdHis', $expiry, 'Asia/Jakarta')
            : null;

        return [
            'payment_url' => $url,
            'invoice_number' => $invoiceNumber,
            'expires_at' => $expiresAt?->utc() ?? $requestedAt->addMinutes($dueMinutes),
        ];
    }

    /** @return array{status: string, amount: ?int} */
    public function checkPayment(string $invoiceNumber): array
    {
        $clientId = (string) config('services.doku.client_id');
        $secretKey = (string) config('services.doku.secret_key');
        $requestId = (string) Str::uuid();
        $timestamp = now('UTC')->format('Y-m-d\TH:i:s\Z');
        $target = '/orders/v1/status/'.rawurlencode($invoiceNumber);

        $response = Http::baseUrl((string) config('services.doku.base_url'))
            ->timeout(10)->connectTimeout(3)->acceptJson()
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => self::signature($clientId, $requestId, $timestamp, $target, null, $secretKey),
            ])
            ->get($target);

        $status = $response->json('transaction.status');
        if (! $response->successful() || ! is_string($status)
            || $response->json('order.invoice_number') !== $invoiceNumber) {
            throw new RuntimeException('Status invoice DOKU belum dapat dikonfirmasi.');
        }

        $amount = filter_var($response->json('order.amount'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return ['status' => $status, 'amount' => $amount !== false ? $amount : null];
    }

    /**
     * Verifikasi signature webhook DOKU non-SNAP. Request-Target = path
     * Notification URL merchant (config), bukan host.
     */
    public function verifyNotification(Request $request): bool
    {
        $secretKey = (string) config('services.doku.secret_key');

        if ($secretKey === '') {
            return false;
        }

        $clientId = (string) $request->header('Client-Id');

        if ($clientId === '' || $clientId !== (string) config('services.doku.client_id')) {
            return false;
        }

        $rawBody = (string) $request->getContent();

        $expected = self::signature(
            $clientId,
            (string) $request->header('Request-Id'),
            (string) $request->header('Request-Timestamp'),
            (string) config('services.doku.notification_path', '/api/v1/webhooks/doku'),
            $rawBody,
            $secretKey,
        );

        return hash_equals($expected, (string) $request->header('Signature'));
    }
}
