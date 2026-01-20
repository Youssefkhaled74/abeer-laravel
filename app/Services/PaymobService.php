<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymobService
{
    protected string $baseUrl;
    protected string $apiKey;
    protected string $merchantId;
    protected string $integrationId;
    protected string $iframeId;

    public function __construct()
    {
        $this->baseUrl = config('services.paymob.base_url');
        $this->apiKey = config('services.paymob.api_key');
        $this->merchantId = config('services.paymob.merchant_id');
        $this->integrationId = config('services.paymob.integration_id');
        $this->iframeId = config('services.paymob.iframe_id');
    }

    public function initiatePayment(array $orderData, array $userData): array
    {
        try {
            // Step 1: Authentication
            $authToken = $this->getAuthToken();

            // Step 2: Create PayMob Order
            $paymobOrder = $this->createPaymobOrder($authToken, $orderData, $userData);

            // Step 3: Generate Payment Key
            $paymentToken = $this->generatePaymentKey(
                $authToken,
                $paymobOrder['id'],
                $orderData['total_amount'],
                $userData
            );

            // Step 4: Generate Payment Link
            return [
                'payment_url' => $this->generatePaymentLink($paymentToken),
                'paymob_order_id' => $paymobOrder['id'],
                'amount' => $orderData['total_amount']
            ];

        } catch (\Exception $e) {
            Log::error('PaymentService Error: ' . $e->getMessage());
            throw $e;
        }
    }

    private function getAuthToken(): string
    {
        $response = Http::post($this->baseUrl . '/auth/tokens', [
            'api_key' => $this->apiKey
        ]);

        if (!$response->successful()) {
            throw new \Exception('PayMob authentication failed: ' . $response->body());
        }

        return $response->json('token');
    }

    private function createPaymobOrder(string $authToken, array $orderData, array $userData): array
    {
        $response = Http::withToken($authToken)
            ->post($this->baseUrl . '/ecommerce/orders', [
                'merchant_id' => $this->merchantId,
                'amount_cents' => $orderData['total_amount'] * 100,
                'currency' => 'SAR',
                'items' => [
                    [
                        'name' => $orderData['element_name'],
                        'amount_cents' => $orderData['total_amount'] * 100,
                        'description' => $orderData['description'] ?? 'Order #' . $orderData['order_id'],
                        'quantity' => $orderData['quantity']
                    ]
                ],
                'shipping_data' => $this->prepareShippingData($userData)
            ]);

        if (!$response->successful()) {
            throw new \Exception('PayMob order creation failed: ' . $response->body());
        }

        return $response->json();
    }

    private function generatePaymentKey(
        string $authToken,
        string $paymobOrderId,
        float $amount,
        array $userData
    ): string {
        $response = Http::withToken($authToken)
            ->post($this->baseUrl . '/acceptance/payment_keys', [
                'amount_cents' => $amount * 100,
                'expiration' => 3600,
                'order_id' => $paymobOrderId,
                'billing_data' => $this->prepareBillingData($userData),
                'currency' => 'SAR',
                'integration_id' => $this->integrationId
            ]);

        if (!$response->successful()) {
            throw new \Exception('Payment key generation failed: ' . $response->body());
        }

        return $response->json('token');
    }

    private function generatePaymentLink(string $paymentToken): string
    {
        return $this->baseUrl . '/acceptance/iframes/' . $this->iframeId . '?payment_token=' . $paymentToken;
    }

    private function prepareShippingData(array $userData): array
    {
        return [
            'first_name' => $userData['buyer_name'],
            'last_name' => $userData['last_name'] ?? $userData['buyer_name'],
            'email' => $userData['email'] ?? 'customer@example.com',
            'phone_number' => $userData['phone'] ?? '+966500000000',
            'street' => $userData['street'] ?? 'N/A',
            'building' => $userData['building'] ?? 'N/A',
            'floor' => $userData['floor'] ?? 'N/A',
            'city' => $userData['city'] ?? 'Riyadh',
            'country' => 'SA'
        ];
    }

    private function prepareBillingData(array $userData): array
    {
        return [
            'first_name' => $userData['buyer_name'],
            'last_name' => $userData['last_name'] ?? $userData['buyer_name'],
            'email' => $userData['email'] ?? 'customer@example.com',
            'phone_number' => $userData['phone'] ?? '+966500000000',
            'apartment' => $userData['apartment'] ?? 'N/A',
            'floor' => $userData['floor'] ?? 'N/A',
            'street' => $userData['street'] ?? 'N/A',
            'building' => $userData['building'] ?? 'N/A',
            'city' => $userData['city'] ?? 'Riyadh',
            'country' => 'SA',
            'state' => $userData['state'] ?? 'Riyadh'
        ];
    }
}