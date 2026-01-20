<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Jobs\ProcessPaidOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PaymobCallbackController extends Controller
{
    /**
     * Handle PayMob transaction processed callback
     */
    public function handleCallback(Request $request)
    {
        $logContext = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'payload' => $request->all()
        ];

        // 2. Validate and extract transaction data
        try {
            $transaction = $request->obj;
            
            if (!isset($transaction['id'], $transaction['order']['id'])) {
                throw new \InvalidArgumentException('Invalid transaction data structure');
            }

            $transactionId = $transaction['id'];
            $paymobOrderId = $transaction['order']['id'];
            $isSuccess = $transaction['success'] ?? false;

            // 3. Find and validate the order
            $order = Order::where('paymob_order_id', $paymobOrderId)->first();

            if (!$order) {
                Log::error('Order not found for PayMob order', [
                    'paymob_order_id' => $paymobOrderId,
                    'transaction_id' => $transactionId
                ] + $logContext);
                return response()->json([
                    'status' => 'error',
                    'message' => 'Order not found'
                ], 404);
            }

            // 4. Check for duplicate processing
            if ($this->isDuplicateTransaction($order, $transactionId)) {
                Log::warning('Duplicate transaction received', [
                    'order_id' => $order->id,
                    'transaction_id' => $transactionId
                ] + $logContext);
                return response()->json([
                    'status' => 'success',
                    'message' => 'Transaction already processed'
                ]);
            }

            // 5. Process payment
            if ($isSuccess) {
                $this->handleSuccessfulPayment($order, $transaction);
            } else {
                $this->handleFailedPayment($order, $transaction);
            }

            return response()->json([
                'status' => 'success',
                'order_id' => $order->id,
                'transaction_id' => $transactionId,
                'payment_status' => $order->payment_status
            ]);

        } catch (\Exception $e) {
            Log::error('Payment processing error: ' . $e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ] + $logContext);

            return response()->json([
                'status' => 'error',
                'message' => 'Payment processing failed',
                'error' => env('APP_DEBUG') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * Verify PayMob HMAC signature
     */
    private function verifyHmacSignature(Request $request): bool
    {
        $receivedHmac = $request->header('x-paymob-signature');
        $payload = $request->getContent();
        
        if (empty($receivedHmac)) {
            return false;
        }

        $calculatedHmac = hash_hmac(
            'sha512',
            $payload,
            config('services.paymob.hmac_key')
        );

        return hash_equals($calculatedHmac, $receivedHmac);
    }

    /**
     * Check for duplicate transaction processing
     */
    private function isDuplicateTransaction(Order $order, string $transactionId): bool
    {
        return $order->transaction_id === $transactionId && 
               $order->payment_status === 'completed';
    }

    /**
     * Handle successful payment
     */
    private function handleSuccessfulPayment(Order $order, array $transaction)
    {
        $updateData = [
            'transaction_id' => $transaction['id'],
            'payment_status' => 'paid',
            'payment_method' => $this->resolvePaymentMethod($transaction),
            'is_paid' => true
        ];

        $order->update($updateData);

        ProcessPaidOrder::dispatch($order);

        Log::info("Payment completed for Order #{$order->id}", [
            'transaction_id' => $transaction['id'],
            'payment_method' => $updateData['payment_method'],
            'is_paid' => true
        ]);
    }

    /**
     * Handle failed payment
     */
    private function handleFailedPayment(Order $order, array $transaction)
    {
        $updateData = [
            'transaction_id' => $transaction['id'],
            'payment_status' => 'failed',
            'is_paid' => false,
        ];

        $order->update($updateData);

        Log::warning("Payment failed for Order #{$order->id}", [
            'transaction_id' => $transaction['id'],
            'reason' => $updateData['failure_reason']
        ]);
    }

    /**
     * Resolve failure reason from transaction
     */
    private function resolveFailureReason(array $transaction): string
    {
        return $transaction['error_occured'] ?? 
               $transaction['data']['message'] ?? 
               'Payment declined';
    }

    /**
     * Extract payment metadata
     */
    private function extractPaymentMetadata(array $transaction): array
    {
        return [
            'acquirer' => $transaction['source_data']['type'] ?? null,
            'auth_code' => $transaction['acq_response_code'] ?? null,
            'is_3d_secure' => $transaction['is_3d_secure'] ?? false,
            'currency' => $transaction['currency'] ?? null,
            'integration_id' => $transaction['integration_id'] ?? null,
            'raw_response' => $transaction
        ];
    }

    /**************************************************************************************/
    public function handleGetRedirect(Request $request)
    {
    
        // 2. Extract payment details from URL
        $paymentInfo = [
            'transaction_id' => $request->id,
            'success' => $request->boolean('success'),
            'amount' => $request->amount_cents / 100,
            'currency' => $request->currency ?? 'SAR',
            'payment_type' => $request->source_data['type'] ?? null, // 'card'
            'card_type' => $request->source_data['sub_type'] ?? null, // 'MasterCard'
            'card_last_four' => isset($request->source_data['pan']) ? substr($request->source_data['pan'], -4) : null, // '0008'
            'is_3d_secure' => $request->boolean('is_3d_secure'),
            'auth_code' => $request->acq_response_code ?? null, // '00'
            'integration_id' => $request->integration_id,
            'created_at' => $request->created_at,
            'updated_at' => $request->updated_at
        ];
    
        // 3. Find the order
        $order = Order::where('paymob_order_id', $request->order)->firstOrFail();
    
        // 4. Prepare data for storage
        $updateData = [
            'transaction_id' => $paymentInfo['transaction_id'],
            'payment_status' => $paymentInfo['success'] ? 'paid' : 'failed',
            'paid_amount' => $paymentInfo['amount'],
            'paid_at' => $paymentInfo['created_at'],
            'is_paid' => $paymentInfo['success'] ? true : false,
            'payment_method' => $paymentInfo['card_type'] ?? 'Credit Card', // Store MasterCard/Visa
            'payment_details' => json_encode([
                'type' => $paymentInfo['payment_type'], // 'card'
                'card' => [
                    'brand' => $paymentInfo['card_type'], // 'MasterCard'
                    'last_four' => $paymentInfo['card_last_four'] // '0008'
                ],
                '3d_secure' => $paymentInfo['is_3d_secure'],
                'auth_code' => $paymentInfo['auth_code'],
                'integration_id' => $paymentInfo['integration_id']
            ]),
            'metadata' => json_encode($request->all()) // Store raw data
        ];
    
        // 5. Update order record
        $order->update($updateData);
    
        // 6. Return complete response
        return response()->json([
            'status' => $paymentInfo['success'] ? 'success' : 'failed',
            'message' => $paymentInfo['success'] ? 'Order paid successfully' : 'Order payment failed',
            'order_id' => $order->id,
            'payment' => [
                'method' => $paymentInfo['card_type'] ? 'Card (' . $paymentInfo['card_type'] . ')' : 'Card',
                'card_last_four' => $paymentInfo['card_last_four'],
                'type' => $paymentInfo['payment_type'], // 'card'
                'brand' => $paymentInfo['card_type'], // 'MasterCard'
                '3d_secure' => $paymentInfo['is_3d_secure'],
                'auth_code' => $paymentInfo['auth_code'],
                'amount' => $paymentInfo['amount'],
                'currency' => $paymentInfo['currency']
            ],
            'timestamps' => [
                'processed_at' => now()->toDateTimeString(),
                'transaction_created' => $paymentInfo['created_at'],
                'transaction_updated' => $paymentInfo['updated_at']
            ]
        ]);
    }
    
}