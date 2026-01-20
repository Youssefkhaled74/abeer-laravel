<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Carbon\Carbon;

class Order extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'partitionId',
        'type',
        'quantity',
        'paymentId',
        'imageUrl',
        'buyerName',
        'status',
        'userId',
        'promoCodeId',
        'size',
        'additions',
        'additionPrice',
        'total',
        'addressId',
        'client_id',
        'provider_id',
        'reference',
        'promoCodeDiscount',
        'amount',
        'payment_method',
        'payment_status',
        'is_paid',
        'paymob_order_id',
        'transaction_id',
        'payment_link',
        'rejection_reason',
    ];

    /**
     * Boot function to add hooks
     */
    protected static function boot()
    {
        parent::boot();

        // Auto-generate reference when creating a new order
        static::creating(function ($order) {
            if (!$order->reference) {
                $order->reference = '#' . strtoupper(Str::random(8));
            }
        });
    }

    /**
     * Get the client associated with the order.
     */
    public function client()
    {
        return $this->belongsTo(Client::class, 'userId');
    }

    /**
     * Get the provider associated with the order.
     */
    public function provider()
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    /**
     * Get the payment associated with the order.
     */
    public function payment()
    {
        return $this->belongsTo(Payment::class, 'paymentId');
    }

    /**
     * Get the promo code associated with the order.
     */
    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class, 'promoCodeId');
    }

    /**
     * Get the customer associated with the order.
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customerId');
    }

    /**
     * Get the address associated with the order.
     */
    public function address()
    {
        return $this->belongsTo(NewAddress::class, 'addressId');
    }

    /**
     * Get the order items associated with the order.
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * Get the comments associated with the order.
     */
    public function comments()
    {
        return $this->hasMany(Comment::class, 'orderId');
    }

    /**
     * Get the feedbacks associated with the order.
     */
    public function feedbacks()
    {
        return $this->hasMany(Feedback::class, 'orderId');
    }

    // app/Models/Order.php

    public function product()
    {
        return $this->belongsTo(Product::class, 'elementId');
    }

// Filter orders by status or date
public function scopeFilterByStatusOrDate($query, $filter)
{
    switch ($filter) {
        case 'today':
            return $query->whereDate('created_at', Carbon::today());

        case 'week':
            return $query->whereBetween('created_at', [
                Carbon::now()->startOfWeek(),
                Carbon::now()->endOfWeek()
            ]);

        case 'cancelled':
        case 'pending':
        case 'accepted':
        case 'rejected':
        case 'done':
            return $query->where('status', $filter);

        default:
            return $query;
    }
}

// Search orders by client name or product name
public function scopeSearch($query, $term)
{
    return $query->where(function ($q) use ($term) {
        $q->whereHas('client', function ($clientQuery) use ($term) {
            $clientQuery->where('name', 'like', "%$term%");
        });

        $q->orWhereHas('product', function ($productQuery) use ($term) {
            $productQuery->where('name', 'like', "%$term%");
        });
    });
}

public function orderItems()
{
    return $this->hasMany(OrderItem::class);
}




}
