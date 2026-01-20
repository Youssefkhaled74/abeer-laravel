<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use App\Services\PaymobService;
use App\Models\Order;
use App\Models\Client;
use App\Models\Provider;
use App\Models\Payment;
use App\Models\PromoCode;
use Illuminate\Support\Facades\Validator;
use App\Models\ProductOption;
use App\Models\Product;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use App\Models\Notification;
class OrderController extends Controller
{

    protected $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }

    /**
     * Display a listing of the resource.
     */
   public function index()
{
    
    $orders = Order::with(['items'])->where('userId', auth()->id())->orderBy('created_at', 'desc')->get();

    foreach ($orders as $order) {
        foreach ($order->items as $item) {
            // Attach the product
            $product = Product::find($item->elementId);
            $item->product = $product;

            // Handle additions (product options)
            if (!empty($item->additions)) {
                $additionsIds = json_decode($item->additions, true);
                if (is_array($additionsIds)) {
                    $productOptions = ProductOption::whereIn('id', $additionsIds)->get();
                    $item->productOptions = $productOptions;
                }
            }
        }
    }

    return response()->json([
        'message' => 'Orders retrieved successfully',
        'orders' => $orders
    ]);
}
    
    /******************************************************************************************/
public function store(Request $request)
{
    $validator = Validator::make($request->all(), [
        'items' => 'required|array|min:1',
        'items.*.elementId' => 'required|integer',
        'items.*.quantity' => 'required|integer|min:1',
        'items.*.additions' => 'nullable|array',
        'items.*.additions.*' => 'integer',
        'items.*.additionPrice' => 'nullable|numeric',
        'promoCodeDiscount' => 'nullable|integer',
        'provider_id' => 'required|integer',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'message' => 'Validation error',
            'errors' => $validator->errors()
        ], 422);
    }

    $client = Client::find(auth()->id());
    if (!$client) {
        return response()->json(['message' => 'User not found'], 404);
    }

    $itemsData = $request->input('items');
    $promoCodeDiscount = $request->input('promoCodeDiscount', 0);
    $totalAmount = 0;

    DB::beginTransaction();

    try {
        // Create the main order with initial total 0
        $order = Order::create([
            'userId' => $client->id,
            'provider_id' => $request->provider_id,
            'promoCodeDiscount' => $promoCodeDiscount,
            'payment_status' => 'pending',
            'total' => 0,
        ]);

        // Calculate total and create order items
        foreach ($itemsData as $item) {
            $product = Product::find($item['elementId']);
            if (!$product) {
                DB::rollBack();
                return response()->json(['message' => "Product with ID {$item['elementId']} not found"], 404);
            }

            $quantity = $item['quantity'];
            $additionPrice = $item['additionPrice'] ?? 0;
            $itemTotal = ($product->price * $quantity) + $additionPrice;
            $totalAmount += $itemTotal;

            OrderItem::create([
                'order_id' => $order->id,
                'elementId' => $product->id,
                'price' => $product->price,
                'quantity' => $quantity,
                'additions' => isset($item['additions']) ? json_encode($item['additions']) : null,
                'additionPrice' => $additionPrice,
                'total' => $itemTotal,
            ]);
        }

        // Deduct promo code discount and ensure total is not negative
        $finalTotal = max($totalAmount - $promoCodeDiscount, 0);
        $order->update(['total' => $finalTotal]);

        // Initiate payment with final total
        try {
            $paymentService = app(PaymobService::class);
            $paymentData = $paymentService->initiatePayment([
                'order_id' => $order->id,
                'element_name' => 'Multiple Products',
                'description' => 'Order with multiple products',
                'quantity' => count($itemsData),
                'total_amount' => $finalTotal,
            ], [
                'buyer_name' => $client->name,
                'email' => $client->email,
                'phone' => $client->phone,
            ]);
        } catch (\Exception $ex) {}

        $order->update([
            'paymob_order_id' => $paymentData['paymob_order_id'],
            'payment_link' => $paymentData['payment_url']
        ]);

        DB::commit();

        return response()->json([
            'message' => 'Order created successfully',
            'order' => $order->fresh('orderItems'),
            'payment_link' => $paymentData['payment_url']
        ], 201);

    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('Order creation or payment failed', ['error' => $e->getMessage()]);

        return response()->json([
            'message' => 'Order failed',
            'error' => env('APP_DEBUG') ? $e->getMessage() : null
        ], 500);
    }
}


/****************************************************************************************/

public function show(string $id)
{
    
    // Retrieve the order with related models
    $order = Order::with(['client', 'promoCode'])->find($id);

    if (!$order) {
        return response()->json([
            'message' => 'Order not found'
        ], 404);
    }

    // Get all order items for this order
    $items = OrderItem::where('order_id', $order->id)->get();

    foreach ($items as $item) {
        // Attach product for each item
        if (!empty($item->elementId)) {
            $product = Product::find($item->elementId);
            $item->product = $product;
        }

        // Decode additions and group product options
        if (!empty($item->additions)) {
            $additions = json_decode($item->additions, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return response()->json([
                    'message' => 'Error decoding additions data',
                ], 500);
            }

            $productOptions = ProductOption::whereIn('id', $additions)->get();
            $item->options = $this->groupProductOptions($productOptions);
        }
    }

    // Attach items collection to the order
    $order->items = $items;

    return response()->json([
        'message' => 'Order retrieved successfully',
        'order' => $order
    ]);
}

    /********************************************************************************/
 public function getByUser()
{
    $userId = auth()->user()->id;

    $user = Client::find($userId);
    if (!$user) {
        return response()->json([
            'message' => 'User not found'
        ], 404);
    }

    $orders = Order::where('userId', $userId)->orderBy('created_at', 'desc')->get();

    foreach ($orders as $order) {
        // Load items for the order
        $items = OrderItem::where('order_id', $order->id)->get();

        foreach ($items as $item) {
            // Attach product
            if (!empty($item->elementId)) {
                $product = Product::find($item->elementId);
                $item->product = $product;
            }

            // Decode additions and group options
            if (!empty($item->additions)) {
                $additions = json_decode($item->additions, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return response()->json([
                        'message' => 'Error decoding additions data',
                    ], 500);
                }

                $productOptions = ProductOption::whereIn('id', $additions)->get();
                $item->options = $this->groupProductOptions($productOptions);
            }
        }

        $order->items = $items;
    }

    return response()->json([
        'message' => 'Orders retrieved successfully',
        'orders' => $orders,
    ]);
}

    /********************************************************************************/
    
    public function updateStatus(Request $request, string $orderId)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $order = Order::find($orderId);
        
        if (!$order) {
            return response()->json([
                'message' => 'Order not found'
            ], 404);
        }
        
        $order->status = $request->status;
        $order->save();
        
        return response()->json([
            'message' => 'Order status updated successfully',
            'order' => $order
        ]);
    }
    
    /********************************************************************************/
public function update(Request $request, string $id)
{
    $order = Order::find($id);

    if (!$order) {
        return response()->json([
            'message' => 'Order not found'
        ], 404);
    }

    $validator = Validator::make($request->all(), [
        'status' => 'nullable|string',
        'buyerName' => 'nullable|string',
        'promoCodeId' => 'nullable|integer',
        'items' => 'nullable|array',
        'items.*.id' => 'nullable|integer', // For updating existing items
        'items.*.elementId' => 'required|integer',
        'items.*.quantity' => 'required|integer|min:1',
        'items.*.additions' => 'nullable|array',
        'items.*.additionPrice' => 'nullable|numeric|min:0',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'message' => 'Validation error',
            'errors' => $validator->errors()
        ], 422);
    }

    // Update order fields
    $order->update($request->only(['status','promoCodeDiscount']));

    $total = 0;

    if ($request->has('items')) {
        // Delete existing items if you're replacing them completely (optional)
        $order->items()->delete();

        foreach ($request->items as $itemData) {
            $product = Product::find($itemData['elementId']);

            if (!$product) {
                return response()->json([
                    'message' => "Product with ID {$itemData['elementId']} not found"
                ], 404);
            }

            $quantity = $itemData['quantity'];
            $additionPrice = $itemData['additionPrice'] ?? 0;
            $additions = isset($itemData['additions']) ? json_encode($itemData['additions']) : null;

            $itemTotal = ($product->price + $additionPrice) * $quantity;
            $total += $itemTotal;

            OrderItem::create([
                'order_id' => $order->id,
                'elementId' => $product->id,
                'quantity' => $quantity,
                'additions' => $additions,
                'additionPrice' => $additionPrice,
                'total' => $itemTotal,
                'price' => $product->price
            ]);
        }

        // Update the order's total price
        $order->update(['total' => $total  - $order->promoCodeDiscount]);
    }

    return response()->json([
        'message' => 'Order updated successfully',
        'order' => $order->load('items')
    ]);
}



    /********************************************************************************/
    public function destroy(string $id)
    {
        $order = Order::find($id);
        
        if (!$order) {
            return response()->json([
                'message' => 'Order not found'
            ], 404);
        }
        
        $order->delete();
        
        return response()->json([
            'message' => 'Order deleted successfully'
        ]);
    }

    /********************************************************************************/
    public function cancelOrder(string $orderId)
    {
        $order = Order::find($orderId);
        
        if (!$order) {
            return response()->json([
                'message' => 'الطلب غير موجود'
            ], 404);
        }
        
        $order->status = 'cancelled';
        $order->save();
        
        return response()->json([
            'message' => 'تم إلغاء الطلب بنجاح',
            'order' => [
                'id' => $order->id,
                'status' => $order->status
            ]
        ]);
    }

    protected function groupProductOptions($productOptions)
{
    $grouped = [];

    foreach ($productOptions as $option) {
        $title = $option->title ?? 'بدون عنوان'; // fallback title if missing

        if (!isset($grouped[$title])) {
            $grouped[$title] = [
                'title' => $title,
                'required' => $option->required ?? false,
                'values' => []
            ];
        }

        $grouped[$title]['values'][] = [
            'option' => $option->option ?? '',
            'price' => $option->price ?? '0',
        ];
    }

    // Reindex array to have numeric keys
    return array_values($grouped);
}

}

